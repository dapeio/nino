<?php
declare(strict_types=1);
/**
 *	Nino							A compact filesystembased php framework
 *	Modules\Backups\Admin	Backups panel: restoring a snapshot, handing an archive over as a file, taking one back
 *
 *	@package					Dape/Nino
 *	@author						David Perchermeier <mail@dape.io>
 *	@link							https://github.com/dapeio/nino
 */
namespace Nino\Modules\Backups {

	/**
	 *	Nino							A compact filesystembased php framework
	 *	Backups						Disaster recovery: restore a daily backup, back up now, download an
	 *											archive and upload one again.
	 *
	 *											Deliberately independent of config.php's own backup keys:
	 *											- the archives are found under private/.backups, never
	 *											  addressed through a config value
	 *											- the decryption key has its own independent copy outside
	 *											  config.php (private/.auth/backup-key.php), rewritten by
	 *											  \Nino\Modules\Backups::_bootstrap() whenever it goes missing
	 *											So this still works even if config.php's *data* (not
	 *											syntax) is what's broken - eg. a wrecked admin user
	 *											record. A genuine config.php syntax error is out of scope:
	 *											the recovery page boots through the same kernel bootstrap as the workbench
	 *											and can't survive that either - that's a manual recovery.
	 *
	 *											The panel opens an archive with the key of this project only,
	 *											which is the one in config.php and, as a copy, under
	 *											private/.auth/ - the copy follows config.php at every request
	 *											of the workbench, except where the key in config.php is a text
	 *											that is none: that is not copied (see
	 *											\Nino\Modules\Backups::_bootstrap()).
	 *											The workbench neither shows nor exports the key: the setup
	 *											wizard shows it once, as the recovery key, and an archive that
	 *											is downloaded is of use with that key kept by the person who
	 *											downloaded it. An archive of another project is restored on
	 *											recovery.php, where its key is typed (see restore() and
	 *											restoreFile()) - never here: an account with full access that
	 *											could type a key could restore an archive of its own making,
	 *											and a restore puts files into the project that php runs.
	 *
	 *	@package					Dape/Nino
	 *	@author						David Perchermeier <mail@dape.io>
	 *	@link							https://github.com/dapeio/nino
	 */
	class Admin {

		public const string MANAGE_PERM = '/_admin/backups/manage';

		public static function perm(): string {
			return self::MANAGE_PERM;
		}

		// How many safety snapshots a project keeps - see _pruneSnapshots()
		private const int SNAPSHOT_KEEP = 3;

		// The mark beside a snapshot whose restore removed files: the snapshot is the only place they are in
		private const string KEPT = '.kept';

		// How many of the files that could not be put back a restore that is done in part names: the rest is the entry of the archive they are in
		private const int NAMED_FILES = 10;

		/**
		 *	This module's action map, merged into \Nino\Admin\Admin::handlePost()'s dispatch
		 *
		 *	@return 	array
		 */
		public static function actions(): array {
			return [
				'backups/list' 		=> [ self::class, 'apiList' ],
				'backups/restore' 	=> [ self::class, 'apiRestore' ],
				'backups/now' 		=> [ self::class, 'apiNow' ],
				'backups/download' 	=> [ self::class, 'apiDownload' ],
				'backups/upload' 	=> [ self::class, 'apiUpload' ],
			];
		}

		/**
		 *	Nav entry for this module - a system panel, at the weight the
		 *	rail orders it by within that group
		 *
		 *	@return 	array										[ uri, label, weight, group ]
		 */
		public static function nav(): array {
			return [ 'backups', '/_admin/nav/backups', 10, 'system' ];
		}

		// The entries of the manual its "?" opens, in the order they are shown (see \Nino\Admin\Admin::manual())
		public static function manual(): array {
			return [ 'intro', 'backup', 'restore', 'external' ];
		}

		public static function icon(): string {
			return '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-hard-drive-icon lucide-hard-drive"><path d="M10 16h.01"/><path d="M2.212 11.577a2 2 0 0 0-.212.896V18a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-5.527a2 2 0 0 0-.212-.896L18.55 5.11A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/><path d="M21.946 12.013H2.054"/><path d="M6 16h.01"/></svg>';
		}
		
		public static function panes(): array {
			return [ 'backups-list' ];
		}

		public static function assets(): array {
			return [
				\Nino\Admin\Panels::relative( dirname( __DIR__ ). '/assets/admin.js' ),
			];
		}

		// The module's own words, one <locale>.php per interface language -
		// its tabs' among them, since a tab is part of the same module
		public static function text(): string {
			return \Nino\Admin\Panels::relative( dirname( __DIR__ ). '/text' );
		}

		/**
		 *	The private backup directory, while there is one
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	string|false						Absolute path, or false while none exists
		 */
		private static function _backupDir( array &$appData ): string|false {

			// Its own copy of the path rather than \Nino\Modules\Backups'
			// constant, which that class keeps private: this class exists to
			// work when nothing else does - Restore is what a broken
			// installation reaches for - so it depends on nothing but the
			// kernel and the workbench shell, where the stub it reads is
			// defined (\Nino\Admin\Recovery) - the two a bare boot loads (see
			// this class's docblock, and the standalone reasoning every other
			// helper in this file follows)
			$dir = \Nino\Filesystem::getContentPath( $appData ). '/.backups';
			return is_dir( $dir ) === true ? $dir : false;
		}

		/**
		 *	Read the encryption key's independent copy under private/.auth/
		 *
		 *	"No copy" is only what a listing of the folder proves (or of its parent, where the folder is not there): a file that is there and cannot be read,
		 *	a folder that cannot be searched, a directory or a pipe at the place are a copy in doubt, which may hold the key of every archive and is none that
		 *	can be said to be missing. What the file holds is read as Backups reads it - the stub around base64, whitespace around and inside the value ignored
		 *	- but strictly: a text that is no base64, or no stub, is no key and answers as a key of the wrong length does. The errors of the calls are
		 *	silenced (the handler of the kernel ends the request on any of them) and judged by what the calls answer. Measured as a user that may not read
		 *	the file: a warning of the open, then a TypeError out of substr() of the false it answered
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	string|false|null					Raw (not base64) key bytes, which are not always 32 - the caller says what a key of another length is; false where there is no copy; null where the copy is in doubt
		 */
		private static function _key( array &$appData ): string|false|null {

			$path = \Nino\Filesystem::getContentPath( $appData ). '/.auth/backup-key.php';
			$raw	= is_file( $path ) === true ? @file_get_contents( $path ) : false;

			if( $raw === false ) {

				$folder = dirname( $path );
				$names	= @scandir( $folder );

				// The folder is not there: its parent lists without it
				if( $names === false && file_exists( $folder ) === false ) {
					$names = @scandir( dirname( $folder ) );
					return $names !== false && in_array( basename( $folder ), $names, true ) === false ? false : null;
				}

				return $names !== false && in_array( basename( $path ), $names, true ) === false ? false : null;
			}

			$prefix = \Nino\Admin\Recovery::STUB_PREFIX;
			$suffix = rtrim( \Nino\Admin\Recovery::STUB_SUFFIX );
			$rest		= rtrim( substr( $raw, strlen( $prefix ) ) );

			if( str_starts_with( $raw, $prefix ) === false || str_ends_with( $rest, $suffix ) === false )
				return '';

			$bytes = base64_decode( (string) preg_replace( '/\s+/', '', substr( $rest, 0, -strlen( $suffix ) ) ), true );

			return is_string( $bytes ) === true ? $bytes : '';
		}

		/**
		 *	The files and directories a request makes for its work - the plain archive of a restore, the copy of an upload - and removes
		 *	when it ends in order, which a finally does not for the end that php makes of a request at its time or memory limit: a function
		 *	that php runs at that end removes what is still listed. What a step removes by itself it takes off the list
		 *
		 *	@return 	array										[ the files still to be removed, the directories still to be removed ], each an \ArrayObject of paths
		 */
		private static function _guard(): array {

			$files 	= new \ArrayObject();
			$dirs 	= new \ArrayObject();

			register_shutdown_function( static function() use ( $files, $dirs ): void {

				foreach( $files as $file )
					@unlink( (string) $file );

				foreach( $dirs as $dir )
					if( is_dir( (string) $dir ) === true )
						\Nino\Filesystem::removeDir( (string) $dir );
			} );

			return [ $files, $dirs ];
		}

		/**
		 *	Whether the disk where an uploaded file is kept for its check has the room for it
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$dir					The archive directory
		 *	@param		string		$uploaded			The uploaded file
		 *
		 *	@return 	array|null							null where it fits, else [ http status, message, code, params ]
		 */
		private static function _roomForUpload( array &$appData, string $dir, string $uploaded ): ?array {

			$need = (int) @filesize( $uploaded ) + 4194304;
			$free = \Nino\Backup::freeSpace( $appData, $dir );

			return $free !== null && $free < $need ? [ 507, 'the disk has no room for the archive', 'backups_disk', [ (int) ceil( $need / 1048576 ), (int) floor( max( 0, $free ) / 1048576 ) ] ] : null;
		}

		/**
		 *	What a restore answers where an archive could not be opened (see \Nino\Backup\Seal::open()): a tag that does not hold is
		 *	the key or a file that was changed, which cannot be told apart, and anything else is a file that is none of ours
		 *
		 *	@param		string		$code					What open() answered
		 *	@param		bool			$typed				Whether the key is one somebody typed at recovery.php
		 *	@param		bool			$keyWhole			Whether the key the archive was opened with is one of 32 bytes: the copy of this project's key that is none is no key to open anything with, and the answer says that
		 *
		 *	@return 	array										[ http status, message, code ]
		 */
		private static function _failure( string $code, bool $typed, bool $keyWhole = true ): array {

			if( $code === \Nino\Backup\Seal::AUTH && $keyWhole === false )
				return [ 422, 'the archive cannot be opened with this project\'s key', 'backups_upload_nokey' ];

			if( $code === \Nino\Backup\Seal::AUTH )
				return $typed === true ? [ 422, 'the key does not open the archive', 'backups_key_wrong' ] : [ 422, 'the archive cannot be opened with this project\'s key', 'backups_key' ];

			return [ 422, 'the file is no backup', 'backups_upload_format' ];
		}

		// What an archive's id may look like: a dated backup, one made on
		// request (dated and timed, marked "-manual", see
		// \Nino\Modules\Backups::now(); the mark is optional because the ones
		// made before it existed have none and are read all the same), or the
		// safety snapshot a restore writes before it overwrites anything.
		// The snapshot used to match nothing here - not in this list, not in
		// apiRestore(), not in recovery.php - so "a wrong pick can itself be
		// undone", which the docblock, the panel's confirm text and both
		// manuals all promise, was true of a file only ssh could reach
		public const string ID_PATTERN = '/^(?:\d{4}-\d{2}-\d{2}(?:-\d{6}(?:-manual)?)?|pre-restore-\d{4}-\d{2}-\d{2}-\d{6})$/D';

		// The name an uploaded archive comes in: its id, behind what the download
		// put before it (apiDownload()) or nothing, and the extension it keeps. A
		// snapshot is not uploaded: it is the way out of a restore on the project
		// that made it, and no host in front of an id makes it one
		private const string UPLOAD_NAME_PATTERN = '/^(?:backup-(?!.*pre-restore-)[a-z0-9][a-z0-9.-]*-)?(\d{4}-\d{2}-\d{2}(?:-\d{6}(?:-manual)?)?)\.php$/D';

		/**
		 *	Available backup dates, most recent first - shared by
		 *	apiList() and the recovery page (\Nino\Admin\Recovery::handlePost())
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										[ "Y-m-d" | "Y-m-d-His-manual" | "Y-m-d-His" | "pre-restore-Y-m-d-His", ... ]
		 */
		public static function dates( array &$appData ): array {

			$dates 			= [];
			$snapshots	= [];

			$dir = self::_backupDir( $appData );

			foreach( $dir === false ? [] : ( glob( $dir. '/*.php' ) ?: [] ) as $file ) {

				$id = basename( $file, '.php' );

				if( preg_match( '/^\d{4}-\d{2}-\d{2}(?:-\d{6}(?:-manual)?)?$/', $id ) === 1 )
					$dates[] = $id;
				else if( preg_match( self::ID_PATTERN, $id ) === 1 )
					$snapshots[] = $id;
			}

			// By the date and time the name starts with: the mark behind them
			// decides nothing about age
			$byAge = static fn( string $a, string $b ): int => strcmp( substr( $b, 0, 17 ), substr( $a, 0, 17 ) ) ?: strcmp( $b, $a );

			usort( $dates, $byAge );
			rsort( $snapshots );

			// The dated backups first, the snapshots after them: a snapshot is
			// the way back out of a restore, not one of the daily copies
			// somebody picks from
			return array_merge( $dates, $snapshots );
		}

		/**
		 *	How an archive came to be, from its id: a snapshot, one made by hand -
		 *	with or without the mark, see ID_PATTERN - or a daily one
		 *
		 *	@param		string		$id						An id that matches ID_PATTERN
		 *
		 *	@return 	string									'snapshot', 'manual' or 'daily'
		 */
		public static function kind( string $id ): string {

			if( str_starts_with( $id, 'pre-restore-' ) === true )
				return 'snapshot';

			return preg_match( '/^\d{4}-\d{2}-\d{2}-\d{6}/', $id ) === 1 ? 'manual' : 'daily';
		}

		/**
		 *	What the list shows of every archive: its id, how it came to be and how
		 *	large the file is, in the order of dates()
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										[ [ 'id' => string, 'kind' => 'daily'|'manual'|'snapshot', 'size' => bytes ], ... ]
		 */
		public static function archives( array &$appData ): array {

			$dir 		= self::_backupDir( $appData );
			$result = [];

			foreach( self::dates( $appData ) as $id ) {
				// An archive that went while the list was made is not listed
				$size = $dir === false ? false : @filesize( $dir. '/'. $id. '.php' );
				if( $size !== false )
					$result[] = [ 'id' => $id, 'kind' => self::kind( $id ), 'size' => $size ];
			}

			return $result;
		}

		public static function log( string $action, array $data ): string {
			return match( $action ) {
				'backups/restore'	=> 'Restore Backup '. \Nino\Admin\Admin::postString( $data, 'date' ),
				'backups/now'			=> 'Create Backup',
				'backups/download'	=> 'Download Backup '. \Nino\Admin\Admin::postString( $data, 'date' ),
				default						=> '',
			};
		}

		/**
		 *	List available backup dates, most recent first
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiList( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			\Nino\Http::ok( $request, [
				'archives' => self::archives( $appData ),
				// The largest file the server takes in an upload, 0 where php names none
				'uploadLimit' => \Nino\Images::limits()['php'],
				// Whether the account may download and upload archives: full access only (see _fullAccess())
				'full' => self::_fullAccess( $appData ),
				'enabled' => ( $appData['/nino/admin/backups'] ?? true ) !== false,
				// Why today's automatic backup is missing, while it is (see
				// \Nino\Modules\Backups::missed())
				'missed' 	=> ( $appData['/nino/admin/backups'] ?? true ) !== false ? \Nino\Modules\Backups::missed( $appData ) : null,
				// The files today's daily archive lacks, because the request that made it held them open or because it cannot carry their names: no
				// failure (see \Nino\Modules\Backups::lacking())
				'lacking' => ( $appData['/nino/admin/backups'] ?? true ) !== false ? \Nino\Modules\Backups::lacking( $appData ) : null,
				// A run, daily or by hand, that ended without an end of its own and what ended it (see
				// \Nino\Modules\Backups::stopped())
				'stopped' => ( $appData['/nino/admin/backups'] ?? true ) !== false ? \Nino\Modules\Backups::stopped( $appData ) : null,
			] );
		}

		/**
		 *	Back up now: one more archive, named by date and time (see
		 *	\Nino\Modules\Backups::now()). The activity log line is written
		 *	by the dispatcher through log(), not by that call. An archive that
		 *	lacks files because this request holds a lock on them - a database in
		 *	a transaction, see \Nino\Backup::held() - is made all the same, and
		 *	the answer says so: 'notice', a code and its params as a restore's
		 *	has it, which the panel words in the interface language
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiNow( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			$held		= [];
			$unfit	= [];
			$result = \Nino\Modules\Backups::now( $appData, $held, $unfit );

			if( is_array( $result ) === true ) {
				\Nino\Http::fail( $request, $result[0], $result[1], (string) ( $result[2] ?? '' ), $result[3] ?? [] );
				return;
			}

			$note = \Nino\Backup::missingNote( $appData );

			// Files the archive lacks: the ones this request holds open, or - where there are none - the ones the archive cannot carry by their names; the second is said beside the
			// first, as a sentence of its own, in 'unfit'
			$notice = null;

			if( $held !== [] )
				$notice = [ 'code' => 'backups_held', 'params' => [ \Nino\Backup::nameList( $held ) ] ];
			elseif( $unfit !== [] )
				$notice = [ 'code' => 'backups_unfit', 'params' => [ \Nino\Backup::nameList( $unfit ) ] ];

			if( $notice !== null && $unfit !== [] )
				$notice['unfit'] = \Nino\Backup::nameList( $unfit );

			\Nino\Http::ok( $request, [ 'id' => $result ] + ( $notice !== null ? [ 'notice' => $notice ] : [] ) + ( $note !== null ? [ 'note' => $note ] : [] ) );
		}

		/**
		 *	Whether the account that asks holds full access, '/*' - the way the Users
		 *	panel tells it. Download and upload ask for it on top of the panel's own
		 *	permission: a download is every datum of the project in one file, and an
		 *	upload with a restore brings back any state the project had, with the
		 *	rights the accounts held then
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	bool
		 */
		private static function _fullAccess( array &$appData ): bool {

			$user = \Nino\Auth::getCurrentUser( $appData );

			return $user !== false && in_array( '/*', \Nino\Auth::permissions( $appData, $user ), true ) === true;
		}

		/**
		 *	Hand one archive over as it lies: encrypted, behind its stub, as a file
		 *	to save. The kernel sends it - in pieces, so that an archive of any size
		 *	costs one piece of memory (see "Answering a File" in docs/development.md)
		 *	- and the account that asked is the one the permission was asked of.
		 *	The path is the archive directory's and the id's, which ID_PATTERN
		 *	allows nothing else than a name of; a link is no archive.
		 *
		 *	No lock: an archive is written whole under another name and renamed into
		 *	its place, so a file that is there is complete, and one that goes while
		 *	it is sent (the retention of a backup that succeeded, a restore's
		 *	snapshots) is still read to its end by the open file, or is a 404 if it
		 *	went before - never half of a file
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiDownload( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			if( self::_fullAccess( $appData ) === false ) {
				\Nino\Http::fail( $request, 403, 'not allowed', 'backups_full_access' );
				return;
			}

			$id = \Nino\Admin\Admin::postString( \Nino\Admin\Admin::postData(), 'date' );

			if( preg_match( self::ID_PATTERN, $id ) !== 1 ) {
				\Nino\Http::fail( $request, 400, 'invalid date', 'backups_id_invalid' );
				return;
			}

			$dir 	= self::_backupDir( $appData );
			$path = $dir === false ? '' : $dir. '/'. $id. '.php';

			if( $path === '' || is_file( $path ) === false || is_link( $path ) === true ) {
				\Nino\Http::fail( $request, 404, 'unknown backup date', 'backups_gone' );
				return;
			}

			// The name says where the archive comes from: the host of the request,
			// kept to the characters of a host name, and the id - which is what the
			// upload reads the date and the kind from
			$host = (string) preg_replace( '/:\d+$/', '', strtolower( (string) ( $request['/nino/http/request']['header']['Host'] ?? '' ) ) );

			if( preg_match( '/^[a-z0-9][a-z0-9.-]{0,60}$/', $host ) !== 1 )
				$host = 'nino';

			$request['/nino/http/response']['body'] 	= '';
			$request['/nino/http/response']['file'] 	= $path;
			$request['/nino/http/response']['header']['Content-Type'] 				= 'application/octet-stream';
			$request['/nino/http/response']['header']['Content-Disposition'] 	= 'attachment; filename="backup-'. $host. '-'. $id. '.php"';
			$request['/nino/http/response']['header']['Cache-Control'] 				= 'private, no-store';
		}

		/**
		 *	Put an archive that was downloaded earlier back in the list, where it
		 *	is restored like any other. Nothing is overwritten and nothing is
		 *	deleted - the retention runs after a backup that succeeded and counts
		 *	the archive in its kind, which the answer says (see
		 *	\Nino\Modules\Backups::retention()).
		 *
		 *	What is checked, in this order, before the file is in its place:
		 *	the permission, php's own verdict on the upload, the name (the date
		 *	and the kind come from it: the archive carries no other mark of
		 *	either), that nothing of that name exists, the shape of the stub
		 *	(prefix, base64 and nothing else, suffix), that this project's key
		 *	opens it - an archive of another project's key is refused - and that
		 *	what it opens to is gzip. What is stored is written by this method:
		 *	the stub's prefix and suffix are its own constants and what lies
		 *	between them has been read as base64, so the file cannot be anything
		 *	that php would run beyond the exit of the stub, whatever was
		 *	uploaded. It is moved into its place with link(), which refuses an
		 *	existing name atomically, under the lock a restore and the daily run
		 *	take
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiUpload( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			if( self::_fullAccess( $appData ) === false ) {
				\Nino\Http::fail( $request, 403, 'not allowed', 'backups_full_access' );
				return;
			}

			$failure = \Nino\Admin\Admin::uploadError( $_FILES['file'] ?? null );

			if( $failure !== null ) {
				// An archive over the limit has a way in that php does not stand in
				if( $failure['code'] === 'upload_too_large' )
					\Nino\Http::fail( $request, $failure['status'], $failure['error'], 'backups_too_large', $failure['params'] );
				else
					\Nino\Http::fail( $request, $failure['status'], $failure['error'], $failure['code'], $failure['params'] );
				return;
			}

			$tmp 		= $_FILES['file']['tmp_name'] ?? null;
			$given 	= $_FILES['file']['name'] ?? null;

			if( is_string( $tmp ) === false || is_string( $given ) === false ) {
				\Nino\Http::fail( $request, 400, 'no file uploaded', 'upload_missing' );
				return;
			}

			// A name of the right shape that is no date or no time of day is none of a
			// backup either: ids sort by age, and a month 13 would sort as one
			if( preg_match( self::UPLOAD_NAME_PATTERN, basename( str_replace( '\\', '/', $given ) ), $match ) !== 1
				|| checkdate( (int) substr( $match[1], 5, 2 ), (int) substr( $match[1], 8, 2 ), (int) substr( $match[1], 0, 4 ) ) === false
				|| ( strlen( $match[1] ) > 10 && ( (int) substr( $match[1], 11, 2 ) > 23 || (int) substr( $match[1], 13, 2 ) > 59 || (int) substr( $match[1], 15, 2 ) > 59 ) ) ) {
				\Nino\Http::fail( $request, 400, 'the file name is none of a backup', 'backups_upload_name' );
				return;
			}

			$id 	= $match[1];
			$key 	= self::_key( $appData );

			// A copy in doubt is not "no key yet": nothing is made of it, and the archive is not checked against a key that may be the one in it
			if( $key === null ) {
				\Nino\Http::fail( $request, 500, 'the copy of the backup key could not be read', 'backups_key_copy' );
				return;
			}

			if( $key === false || strlen( $key ) !== 32 ) {
				\Nino\Http::fail( $request, 409, 'this project has no backup key yet', 'backups_upload_nokey' );
				return;
			}

			// Not waited for, as a restore does not wait: what holds it is a run that
			// reads and prunes this directory
			if( \Nino\Filesystem::lockFile( $appData, \Nino\Modules\Backups::LOCK_PATH, false ) === false ) {
				\Nino\Http::fail( $request, 409, 'a backup or a restore is running', 'backups_busy' );
				return;
			}

			$temp 	= '';
			[ $guardFiles ] = self::_guard();

			try {

				$dir = \Nino\Filesystem::getContentPath( $appData ). '/.backups';

				if( is_dir( $dir ) === false && @mkdir( $dir, 0755, true ) === false && is_dir( $dir ) === false ) {
					\Nino\Http::fail( $request, 500, 'the backup directory could not be created', 'backups_write' );
					return;
				}

				$final = $dir. '/'. $id. '.php';

				if( file_exists( $final ) === true ) {
					\Nino\Http::fail( $request, 409, 'an archive of that name exists', 'backups_upload_exists', [ $id ] );
					return;
				}

				$short = self::_roomForUpload( $appData, $dir, $tmp );

				if( $short !== null ) {
					\Nino\Http::fail( $request, ...$short );
					return;
				}

				$temp 		= $dir. '/upload-'. bin2hex( random_bytes( 6 ) ). '.tmp';
				$guardFiles->append( $temp );
				$staged 	= self::_stage( $tmp, $temp );

				if( $staged !== true ) {
					\Nino\Http::fail( $request, ...$staged );
					return;
				}

				// Whether this project's key opens it is the one proof that it is one
				// of its archives: every chunk of it is read and its tag checked, none of
				// it kept. An archive of format 1 is read whole, and a server that cannot
				// is told, before php runs out of memory in the middle of it
				if( \Nino\Backup\Seal::format( $temp ) === 1 ) {

					$short = \Nino\Modules\Backups::openShort( $appData, (int) @filesize( $temp ) );

					if( $short !== null ) {
						\Nino\Http::fail( $request, 413, 'the memory limit does not carry opening the archive', 'backups_upload_memory', $short );
						return;
					}
				}

				try {
					$opened = \Nino\Backup\Seal::open( $temp, $key, null, $head );
				}
				catch( \RuntimeException ) {
					\Nino\Http::fail( $request, 500, 'could not read upload', 'upload_server' );
					return;
				}

				if( $opened !== null ) {
					\Nino\Http::fail( $request, 422, $opened === \Nino\Backup\Seal::AUTH ? 'the archive cannot be opened with this project\'s key' : 'the file is no backup', $opened === \Nino\Backup\Seal::AUTH ? 'backups_upload_key' : 'backups_upload_format' );
					return;
				}

				if( $head !== "\x1f\x8b" ) {
					\Nino\Http::fail( $request, 422, 'the archive holds no gzip', 'backups_upload_format' );
					return;
				}

				// An existing name is refused by link() itself: a second upload of the
				// same name in the same moment does not replace the first
				if( @link( $temp, $final ) === false ) {

					if( file_exists( $final ) === true )
						\Nino\Http::fail( $request, 409, 'an archive of that name exists', 'backups_upload_exists', [ $id ] );
					else
						\Nino\Http::fail( $request, 500, 'the archive could not be put in its place', 'backups_write' );

					return;
				}

				$actor = \Nino\Auth::getCurrentUser( $appData );

				if( $actor !== false )
					\Nino\Admin\Admin::record( $appData, $actor['mail'], 'Upload Backup '. $id );

				\Nino\Http::ok( $request, [ 'id' => $id, 'kind' => self::kind( $id ), 'size' => (int) @filesize( $final ) ] + \Nino\Modules\Backups::retention( $appData, $id ) );
			}
			finally {
				if( $temp !== '' )
					@unlink( $temp );
				\Nino\Filesystem::unlockFile( $appData, \Nino\Modules\Backups::LOCK_PATH );
			}
		}

		/**
		 *	Read an uploaded file as the stub of an archive and write that stub
		 *	again, piece by piece, so that no more than a piece is in memory: its
		 *	prefix, then what lies between - base64, every piece of it decoding on
		 *	its own, nothing else - and its suffix. The prefix and the suffix are
		 *	the constants of the stub, checked against what the file starts and
		 *	ends with and written from the constants
		 *
		 *	@param		string		$from					The uploaded file
		 *	@param		string		$to						Where to write it, not existing yet
		 *
		 *	@return 	true|array								true, or [ http status, message, code ]
		 */
		private static function _stage( string $from, string $to ): true|array {

			$prefix = \Nino\Admin\Recovery::STUB_PREFIX;
			$suffix = \Nino\Admin\Recovery::STUB_SUFFIX;
			$size 	= (int) @filesize( $from );
			$inner 	= $size - strlen( $prefix ) - strlen( $suffix );

			// Room for the 28 bytes of iv and tag and a byte of ciphertext at least,
			// and base64 comes in fours
			if( $inner < 40 || $inner % 4 !== 0 )
				return [ 400, 'the file is no backup', 'backups_upload_format' ];

			$in = @fopen( $from, 'rb' );

			if( $in === false )
				return [ 500, 'could not read upload', 'upload_server' ];

			$out = @fopen( $to, 'xb' );

			if( $out === false ) {
				fclose( $in );
				return [ 500, 'the archive could not be written', 'backups_write' ];
			}

			$result = true;

			if( fread( $in, strlen( $prefix ) ) !== $prefix || fseek( $in, -strlen( $suffix ), SEEK_END ) !== 0 || fread( $in, strlen( $suffix ) ) !== $suffix )
				$result = [ 400, 'the file is no backup', 'backups_upload_format' ];

			if( $result === true && ( fseek( $in, strlen( $prefix ) ) !== 0 || fwrite( $out, $prefix ) !== strlen( $prefix ) ) )
				$result = [ 500, 'the archive could not be written', 'backups_write' ];

			// A multiple of four, so that each piece is base64 of its own
			$remaining = $inner;

			while( $result === true && $remaining > 0 ) {

				$piece = fread( $in, min( 786432, $remaining ) );

				if( $piece === false || $piece === '' || ( strlen( $piece ) % 4 !== 0 ) ) {
					$result = [ 500, 'could not read upload', 'upload_server' ];
					break;
				}

				// Base64 and nothing else - php's strict decoding skips white space -
				// with the padding where it belongs, at the very end
				$last = strlen( $piece ) === $remaining;

				if( preg_match( $last === true ? '/^[A-Za-z0-9+\/]*={0,2}$/D' : '/^[A-Za-z0-9+\/]+$/D', $piece ) !== 1 || base64_decode( $piece, true ) === false ) {
					$result = [ 400, 'the file is no backup', 'backups_upload_format' ];
					break;
				}

				if( fwrite( $out, $piece ) !== strlen( $piece ) ) {
					$result = [ 500, 'the archive could not be written', 'backups_write' ];
					break;
				}

				$remaining -= strlen( $piece );
			}

			if( $result === true && fwrite( $out, $suffix ) !== strlen( $suffix ) )
				$result = [ 500, 'the archive could not be written', 'backups_write' ];

			fclose( $in );

			if( fclose( $out ) === false && $result === true )
				$result = [ 500, 'the archive could not be written', 'backups_write' ];

			return $result;
		}

		/**
		 *	Restore one chosen backup date: snapshot the *current* state
		 *	first (see _safetySnapshot()), so a wrong choice is itself
		 *	undoable, then overwrite every file the backup contains.
		 *
		 *	A backup that comes from another version of Nino restores all the
		 *	same, and the answer says so: 'notice' - a code and its params, as
		 *	a failure names itself (see \Nino\Http::fail()) - which the panel
		 *	words in the interface language. The activity log says it in a line
		 *	of its own, written here: log() is handed the posted body alone and
		 *	could not know.
		 *
		 *	The line of the restore itself is written here too, for a failed one
		 *	as well (see recordRestore()): the shell writes a line for an answer
		 *	of 200 only, and asks the account that is signed in then - which
		 *	this restore has just ended. The activity log is none of what an
		 *	archive holds, so the line is there after the files were put back.
		 *
		 *	A restore that went through and left something out (see wentThrough()) ends as one that succeeded does and answers its 500 with the
		 *	notices; one that stopped halfway or was refused answers and ends where it is.
		 *
		 *	The session of the account that ran it ends here. The accounts and
		 *	their sessions are part of config.php, so an archive older than the
		 *	login would have ended it on the next request anyway and a younger
		 *	one would not - the panel says before it asks that the restore logs
		 *	out, and that is true either way. Not Auth::logoutUser(), which
		 *	writes this request's copy of the account record - the one from
		 *	before the restore - over the one the archive just put back
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiRestore( array &$appData, array &$request ): void {

			if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM ) === false )
				return;

			$date = \Nino\Admin\Admin::postString( \Nino\Admin\Admin::postData(), 'date' );

			if( preg_match( self::ID_PATTERN, $date ) !== 1 ) {
				\Nino\Http::fail( $request, 400, 'invalid date', 'backups_id_invalid' );
				return;
			}

			// Taken before the restore: the accounts and their sessions are part
			// of what it puts back, and the line is the actor's to be written
			$actor = \Nino\Auth::getCurrentUser( $appData );
			$notice = null;

			// The restore takes a safety copy first, which names every file a feature owns: the same refusal as
			// the backup's, before anything is touched. recovery.php, which is for when nothing else works, does not ask
			$refusal = \Nino\Backup::featureRefusal( $appData );
			$result = $refusal !== null ? [ 409, $refusal, 'backups_feature_refused', [ \Nino\Backup::nameList( [ (string) \Nino\Backup::refusedFeature( $appData ) ] ) ] ] : self::restore( $appData, $date, $notice );

			if( $actor !== false )
				self::recordRestore( $appData, $actor['mail'], $date, $result );

			// A restore that was refused, or stopped halfway, ends here: nothing of what follows is done for it. One that went through and left
			// something out (see wentThrough()) ends as a restore that succeeded does, and answers its failure with the notices
			if( $result !== true && self::wentThrough( $result ) === false ) {
				self::fail( $request, $result );
				return;
			}

			// What the restore removed that was made after the archive: its number, in the line of the log and in the answer, whichever notice there is
			if( ( $notice['removed'] ?? 0 ) > 0 && $actor !== false )
				\Nino\Admin\Admin::record( $appData, $actor['mail'], 'Restore Backup '. $date. ' removed '. $notice['removed']. ( $notice['removed'] === 1 ? ' file' : ' files' ). ' that '. ( $notice['removed'] === 1 ? 'was' : 'were' ). ' made after the archive (backups_restore_removed)' );

			if( $notice !== null && $actor !== false && str_starts_with( $notice['code'], 'backups_restore_removed' ) === false )
				\Nino\Admin\Admin::record( $appData, $actor['mail'], match( $notice['code'] ) {
					'backups_restore_stale' 		=> 'Files made after the archive were not removed: '. $notice['params'][0]. ' ('. $notice['code']. ')',
					'backups_unfit' 						=> 'The archive cannot carry the name of '. $notice['params'][0]. ', which it leaves out ('. $notice['code']. ')',
					'backups_restore_switched' 	=> 'Files made after the archive were not removed from the folders of features the archive switches on: '. $notice['params'][0]. ' ('. $notice['code']. ')',
					'backups_snapshot_held' 		=> 'The safety snapshot lacks the state of '. $notice['params'][0]. ', which this request held open ('. $notice['code']. ')',
					'backups_snapshot_raw' 			=> 'The safety snapshot of '. $notice['params'][0]. ' is the state as it was, with all its files ('. $notice['code']. ')',
					'backups_companions_left' 	=> 'The files an open database keeps beside itself stand beside '. $notice['params'][0]. ' files of the project, as they were ('. $notice['code']. ')',
					default 										=> 'Backup '. $date. ' comes from Nino '. $notice['params'][0]. ', this is '. $notice['params'][1]. ' ('. $notice['code']. ')' } );

			// The files that were left and the names the archive cannot carry, where another notice is the one that is said: a line each
			if( $notice !== null && $actor !== false && $notice['code'] !== 'backups_restore_stale' && is_string( $notice['kept'] ?? null ) === true )
				\Nino\Admin\Admin::record( $appData, $actor['mail'], 'Files made after the archive were not removed: '. $notice['kept']. ' (backups_restore_stale)' );

			if( $notice !== null && $actor !== false && $notice['code'] !== 'backups_restore_switched' && is_string( $notice['switched'] ?? null ) === true )
				\Nino\Admin\Admin::record( $appData, $actor['mail'], 'Files made after the archive were not removed from the folders of features the archive switches on: '. $notice['switched']. ' (backups_restore_switched)' );

			if( $notice !== null && $actor !== false && $notice['code'] !== 'backups_unfit' && is_string( $notice['unfit'] ?? null ) === true )
				\Nino\Admin\Admin::record( $appData, $actor['mail'], 'The archive cannot carry the name of '. $notice['unfit']. ', which it leaves out (backups_unfit)' );

			// The session ends with the restore (see above): the values of the
			// session go, the csrf token is a new one as at any change of the
			// session's identity, and the request carries no account any more
			\Nino\Runtime::unsetSessionValue( $appData, './nino/auth/current' );
			\Nino\Runtime::unsetSessionValue( $appData, './nino/auth/token' );
			\Nino\Csrf::rotateToken( $appData );
			unset( $appData['./nino/auth/current'] );

			$note = \Nino\Backup::missingNote( $appData );
			$more = ( $notice !== null ? [ 'notice' => $notice ] : [] ) + ( $note !== null ? [ 'note' => $note ] : [] );

			if( $result !== true ) {
				self::fail( $request, $result );
				$request['/nino/http/response']['body'] += $more;
				return;
			}

			\Nino\Http::ok( $request, [ 'ok' => true, 'restoredDate' => $date ] + $more );
		}

		/**
		 *	The answer of a restore that did not succeed: the failure as \Nino\Http::fail() has it, and the fields of its own that a restore that is
		 *	done in part names what it left (the fifth element of what restore() answers), each cleaned and cut to NAMED_FILES names with the number it holds
		 *	in all under 'totals' - shared with recovery.php
		 *
		 *	@param		array 		&$request			(reference) Current server request
		 *	@param		array 		$result				What restore() answered: [ http status, message, code, params, fields ]
		 *
		 *	@return 	void
		 */
		public static function fail( array &$request, array $result ): void {

			\Nino\Http::fail( $request, $result[0], $result[1], $result[2] ?? '', $result[3] ?? [] );

			// What the answer names, as the answer of a person's request: each name cleaned as the names of a log line are (printable ascii, cut), each field cut to
			// the few names the sentence can show, and under 'totals' how many names each field holds in all. The result of restore(), and what the activity log says
			// of it, stay as they were made
			if( is_array( $result[4] ?? null ) === true ) {

				$named		= [];
				$totals		= [];

				foreach( $result[4] as $field => $names ) {

					if( $field === 'cutTotal' )
						continue;

					$named[$field]	= \Nino\Backup::names( (array) $names, self::NAMED_FILES );
					$totals[$field]	= max( count( (array) $names ), $field === 'cut' ? (int) ( $result[4]['cutTotal'] ?? 0 ) : 0 );
				}

				$request['/nino/http/response']['body'] += $named + [ 'totals' => $totals ];
			}

		}

		/**
		 *	A sentence of the server as a param of an answer: printable ascii, cut at a length that holds what a person reads
		 *
		 *	@param		string		$sentence
		 *
		 *	@return 	string
		 */
		private static function _said( string $sentence ): string {
			return \Nino\Backup::names( [ $sentence ], 1, 240 )[0];
		}

		/**
		 *	A name for a line of the error log: printable ascii, and whole - a path that is cut there names no file to repair, and the activity log
		 *	cuts the line it writes (the answer's fields are cut by \Nino\Backup::names())
		 *
		 *	@param		string		$name					An archive name
		 *
		 *	@return 	string
		 */
		private static function _logged( string $name ): string {
			return \Nino\Backup::names( [ $name ], 1, PHP_INT_MAX )[0];
		}

		/**
		 *	Write the line of a restore into the activity log, for the one that
		 *	succeeded and for the one that did not - shared with recovery.php,
		 *	which has no account to name
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$actor				Who did it - an account's mail address, or the door recovery.php
		 *	@param		string		$date					The archive that was asked for
		 *	@param		true|array	$result				What restore() answered
		 *
		 *	@return 	void
		 */
		public static function recordRestore( array &$appData, string $actor, string $date, true|array $result ): void {
			// What a restore that is done in part says besides: the archive of the list that holds the state before (the last of its params), and
			// every part of what it names - the features whose callback failed, the files left as they are, the files a failed callback took out
			// of the staging, the files written while they were in use
			$what = '';

			if( $result !== true && in_array( $result[2] ?? '', [ 'backups_restore_partial', 'backups_restore_waiting', 'backups_restore_callback', 'backups_restore_inuse', 'backups_restore_both', 'backups_restore_written', 'backups_restore_heldleft', 'backups_restore_heldwritten' ], true ) === true ) {

				$what = ' in part, the state before is the archive '. (string) end( $result[3] );

				foreach( [ 'features' => ', the restore callback of %s failed', 'files' => ', %s in use and left as it is', 'taken' => ', %s not put back by the restore: the callback of the feature took it out and failed', 'written' => ', %s written while in use and possibly damaged', 'cut' => ', the copy of %s was not whole', 'waiting' => ', %s being written by another request and left as it was' ] as $field => $words )
					if( is_array( $result[4][$field] ?? null ) === true && $result[4][$field] !== [] )
						$what .= sprintf( $words, implode( ', ', $result[4][$field] ) );
			}

			\Nino\Admin\Admin::record( $appData, $actor, 'Restore Backup '. $date. ( $result === true ? '' : ' failed ('. $result[0]. ')'. $what ) );
		}

		/**
		 *	Restore one dated archive over the live project - the whole
		 *	operation, shared with recovery.php, which is what runs it when
		 *	nobody can log in any more. The caller has validated the date
		 *
		 *	One at a time, and not while the daily backup is being made: both
		 *	take the same lock, and a restore that does not get it at once
		 *	answers 409 and touches nothing - two of them would interleave two
		 *	copies of the files and two safety snapshots
		 *
		 *	What was made after the archive is removed, once everything of the archive is in place and where nothing was left out or failed - bar the callback of a feature
		 *	that failed, after which only the folders below data/ of the features without a callback are swept: the files of the
		 *	trees that the note of the archive's stamp says it holds whole, which the safety snapshot holds - so each of them is in the way back (see
		 *	\Nino\Backup::stale() for what is removed and what never is). The notice then carries the number as 'removed', and says the files that could not be removed
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$date					"Y-m-d", "Y-m-d-His" or "pre-restore-Y-m-d-His" (see ID_PATTERN)
		 *	@param		array|null	&$notice			(reference) Set where the archive comes from another version of Nino than the one that runs: [ 'code' => 'backups_restored_other_version', 'params' => [ from, to ] ]; or the notice of a safety snapshot or of files that stand beside a database, the strongest of those that apply (see _restoreFrom()); left as it was otherwise
		 *	@param		string|null	$key					Raw (not base64) 32-byte key that somebody typed: the archive is opened with it and not with this project's own, and is then judged for what it holds (see _restoreArchive()). Only recovery.php passes one - behind its own secret, and on purpose not the panel
		 *
		 *	@return 	true|array								True, or [ http status, message ] - and, where a person can cause it, the code of the failure as a third element, its params as a fourth and, for a restore that is done in part, the fields of the answer that name what it left as a fifth
		 */
		public static function restore( array &$appData, string $date, ?array &$notice = null, ?string $key = null ): true|array {

			if( \Nino\Filesystem::lockFile( $appData, \Nino\Modules\Backups::LOCK_PATH, false ) === false )
				return [ 409, 'a backup or a restore is running', 'backups_busy' ];

			// What the restore tells of the files it leaves out or cannot put back is raised when it is over, with its locks let go: the log of errors of the month is one of
			// the files it puts back from the archive, and a line written before that is a line the archive's file takes with it. A restore that returns or throws tells in the
			// finally below, one that the request ends in the middle of - an exit, a fatal error - from the function that hold() has the request shut down with
			// (see \Nino\Backup::hold()). The log gets no lock of the restore for it (see \Nino\Backup::lockPaths())
			$told = [];

			try {
				$dir = self::_backupDir( $appData );

				return \Nino\Backup::hold( static function() use ( &$appData, $dir, $date, &$notice, $key ): true|array {
					return self::_restoreArchive( $appData, $dir, $dir === false ? '' : $dir. '/'. $date. '.php', $notice, $key );
				}, $told );
			}
			finally {
				\Nino\Filesystem::unlockFile( $appData, \Nino\Modules\Backups::LOCK_PATH );
				\Nino\Backup::tell( $told );
			}
		}

		/**
		 *	Restore the archive somebody uploaded to recovery.php, in one go with the key it comes with: the
		 *	file is kept for this restore alone, in the archive directory under a name no list offers, and is
		 *	gone when the restore ends, whichever way it ends. The same stub check as an upload to the panel
		 *	(_stage()), the same lock and the same restore as for an archive of the list, with the key that
		 *	was typed - see restore()
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$uploaded			The uploaded file (php's temporary file)
		 *	@param		string		$key					Raw (not base64) 32-byte AES key, the one that was typed
		 *	@param		array|null	&$notice			(reference) See restore()
		 *
		 *	@return 	true|array								See restore(); a refusal for the memory carries the values of its sentence as a fourth element
		 */
		public static function restoreFile( array &$appData, string $uploaded, string $key, ?array &$notice = null ): true|array {

			if( \Nino\Filesystem::lockFile( $appData, \Nino\Modules\Backups::LOCK_PATH, false ) === false )
				return [ 409, 'a backup or a restore is running', 'backups_busy' ];

			$temp 	= '';
			$told 	= [];
			[ $guardFiles ] = self::_guard();

			try {

				$dir = \Nino\Filesystem::getContentPath( $appData ). '/.backups';

				if( is_dir( $dir ) === false && @mkdir( $dir, 0755, true ) === false && is_dir( $dir ) === false )
					return [ 500, 'the backup directory could not be created', 'backups_write' ];

				$short = self::_roomForUpload( $appData, $dir, $uploaded );

				if( $short !== null )
					return $short;

				$temp 		= $dir. '/upload-'. bin2hex( random_bytes( 6 ) ). '.tmp';
				$guardFiles->append( $temp );
				$staged 	= self::_stage( $uploaded, $temp );

				if( $staged !== true )
					return $staged;

				return \Nino\Backup::hold( static function() use ( &$appData, $dir, $temp, &$notice, $key ): true|array {
					return self::_restoreArchive( $appData, $dir, $temp, $notice, $key );
				}, $told );
			}
			finally {
				if( $temp !== '' )
					@unlink( $temp );
				\Nino\Filesystem::unlockFile( $appData, \Nino\Modules\Backups::LOCK_PATH );
				\Nino\Backup::tell( $told );
			}
		}

		/**
		 *	The restore itself, under the lock of restore()
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string|false	$dir				The archive directory, false where there is none
		 *	@param		string		$path					The archive's file
		 *	@param		array|null	&$notice			(reference) See restore()
		 *	@param		string|null	$entered			The key somebody typed, or null for this project's own
		 *
		 *	@return 	true|array								See restore()
		 */
		private static function _restoreArchive( array &$appData, string|false $dir, string $path, ?array &$notice, ?string $entered ): true|array {

			$began			= time();
			$projectKey = self::_key( $appData );
			$key 				= $entered ?? $projectKey;

			// No archive directory is the same as no archive: the download of an id that is gone names the same code. Where there is no copy of the key to open
			// an archive with, the one thing to hand over is the key
			if( $dir === false )
				return [ 404, 'no backup available', 'backups_gone' ];

			// A copy in doubt opens no archive of the list and is not "no copy": the answer is the one the run has for it, and nothing is written. A key that was typed
			// needs no copy: the restore goes on with it, and the safety snapshot is made with it as it is for a project that has none (see below)
			if( $key === null )
				return [ 500, 'the copy of the backup key could not be read', 'backups_key_copy' ];

			if( $key === false )
				return [ 404, 'no backup available', 'backups_upload_nokey' ];

			if( is_file( $path ) === false ) {
				return [ 404, 'unknown backup date', 'backups_gone' ];
			}

			// An archive of format 1 is read whole: a server that cannot carry it says so before php runs out of memory
			if( \Nino\Backup\Seal::format( $path ) === 1 ) {

				$short = \Nino\Modules\Backups::openShort( $appData, (int) @filesize( $path ) );

				if( $short !== null )
					return [ 413, 'the memory limit does not carry opening the archive', 'backups_upload_memory', $short ];
			}

			/*	tempnam() creates the file it names, and the archive was written
				beside it under that name plus '.tar.gz' - so the file tempnam()
				made stayed behind, one per restore, for the life of the server
				(885 of them in this container's temp directory from the test
				runs alone, the snapshot's included). And nothing below was
				checked or caught: an archive PharData could not read threw out
				of here, past the staging directory and the archive it had
				written, both left standing as well, and the panel answered a
				500 with nothing said. Everything this makes is removed on every
				way out now, and what fails answers a sentence. What an earlier
				restore left where php ended it is removed first, and the file
				tempnam() made is the lock that tells such a restore from this one
				(see \Nino\Backup::sweepTemp())	*/
			\Nino\Backup::sweepTemp( $appData );

			// The plain archive, what it is unpacked to and the snapshot of the project need room next to each other: said before any of
			// them is made, with the sizes
			$short = \Nino\Modules\Backups::restoreShort( $appData, (int) @filesize( $path ) );

			if( $short !== null )
				return [ 507, 'the disk has no room for a restore of the archive', 'backups_disk', $short ];

			$temp = \Nino\Backup::tempFile( $appData, 'restore' );
			if( $temp === false )
				return [ 500, 'the temporary restore file could not be created', 'backups_write' ];

			[ $tmpBase, $lease ] = $temp;

			$tmpGz 		= $tmpBase. '.tar.gz';
			$staging	= $tmpBase. '.staging';

			// What a request that php ends takes with it: the plain archive, config.php among it, is no file to leave in the temporary directory
			[ $guardFiles, $guardDirs ] = self::_guard();
			$guardFiles->exchangeArray( [ $tmpGz, $tmpBase ] );
			$guardDirs->exchangeArray( [ $staging ] );

			$locks = [];

			try {
				// The plain archive waits in the file PharData is to read, which only
				// its owner may read: config.php is among it. It is written chunk by
				// chunk as the archive is opened and used once every chunk of the file
				// has held - a file that was cut, changed or put together from two
				// ends in a tag that does not, and nothing of what was read is looked
				// at then. Not held in memory across the snapshot, which needs as much
				// again while it is made. The archive itself is not opened again: a
				// snapshot made in the second the archive was (a restore of a
				// snapshot) replaces it
				$handle = @fopen( $tmpGz, 'xb' );
				if( $handle === false )
					return [ 500, 'the backup could not be written for unpacking', 'backups_write' ];

				@chmod( $tmpGz, 0600 );
				fclose( $handle );

				try {
					$opened = \Nino\Backup\Seal::open( $path, $key, $tmpGz, $head );
				}
				catch( \RuntimeException $e ) {

					// The file that cannot be written is the plain copy; the one that cannot be opened for reading is the archive
					if( $e->getCode() === \Nino\Backup::WRITE_FAILED )
						return [ 500, 'the backup could not be written for unpacking', 'backups_write' ];

					// An archive of the list has an id to name; the file of an upload of the recovery page is kept for that restore alone and has none
					if( preg_match( self::ID_PATTERN, basename( $path, '.php' ) ) !== 1 )
						return [ 500, 'the backup could not be written for unpacking', 'backups_write' ];

					return [ 500, 'the backup could not be written for unpacking', 'backups_unreadable', [ basename( $path, '.php' ) ] ];
				}

				if( $opened !== null )
					return self::_failure( $opened, $entered !== null, strlen( $key ) === 32 );

				// One gzip stream: a tar that is cut in two members, or bytes behind the end, are what PharData refused and no reader of ours may join
				if( $head !== "\x1f\x8b" || \Nino\Backup::gzipOnly( $tmpGz ) === false )
					return [ 422, 'the archive holds no gzip', 'backups_upload_format' ];

				// Read before the snapshot and before anything is unpacked: the
				// names of its entries as the tar holds them, which the
				// unpacking would normalize into something harmless-looking (see
				// \Nino\Backup::refusal()). A refused archive costs nothing
				$entry		= null;
				$refused = \Nino\Backup::refusal( $tmpGz, $entry );
				if( $refused !== null )
					return self::_refused( $refused, $entry );

				// Unpacked into the staging directory before the snapshot, which
				// is the first thing that touches the project: what the unpacking
				// really made is read there (\Nino\Backup::staged()), so an
				// archive that got past the headers is refused without costing a
				// snapshot either
				$unpacked = self::_unpack( $tmpGz, $staging );
				if( $unpacked !== true )
					return $unpacked;

				// A key that was typed proves nothing about what the archive holds, where the
				// project's own key proves that this project made it: so of an archive that was opened
				// with a typed key nothing is read or copied before it is known to be data and
				// pictures (see \Nino\Backup::codeRefusal()) - nino.php is read by php in _restoreFrom()
				if( $entered !== null ) {
					$refused = \Nino\Backup::codeRefusal( $staging, $entry );
					if( $refused !== null )
						return self::_refused( $refused, $entry );
				}

				// A database that this very request holds - in a transaction, or open in write-ahead mode - and that the archive carries is not
				// written over, which no wait or file left out can make safe: the process that holds it is the one that restores, and it goes on
				// writing pages of the old state into the new content (rollback journal: the file is corrupt; write-ahead log: the state of the
				// archive is lost). Looked at here, before anything is read or opened that could end the locks of this process (closing any
				// descriptor of a file drops them) and before anything is made or changed: the whole restore is refused (see \Nino\Backup::heldByRequest()).
				// A file that a feature with a hook handed over is not asked about here: the feature may put it back itself in its callback of
				// the restore and take it out of the staging, with its own connection open as the manual's example does. What it leaves in the staging
				// is looked at a second time after the callbacks, right before the files are copied (see _restoreFrom()). An archive of another project is not
				// believed about what it hands over: all of its files are asked about
				$handed = $entered === null ? array_keys( array_filter( \Nino\Backup::handedOver( $appData, $staging, self::_stampCopies( $staging ) ) ) ) : [];
				$mine		= \Nino\Backup::heldByRequest( $appData, $staging, $handed );

				if( $mine !== [] ) {

					foreach( $mine as $name )
						trigger_error( 'Restore: '. self::_logged( $name ). ' is held open by this request and the restore was refused as a whole', E_USER_WARNING );

					return [ 409, 'this request holds a database the restore would write over', 'backups_restore_held', [ \Nino\Backup::nameList( $mine ) ] ];
				}

				// The way back out, before anything is touched - and a snapshot
				// that cannot be made is a restore that does not start. Made with the key the project
				// has now: after an archive of another project's key it is the one key that is not in
				// the project any more, and the snapshot is then opened with it typed in at recovery.php
				// (a project that has no key of its own makes it with the one that was typed)
				// The disks the files are copied back to have the room for them: said with the numbers before anything is touched
				$short = \Nino\Backup::restoreRoom( $appData, $staging );

				if( $short !== null )
					return [ 507, 'the disk of the project has no room for the files of the archive', 'backups_disk', $short ];

				// What an earlier restore that php ended left beside the files (see _sweepBeside()) is taken away before anything is made or packed
				self::_sweepBeside( $appData, $staging, $began );

				// The id of the safety snapshot is taken here, with its wait for the next second where a snapshot of this one is there - a restore a moment ago -,
				// before a lock of a writer is held: the writers are not kept waiting for it. The restore's own lock is held, which no other producer of an archive
				// takes a name under, and the link that puts the snapshot in its place refuses a name that has been taken meanwhile. The state before that restore is
				// kept by an archive of its own
				$name = \Nino\Modules\Backups::freeId( $dir, 'pre-restore-', '' );

				if( $name === null )
					return [ 409, 'the archives carry a later time than the clock of the server', 'backups_clock' ];

				// The files that a writer reads, changes and writes back go back under the locks their writers take (see \Nino\Backup::lockPath() and
				// lockFiles()), all of them held before the first byte is put back and before the snapshot - as many as the limit of open files lets the
				// restore hold (see \Nino\Backup::locksHeld()), the rest one at a time as each file is put back. A writer that waits for one of them reads
				// the file as it is put back, and a project that is being written to is refused here, with nothing made and nothing changed. A lock is
				// let go as its file is in place, the rest at the end (the finally below)
				$locks	= \Nino\Backup::lockPaths( $staging );
				$busy		= \Nino\Backup::lockFiles( $appData, array_slice( $locks, 0, \Nino\Backup::locksHeld() ) );

				if( $busy !== true )
					return [ 409, 'another request is writing a file the restore has to put back', 'backups_restore_busy', [ $busy ] ];

				$snapshot = '';
				$hook 		= '';
				$short 		= [];
				$raw			= [];
				$held			= [];
				$snap			= [];
				$unfit		= [];

				try {
					$snapshot = self::_safetySnapshot( $appData, $dir, is_string( $projectKey ) === true && strlen( $projectKey ) === 32 ? $projectKey : $key, $name, $hook, $short, $raw, $held, $snap, $unfit );
				}
				catch( \RuntimeException $e ) {

					// The disk that the copies the features handed over filled, with the sizes; and the feature that could not hand its data over, by its key
					if( $e->getCode() === \Nino\Backup::DISK_SHORT && $short !== [] )
						return [ 507, 'the disk has no room for the safety snapshot', 'backups_disk', $short ];

					if( $e->getCode() === \Nino\Backup::HOOK_FAILED && $hook !== '' )
						return [ 500, 'the safety snapshot could not be made: '. $e->getMessage(), 'backups_hook', [ $hook ] ];

					// A snapshot of the name was made meanwhile: the restore has not begun, and answers as it does for a run that goes on
					if( $e->getCode() === \Nino\Backup::NAME_TAKEN )
						return [ 409, 'a backup or a restore is running', 'backups_busy' ];

					// A file of the project that could not be read, or that changed while the snapshot was packed: named in the answer and in the log, and the restore has not begun
					if( \Nino\Backup::sourceName( $e ) !== null ) {

						trigger_error( 'Restore: the safety snapshot could not be made: '. $e->getMessage(), E_USER_WARNING );

						return [ 500, 'the safety snapshot could not be made: '. $e->getMessage(), 'backups_source', [ (string) \Nino\Backup::sourceName( $e ) ] ];
					}

					// A write that failed has its code; anything else is a failure the person is told in the sentence of the server
					if( $e->getCode() === \Nino\Backup::WRITE_FAILED )
						return [ 500, 'the safety snapshot could not be made: '. $e->getMessage(), 'backups_write' ];

					return [ 500, 'the safety snapshot could not be made: '. $e->getMessage(), 'backups_failed', [ self::_said( 'the safety snapshot could not be made: '. $e->getMessage() ) ] ];
				}

				return self::_restoreFrom( $appData, '', $tmpGz, $staging, $notice, true, true, $snapshot, $raw, $entered !== null, $held, $snap, $unfit );
			}
			finally {
				\Nino\Backup::unlockFiles( $appData, $locks );
				@unlink( $tmpGz );
				if( is_dir( $staging ) === true )
					\Nino\Filesystem::removeDir( $staging );
				@unlink( $tmpBase );
				fclose( $lease );
				$guardFiles->exchangeArray( [] );
				$guardDirs->exchangeArray( [] );
			}
		}

		/**
		 *	The names of the files of an unpacked archive, as the archive holds them
		 *
		 *	@param		string		$staging			Absolute path of the directory the archive was unpacked into
		 *
		 *	@return 	array										Name relative to the staging, with a slash, as keys
		 */
		private static function _archived( string $staging ): array {

			$root		= rtrim( $staging, DIRECTORY_SEPARATOR );
			$names	= [];

			foreach( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::LEAVES_ONLY, \RecursiveIteratorIterator::CATCH_GET_CHILD ) as $file )
				$names[str_replace( DIRECTORY_SEPARATOR, '/', substr( $file->getPathname(), strlen( $root ) + 1 ) )] = true;

			return $names;
		}

		/**
		 *	The 'copies' of the stamp of an unpacked archive, as _restoreFrom() reads them: the archive names of the files that features handed over whole.
		 *	The stamp is php that the archive carries, so this is asked of an archive that is the project's own or whose code has been looked at
		 *	(see \Nino\Backup::codeRefusal()); a stamp that cannot be read says there are none
		 *
		 *	@param		string		$staging			Absolute path of the directory the archive was unpacked into
		 *
		 *	@return 	array
		 */
		private static function _stampCopies( string $staging ): array {

			if( is_file( $staging. '/nino.php' ) === false )
				return [];

			try {
				$stamp = include $staging. '/nino.php';
			}
			catch( \Throwable ) {
				return [];
			}

			return is_array( $stamp ) === true && is_array( $stamp['copies'] ?? null ) === true ? $stamp['copies'] : [];
		}

		/**
		 *	What a restore answers for an archive that holds what it does not take: the sentence of the reader, and the entry as a parameter of the
		 *	code where the reader named one. An archive that is cut, none or has data behind its end names no entry, and is a file that is none of ours
		 *
		 *	@param		string		$refused			What \Nino\Backup::refusal(), staged() or codeRefusal() answered
		 *	@param		string|null	$entry				The entry it named, as it is written for a sentence, null where it named none
		 *
		 *	@return 	array										[ http status, message, code ] and, for an entry, its params
		 */
		private static function _refused( string $refused, ?string $entry ): array {
			return $entry === null ? [ 422, $refused, 'backups_upload_format' ] : [ 422, $refused, 'backups_archive_entry', [ $entry ] ];
		}

		/**
		 *	Unpack the archive into the staging directory and read what came out
		 *
		 *	@param		string		$tmpGz				The .tar.gz
		 *	@param		string		$staging			Where to unpack it, not existing yet
		 *
		 *	@return 	true|array							true, or [ http status, message ]: 500 for an archive that cannot be unpacked, 422 for one that holds what a restore must not take
		 */
		private static function _unpack( string $tmpGz, string $staging ): true|array {

			if( @mkdir( $staging, 0700, true ) === false )
				return [ 500, 'the restore staging directory could not be created', 'backups_write' ];

			// An archive that cannot be read - a file somebody truncated or replaced that still decrypts - is
			// answered with what is wrong with it, and no path
			$unwritten = false;
			$failure 	 = \Nino\Backup::unpack( $tmpGz, $staging, $unwritten );

			if( $failure !== null )
				return [ 500, 'the backup could not be unpacked: '. $failure, $unwritten === true ? 'backups_write' : ( $failure === 'the backup could not be read' ? 'backups_failed' : 'backups_upload_format' ), $unwritten === true || $failure !== 'the backup could not be read' ? [] : [ self::_said( 'the backup could not be unpacked: '. $failure ) ] ];

			$entry		= null;
			$refused	= \Nino\Backup::staged( $staging, $entry );

			return $refused === null ? true : self::_refused( $refused, $entry );
		}

		/**
		 *	Unpack the decrypted archive into the staging directory and copy
		 *	it over the project - restore()'s own second half, with the temp
		 *	files it works on removed by restore() whichever way this leaves
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$gz						The decrypted .tar.gz bytes; not read where $written says they are in $tmpGz
		 *	@param		string		$tmpGz				Where to write them for PharData
		 *	@param		string		$staging			Where to unpack them, not existing yet
		 *	@param		array|null	&$notice			(reference) See restore()
		 *	@param		bool			$written			Whether $tmpGz holds the archive already
		 *	@param		bool			$unpacked			Whether the archive is unpacked into $staging already (see _unpack())
		 *	@param		string		$snapshot			The id of the safety snapshot
		 *	@param		array 		$raw					The keys of the features whose files the snapshot holds as they lie
		 *	@param		bool			$foreign			Whether the archive is not this project's own
		 *	@param		array 		$held					The archive names of the files the safety snapshot lacks because this request holds a lock on them
		 *	@param		array 		$snap					The files of the project the safety snapshot holds, see _safetySnapshot(): the ones a restore may remove where the archive does not have them
		 *	@param		array 		$unfit				The archive names of the files the safety snapshot lacks because the archive cannot carry their names: told, and never removed
		 *
		 *	@return 	true|array							true, or [ http status, message ]
		 */
		private static function _restoreFrom( array &$appData, string $gz, string $tmpGz, string $staging, ?array &$notice = null, bool $written = false, bool $unpacked = false, string $snapshot = '', array $raw = [], bool $foreign = false, array $held = [], array $snap = [], array $unfit = [] ): true|array {

			if( $written === false && @file_put_contents( $tmpGz, $gz ) !== strlen( $gz ) )
				return [ 500, 'the backup could not be written for unpacking' ];

			if( $unpacked === false ) {
				$result = self::_unpack( $tmpGz, $staging );
				if( $result !== true )
					return $result;
			}

			// A file of the archive whose name the safety snapshot cannot hold is not put back: the live file stays as it lies, and the answer names it with the files of the
			// project the snapshot left out (see \Nino\Backup::dropUnfit())
			$unfit = array_values( array_unique( array_merge( $unfit, \Nino\Backup::dropUnfit( $staging ) ) ) );

			// The note of where the archive comes from (see \Nino\Backup::stamp())
			// is no file of the project: it is read from the staged copy and taken
			// out of it, since the copy below puts every top-level entry somewhere
			// and this one would land beside index.php. An archive made before
			// there was a note has none, and there is nothing to say then
			$stagedStamp = $staging. '/nino.php';
			$copies			 = [];
			$other			 = null;
			$trees			 = [];
			$except			 = [];
			$archived		 = [];

			if( is_file( $stagedStamp ) === true ) {

				$stamp = include $stagedStamp;
				unlink( $stagedStamp );

				if( is_array( $stamp ) === true && is_string( $stamp['nino'] ?? null ) === true && $stamp['nino'] !== \Nino\VERSION )
					$other = [ 'code' => 'backups_restored_other_version', 'params' => [ $stamp['nino'], \Nino\VERSION ] ];

				// The files a feature handed over whole, as the archive lists them: of those, and of no other file, the companions go (see \Nino\Backup::dropCompanions())
				$copies = is_array( $stamp ) === true ? ( $stamp['copies'] ?? [] ) : [];

				// The trees the archive holds whole, and what it says it left out of them, with the names it holds - read before a callback or a file in use takes
				// one out of the staging: where what was made after the archive is removed at the end (see \Nino\Backup::stale()). The note of an archive of this
				// project only: one that was opened with a key that was typed says nothing a restore may rely on to take a file of the project away. The names the stamp
				// calls unfit count: an archive of a php or a kernel that carried fewer names left them out, and the snapshot of this one holds the live files of those names
				if( $foreign === false && $snap !== [] && is_array( $stamp ) === true && is_array( $stamp['whole'] ?? null ) === true ) {

					$trees		= array_values( array_filter( $stamp['whole'], 'is_string' ) );
					$except		= array_flip( array_filter( array_merge( (array) ( $stamp['left'] ?? [] ), (array) ( $stamp['held'] ?? [] ), (array) ( $stamp['unfit'] ?? [] ) ), 'is_string' ) );
					$archived	= self::_archived( $staging );
				}
			}

			// The answer has one notice, and the strongest of those that apply is the one it carries: the files beside a database that stand and are to be removed by hand
			// (below, where the restore finds them), then a safety snapshot that lacks the state of files this request held open - what is missing cannot be restored from
			// it, and the way back after an update is an archive of another version -, then the version the archive comes from, then a safety snapshot that holds a
			// feature's files as they were. None of them is a failure
			if( $held !== [] )
				$notice = [ 'code' => 'backups_snapshot_held', 'params' => [ \Nino\Backup::nameList( $held ) ] ];
			elseif( $other !== null )
				$notice = $other;
			elseif( $raw !== [] )
				$notice = [ 'code' => 'backups_snapshot_raw', 'params' => [ implode( ', ', $raw ) ] ];

			$configPath = \Nino\Filesystem::getConfigPath( $appData );

			// config.php belongs under configPath, not root - see
			// \Nino\Filesystem::getConfigPath()'s docblock. Extracting it straight
			// to root like every other file would restore it to the wrong place,
			// and under a hardened NINO_CONFIG_DIR setup would additionally leak
			// a stray copy back into the webroot - so it's staged first and moved
			// separately from the rest of the archive.
			$stagedConfig = $staging. '/config.php';

			// config.php is the one file every request reads at boot. Written in
			// place, a request booting mid-write read a half-written file - an
			// include of a truncated var_export either fatals or returns
			// something that is not an array, and AppData::init() answers that
			// with "config.php exists but did not return an array" for everybody
			// until the write finished. Renamed over it instead, under the same
			// lock every other writer of that file takes, so a reader sees the
			// old file or the new one and nothing in between
			if( is_file( $stagedConfig ) === true ) {

				// Held since the restore began; where a snapshot that ran since let it go, it is asked for once more, for the whole time
				$busy = \Nino\Backup::lockFiles( $appData, [ '/config.php' ] );

				if( $busy !== true )
					return [ 409, 'another request is writing a file the restore has to put back', 'backups_restore_busy', [ $busy ] ];

				if( \Nino\Filesystem::lockFile( $appData, '/config.php' ) === false )
					return [ 500, 'could not lock config.php for the restore', 'backups_write' ];

				$target	= $configPath. '/config.php';
				$temp		= $target. '.'. bin2hex( random_bytes( 6 ) ). '.tmp';

				if( @copy( $stagedConfig, $temp ) === false || @rename( $temp, $target ) === false ) {
					@unlink( $temp );
					\Nino\Filesystem::unlockFile( $appData, '/config.php' );
					return [ 500, 'could not write config.php', 'backups_write' ];
				}

				\Nino\Filesystem::unlockFile( $appData, '/config.php' );
				unlink( $stagedConfig );
			}

			// The outbox of the mail is no part of any restore, whatever the archive carries
			\Nino\Backup::dropOutbox( $staging );

			// A module that keeps state a restore must not simply overwrite
			// rewrites its staged files here, before the copy below - the
			// Newsletter module merges its removal record this way (see its
			// callbackRestore()). Restore itself knows no module: whatever
			// registered on '/nino/admin/restore' gets the live data
			// directory (read only) and the extracted backup. A callback that
			// throws does not end the restore - config.php is replaced when they run -:
			// what is left in the staging of its files is copied as if it had
			// none, and the answer names it (see \Nino\Backup::restoreCallbacks())
			$restoreArgs = [ 'dataDir' => \Nino\Filesystem::path( $appData, '/data' ), 'staging' => $staging ];
			$listed			 = \Nino\Backup::handedOver( $appData, $staging, $copies );
			$took				 = [];
			$strays			 = [];
			$thrown 		 = \Nino\Backup::restoreCallbacks( $appData, $restoreArgs, array_keys( array_filter( $listed ) ), $took, $strays );

			// The archive's own layout is flat - text/, elements/, templates/,
			// assets/, images/, data/, blocks/, fonts/ - and they do not share
			// one destination on disk: everything but images and fonts is
			// private and resolves against the private root (see
			// \Nino\Filesystem::PRIVATE_DIRS), and blocks/ is private/blocks/
			// (see \Nino\Backup::target()). Copied one top-level entry at a
			// time rather than as a single tree, so each lands wherever this
			// project actually keeps it. What a directory of the archive holds
			// replaces the file of the same name on disk; the folder is made
			// where it is missing. A file on disk that the archive has not is
			// removed after the copy, where the archive says it holds the tree
			// of the file whole (see below), and is left alone otherwise: an
			// archive that does not say so - one that has no blocks/ or fonts/
			// because it was made before there were any - puts nothing there
			// and takes nothing away
			//
			// A file is written beside the file it replaces and renamed over it, under the lock its writers take (see _putBack()), so that a writer that
			// read the file before does not write on top of what is put back and a reader never sees half a file. A database that was handed over whole
			// is the exception: it is written over in place, and its size is what says that it is whole
			//
			// Every copy is asked how it went and every file is looked at after it: a disk that fills up leaves files that are cut off, and
			// a restore that says it was done over such a site is the worst answer there is
			$unfinished = false;
			$cut				= [];
			$cutAll			= 0;
			$held				= [];

			// What an archive carries of a database that a feature hands over whole (see \Nino\Backup::stage()) is that one file: the files an open
			// database keeps beside itself in the project would be applied to the copy that is put there, so they go - and where one cannot be
			// removed, the answer is the one for a restore that is done in part
			$left = 0;

			// A database that was handed over whole and that a feature has not taken over in its callback is not written over while a process holds
			// a lock on the live file: the copy goes into the file the process works on, which then goes on writing pages of the old state into
			// the new content. Its staged file is taken out, so that the copy below does not touch it and the files beside it are not taken away (what
			// is not staged is not handed over), and they stay for the process that uses them. The look and the copy are not one step: it is made
			// here, and a second time right before the files of data/ are copied - a file that is held by then is left as well, though the files beside it
			// were taken away by the step between - and once more right after, for a file that was held while it was written: it cannot be
			// undone, and the answer says that it may be damaged. A process that takes its lock between two of the looks is not seen
			//
			// A file that this very request holds is told from one that another process holds: it is the request's own (a callback of the restore
			// that has just opened its database and begun a transaction, a hook of the safety snapshot), whatever the list of the locks says of the
			// process, and it has the words of its own holder, not those of another process. The list of the locks names both (see \Nino\Backup::inUse())
			$inUse		= [];
			$written	= [];
			$heldHere	= [];
			$writtenHere = [];
			$look			= static function() use ( &$appData, $staging, $copies, $foreign, $listed ): array {

				$own = \Nino\Backup::heldByRequest( $appData, $staging );

				return [ $own, array_values( array_diff( \Nino\Backup::inUse( $appData, $staging, $copies, $foreign, $listed ), $own ) ) ];
			};
			$leave		= static function() use ( $staging, &$inUse, &$heldHere, $look ): void {

				[ $own, $other ] = $look();

				foreach( $own as $name ) {
					@unlink( $staging. '/'. $name );
					trigger_error( 'Restore: '. self::_logged( $name ). ' is held open by this request and was left as it is, with the files beside it', E_USER_WARNING );
					$heldHere[] = $name;
				}

				foreach( $other as $name ) {
					@unlink( $staging. '/'. $name );
					trigger_error( 'Restore: '. self::_logged( $name ). ' is in use by another process and was left as it is, with the files beside it', E_USER_WARNING );
					$inUse[] = $name;
				}
			};

			$leave();

			if( \Nino\Backup::dropCompanions( $appData, $staging, $copies, $foreign, $left, $listed ) === false ) {
				$unfinished = true;
				$cut[]			= 'the files beside a database';
				$cutAll++;
			}

			// An archive of another project is not believed about what to take away: the operator is told beside how many files the companions stand
			if( $left > 0 )
				$notice = [ 'code' => 'backups_companions_left', 'params' => [ (string) $left ] ];

			// The files that are read-modify-written by their writers first, so that their locks are let go early: the large trees come last
			$first		= array_flip( [ 'text', 'elements', 'templates', 'data', 'assets', 'blocks', 'fonts', 'images' ] );
			$entries	= glob( $staging. '/*' ) ?: [];

			usort( $entries, static fn( string $one, string $other ): int => ( $first[basename( $one )] ?? 99 ) <=> ( $first[basename( $other )] ?? 99 ) );

			foreach( $entries as $entry ) {

				$name		= basename( $entry );
				$target = \Nino\Backup::target( $appData, $name );

				if( $name === 'data' )
					$leave();

				$whole	 = true;
				$inPlace = [];

				// What a feature keeps below data/ that is no php - a database - and what a feature handed over whole: written over the live file, as it
				// always was. A process that has such a file open keeps the file it opened, which a rename would leave to it
				if( $name === 'data' )
					foreach( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $entry, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::LEAVES_ONLY ) as $file ) {

						$one = 'data'. str_replace( DIRECTORY_SEPARATOR, '/', substr( $file->getPathname(), strlen( $entry ) ) );

						if( \Nino\Backup::renamed( $one ) === true && isset( $listed[$one] ) === false )
							continue;

						$inPlace[] = $one;
						$to 			 = $target. substr( $one, 4 );

						// A folder above the file that is a link out of the folders open_basedir allows is never followed: the file is not put back, which is told as any file that cannot be written is
						if( \Nino\Backup::refused( dirname( $to ) ) === true ) {
							$whole = false;
							continue;
						}

						if( \Nino\Filesystem::copyDir( $file->getPathname(), $to ) === false || self::_whole( $file->getPathname(), $to ) === false )
							$whole = false;
					}

				[ $lost, $waiting ] = is_dir( $entry ) === true ? self::_putBack( $appData, $entry, $target, $name, $inPlace ) : [ @copy( $entry, $target ) === false || self::_whole( $entry, $target ) === false ? [ $name ] : [], [] ];

				if( $whole === false || $lost !== [] ) {
					$unfinished = true;

					// The entry is named where a copy in place fell short, the files where they could not be put back - the first few, then the entry
					if( $whole === false || count( $lost ) > self::NAMED_FILES )
						$cut[] = $name;

					foreach( array_slice( $lost, 0, self::NAMED_FILES ) as $one )
						if( $one !== $name )
							$cut[] = $one;

					// What the field would hold with every file of it: the answer says that number beside the names it shows
					$cutAll += ( $whole === false || count( $lost ) > self::NAMED_FILES ? 1 : 0 ) + count( array_diff( $lost, [ $name ] ) );
				}

				// A file that another request was writing for as long as the restore waits: it is as it was, and no disk is full for it
				foreach( $waiting as $one )
					$held[] = $one;

				if( $name === 'data' ) {

					[ $writtenHere, $written ] = $look();

					foreach( $writtenHere as $one )
						trigger_error( 'Restore: '. self::_logged( $one ). ' was held open by this request while it was put back and may be damaged', E_USER_WARNING );

					foreach( $written as $one )
						trigger_error( 'Restore: '. self::_logged( $one ). ' was in use by another process while it was put back and may be damaged', E_USER_WARNING );
				}
			}

			// What was made after the archive, in the trees it holds whole, goes last: everything of the archive is in place at this point, and a restore that stopped
			// anywhere before removes nothing. Only where nothing was left out or failed (a callback of a feature that failed allows the folders below data/ of the features without a callback, see $clean) - a restore that is done in part is repeated, and removes then. What the
			// safety snapshot does not hold is no file of the list (see \Nino\Backup::stale()), so each file that goes is in the snapshot
			$removed	= 0;
			$kept			= [];
			$switched	= [];

			// Clean is what the answer would be as well: none of the fields of a restore that left something out or failed is set (see $fields below) - bar the callbacks
			// of features that failed. Where one did, only the folders below data/ of the features that have no callback are swept, never a tree (images, assets and the
			// rest): a feature with a callback may keep files in a tree that belong to the data it did not put back (the banner of an event that the database it kept
			// names), and the sweep of the trees would remove them. The folder of a feature without a callback is what the failure leaves in doubt for nobody: the theme
			// relies on the sweep, and a callback of another feature that fails - one that put nothing of its data in the staging out of the way - would otherwise leave
			// a mix of the archive and of what was made after it there. The sweep after a failure is for the case where the callback handed nothing over: a callback that took
			// a file out of the staging and then failed is in $took, which keeps the sweep off (the CRM does that before it fails on a database that is held, damaged, from
			// another project or newer: such a restore sweeps nothing, measured with the catalogue features). A callback that no feature owns (a function, a closure, a class
			// of the kernel or of app/) names no folder: where one of those failed - beside a callback of a feature that failed as well - nothing is known of what it left,
			// and nothing is swept
			$clean		= $unfinished === false && array_filter( [ $strays, $heldHere, $inUse, $took, $writtenHere, $written, $cut, $held ] ) === [];
			$swept		= $thrown === [] ? $trees : array_values( array_filter( $trees, static fn( mixed $name ): bool => str_starts_with( (string) $name, 'data/' ) === true ) );

			// The folders of the features that the archive switches on and whose callbacks are not known are named whether the restore was clean or not: naming only reads, and
			// removes nothing. Without a list of the files the safety snapshot holds, or without the note of the archive (where no $swept is), there is nothing to name. An answer
			// of a restore done in part (backups_restore_partial and the others of $fields) carries no notice to the panel or the recovery page, this one among them
			if( $swept !== [] )
				$switched = \Nino\Backup::switched( $appData, $swept, $snap, $archived, $except );

			if( $swept !== [] && $clean === true ) {

				$stale = \Nino\Backup::stale( $appData, $swept, $snap, $archived, $except );

				// The snapshot is marked before the first file goes (see _pruneSnapshots()): a restore that stops in the middle of its removals leaves the mark, and one that
				// removed nothing takes it away
				$backups	= self::_backupDir( $appData );
				$marker		= $backups === false || $snapshot === '' ? null : static function( bool $on ) use ( $backups, $snapshot ): void {

					if( $on === true && is_file( $backups. '/'. $snapshot. '.php' ) === true )
						@touch( $backups. '/'. $snapshot. self::KEPT );
					elseif( $on === false )
						@unlink( $backups. '/'. $snapshot. self::KEPT );
				};

				if( $stale !== [] )
					[ $removed, $kept ] = \Nino\Backup::sweep( $appData, $stale, $staging, is_dir( $staging. '/blocks' ), $marker );

				// The bound of the snapshots that hold removed files is made good with this one counted: it was made before it had its mark
				if( $removed > 0 && $backups !== false )
					self::_pruneSnapshots( $appData, $backups );
			}

			foreach( $kept as $name )
				trigger_error( 'Restore: '. self::_logged( $name ). ' was made after the archive and was not removed: it is in use, was written meanwhile, is too new to be told from a file the snapshot holds, lies below a link or cannot be removed', E_USER_WARNING );

			// What the restore tells of the files: the notice that is there stays where it is stronger (the snapshot that lacks files, the files beside a database that stand,
			// another version, the snapshot of the state as it was) and the rest is said beside it as sentences of their own, from the keys 'removed' (how many), 'kept' (the names
			// of the files that were left, with 'snapshot'), 'unfit' (the names the archive cannot carry) and 'switched' (the folders of features the archive switches on that hold
			// files it does not have). Where there is no notice, the first of them is the notice. The params
			// of each are one or two: the recovery page words a notice of two params as the one of another version of Nino
			$unfitNames = $unfit === [] ? '' : \Nino\Backup::nameList( $unfit );

			if( $notice === null ) {

				if( $kept !== [] )
					$notice = [ 'code' => 'backups_restore_stale', 'params' => [ \Nino\Backup::nameList( $kept ), $snapshot ] ];
				elseif( $removed === 1 )
					$notice = [ 'code' => 'backups_restore_removed_one', 'params' => [ '1', $snapshot ] ];
				elseif( $removed > 1 )
					$notice = [ 'code' => 'backups_restore_removed', 'params' => [ (string) $removed, $snapshot ] ];
				elseif( $unfit !== [] )
					$notice = [ 'code' => 'backups_unfit', 'params' => [ $unfitNames ] ];
				elseif( $switched !== [] )
					$notice = [ 'code' => 'backups_restore_switched', 'params' => [ \Nino\Backup::nameList( $switched ) ] ];
			}

			if( $notice !== null ) {

				if( $removed > 0 )
					$notice['removed'] = $removed;

				if( $kept !== [] )
					$notice['kept'] = \Nino\Backup::nameList( $kept );

				if( $unfit !== [] )
					$notice['unfit'] = $unfitNames;

				if( $switched !== [] )
					$notice['switched'] = \Nino\Backup::nameList( $switched );

				if( $removed > 0 || $kept !== [] )
					$notice['snapshot'] = $snapshot;
			}

			// extractTo()/copyDir() write straight to disk, bypassing Filesystem's own
			// cache tracking entirely - drop it so any getFileContent() call
			// later in this same request (or a request landing in the same
			// wall-clock second - see AppData::writeContentData()'s docblock
			// for why that specifically matters) re-reads the restored files
			// instead of whatever was cached from before the restore. What
			// is made of the text files for the request - the fills of a
			// language and the list of the languages that have a file - goes
			// with it: a write through Filesystem drops those, and this one
			// is none
			unset( $appData['./nino/filesystem/cache'], $appData['./nino/html/filecache'], $appData['./nino/locales/text'] );

			// Silenced for the reason given at \Nino\Filesystem::putFileContent(): opcache.restrict_api makes this call warn (opcache_reset() as well)
			if( function_exists( 'opcache_reset' ) === true )
				@opcache_reset();

			// Partly done: the answer says so, and which archive of the list holds the state before - no path. What the restore did not do or did
			// to a file that is in use is in fields of the answer of their own, whichever code the answer has, and the sentence of each code says
			// only what happened with it. The sentence of the answer carries one word or number for each of its places, which is what the
			// recovery page takes of an answer (see Nino.pageText.failure()): the first key, the numbers of files. Of what happened together, the
			// worst is the code, and a copy that fell short is the worst: that restore stopped halfway and ends where it is, whatever else it
			// says. Then a file that was written while it was in use, a callback and files that are left as they are, a callback, files that
			// are left as they are. The log has a line for every one of them, and each name in it as the line of the error log holds a name (see
			// _logged(), as at the two lines of the files that are in use above): refusal() and staged() take a name with a line
			// break or a mark of direction in it, and such a name as it lies breaks the line of the error log or turns what follows it round
			foreach( $cut as $name )
				trigger_error( 'Restore: the copy of '. self::_logged( $name ). ' is not whole: a file could not be written, the disk may be full', E_USER_WARNING );

			foreach( $held as $name )
				trigger_error( 'Restore: '. self::_logged( $name ). ' was being written by another request for as long as the restore waits, and is as it was', E_USER_WARNING );

			foreach( $took as $name )
				trigger_error( 'Restore: '. self::_logged( $name ). ' was taken out of the staging by a callback that then failed, and was not put back', E_USER_WARNING );

			$fields = array_filter( [ 'features' => $thrown, 'files' => array_merge( $heldHere, $inUse ), 'taken' => $took, 'written' => array_merge( $writtenHere, $written ), 'cut' => $cut, 'waiting' => $held ] );

			// How many names 'cut' would hold had the restore not cut it short itself: a key of its own beside the fields, which fail() reads and no answer or log line carries
			if( $cutAll > count( $cut ) )
				$fields['cutTotal'] = $cutAll;

			if( $unfinished === true )
				return [ 500, 'the restore is done in part: a file could not be written, the disk may be full', 'backups_restore_partial', [ $snapshot ], $fields ];

			if( $held !== [] )
				return [ 500, 'the restore is done in part: files that another request was writing were left as they are', 'backups_restore_waiting', [ count( $held ), $snapshot ], $fields ];

			if( $writtenHere !== [] )
				return [ 500, 'the restore is done in part: files that this request held open were written and may be damaged', 'backups_restore_heldwritten', [ count( $writtenHere ), $snapshot ], $fields ];

			if( $written !== [] )
				return [ 500, 'the restore is done in part: files that were in use were written and may be damaged', 'backups_restore_written', [ count( $written ), $snapshot ], $fields ];

			if( $heldHere !== [] )
				return [ 500, 'the restore is done in part: files that this request holds open were left as they are', 'backups_restore_heldleft', [ count( $heldHere ), $snapshot ], $fields ];

			if( $thrown !== [] && $inUse !== [] )
				return [ 500, 'the restore is done in part: a feature could not restore its data and files that are in use were left as they are', 'backups_restore_both', [ $thrown[0], count( $inUse ), $snapshot ], $fields ];

			if( $thrown !== [] )
				return [ 500, 'the restore is done in part: a feature could not restore its data', 'backups_restore_callback', [ $thrown[0], $snapshot ], $fields ];

			if( $inUse !== [] )
				return [ 500, 'the restore is done in part: files that are in use were left as they are', 'backups_restore_inuse', [ count( $inUse ), $snapshot ], $fields ];

			return true;
		}

		/**
		 *	Whether a restore that did not succeed went through all the same: the files of the archive are put back, and what is left out is named in
		 *	the answer. Such a restore ends as one that succeeded does - the session of the account that ran it, the notices - and a restore that
		 *	stopped halfway (backups_restore_partial) does not
		 *
		 *	@param		true|array	$result				What restore() answered
		 *
		 *	@return 	bool
		 */
		public static function wentThrough( true|array $result ): bool {
			return $result !== true && in_array( $result[2] ?? '', [ 'backups_restore_callback', 'backups_restore_waiting', 'backups_restore_inuse', 'backups_restore_both', 'backups_restore_written', 'backups_restore_heldleft', 'backups_restore_heldwritten' ], true ) === true;
		}

		/**
		 *	Put the files of one directory of the archive back, each beside the file it replaces and renamed over it (see _beside()). A file that a writer reads,
		 *	changes and writes back (see \Nino\Backup::lockPath()) is put back under the lock its writers take: the lock is taken here where the restore does not
		 *	hold it - one of the files beyond what it holds locks for (see \Nino\Backup::locksHeld()), or a lock that a callback let go of - with the whole time
		 *	\Nino\Backup::$lockWait of its own, and is let go as the file is in place, with what was put back compared to the archive's file, size and hash, while
		 *	it is held. A writer that waited for the lock reads the file as it is put back and writes on top of it. A file whose lock another request held that
		 *	long is not put back, whatever lies there: it is as it was, and is named apart from the files that could not be written. A file that is a directory
		 *	where it goes, or a disk that is full, leaves that file as it was, and the others are put back all the same. The assets, the pictures and the fonts have
		 *	no lock and wait for none
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$source				A directory of the staging, eg. '/tmp/x.staging/text'
		 *	@param		string		$target				Where its files go
		 *	@param		string		$entry				Its name in the archive, eg. 'text'
		 *	@param		array 		$inPlace			The names in the archive of the files that are put back in place and not here
		 *
		 *	@return 	array										[ the names of the files that could not be written, the names of the files whose lock was not had ]
		 */
		private static function _putBack( array &$appData, string $source, string $target, string $entry, array $inPlace ): array {

			$lost		= [];
			$waiting	= [];

			foreach( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $source, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::LEAVES_ONLY ) as $file ) {

				$relative = str_replace( DIRECTORY_SEPARATOR, '/', substr( $file->getPathname(), strlen( $source ) + 1 ) );
				$name 		= $entry. '/'. $relative;

				if( in_array( $name, $inPlace, true ) === true )
					continue;

				$there	= $target. '/'. $relative;
				$lock		= \Nino\Backup::lockPath( $name );

				// A file that open_basedir shuts out, or whose folder it shuts out - a link out of the project - is not put back, and its lock is not asked for: the lock of a file below
				// templates/ or data/ lies beside it, and taking it there is a warning that ends the request halfway through the restore. Measured with a folder of
				// templates turned into such a link after the backup, with more files than the locks a process holds at once
				if( \Nino\Backup::refused( dirname( $there ) ) === true || \Nino\Backup::refused( $there ) === true ) {
					$lost[] = $name;
					continue;
				}

				// A file is never put back without the lock that is its writers': where it is not had it stays as it is
				if( $lock !== null && \Nino\Backup::lockFiles( $appData, [ $lock ] ) !== true ) {
					$waiting[] = $name;
					continue;
				}

				try {
					$done = ( is_dir( dirname( $there ) ) === true || @mkdir( dirname( $there ), 0755, true ) === true || is_dir( dirname( $there ) ) === true )
						&& self::_beside( $file->getPathname(), $there ) === true
						&& self::_whole( $file->getPathname(), $there, true ) === true;
				}
				finally {

					// The lock of the features is one for all the files of the blocks: it is let go with the others at the end
					if( $lock !== null && $lock !== \Nino\Features::LOCK_PATH )
						\Nino\Filesystem::unlockFile( $appData, $lock );
				}

				if( $done === false )
					$lost[] = $name;
			}

			return [ $lost, $waiting ];
		}

		/**
		 *	Take away what a restore that php ended left beside the files it puts back: <file>.<12 hex digits>.tmp, the name of the copy that _beside() makes,
		 *	where <file> is a file of this archive that is put back beside the file and renamed over it - at any depth, not in a hidden folder, not through a
		 *	link. Nothing else goes: not a file a person or a feature named like that, not the copy of a writer of the kernel that is at work, and none that is
		 *	not a minute older than the restore began. Under the lock of the restore, so that no restore of the same project is writing such a file
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$staging			Absolute path of the directory the archive was unpacked into
		 *	@param		int				$began				The time the restore began (unix)
		 *
		 *	@return 	void
		 */
		private static function _sweepBeside( array &$appData, string $staging, int $began ): void {

			$staging = rtrim( $staging, DIRECTORY_SEPARATOR );

			$walk = static function( string $dir, string $relative ) use ( &$walk, $began, $staging ): void {

				foreach( @scandir( $dir ) ?: [] as $object ) {

					if( $object[0] === '.' )
						continue;

					$path = $dir. '/'. $object;

					if( \Nino\Backup::linked( $path ) === true )
						continue;

					if( is_dir( $path ) === true ) {
						$walk( $path, $relative. '/'. $object );
						continue;
					}

					if( preg_match( '/^(.+)\.[0-9a-f]{12}\.tmp$/D', $object, $found ) !== 1 || (int) @filemtime( $path ) >= $began - 60 )
						continue;

					$name = substr( $relative. '/'. $found[1], 1 );

					if( \Nino\Backup::renamed( $name ) === true && is_file( $staging. '/'. $name ) === true )
						@unlink( $path );
				}
			};

			foreach( glob( $staging. '/*' ) ?: [] as $entry )
				if( is_dir( $entry ) === true )
					$walk( \Nino\Backup::target( $appData, basename( $entry ) ), '/'. basename( $entry ) );

			// config.php is written beside itself, in its own directory
			if( is_file( $staging. '/config.php' ) === true )
				foreach( glob( \Nino\Filesystem::getConfigPath( $appData ). '/config.php.*.tmp' ) ?: [] as $leftover )
					if( preg_match( '/\.[0-9a-f]{12}\.tmp$/D', $leftover ) === 1 && (int) @filemtime( $leftover ) < $began - 60 )
						@unlink( $leftover );
		}

		/**
		 *	Replace a file by a copy of another that is made beside it and renamed over it, so that a reader sees the file as it was or as it is and nothing
		 *	between, and a file that cannot be written is left as it was. The copy is made by the system, in no more memory than a buffer, whatever the size
		 *	of the file. The mode of the file that is replaced is kept; the compiled copy of a php file goes
		 *
		 *	@param		string		$from					The staged file
		 *	@param		string		$to						The file it replaces, or where it goes
		 *
		 *	@return 	bool											Whether it is in place
		 */
		private static function _beside( string $from, string $to ): bool {

			$temp = $to. '.'. bin2hex( random_bytes( 6 ) ). '.tmp';

			if( @copy( $from, $temp ) === false ) {
				@unlink( $temp );
				return false;
			}

			$mode = @fileperms( $to );

			if( $mode !== false )
				@chmod( $temp, $mode & 0777 );

			if( @rename( $temp, $to ) === false ) {
				@unlink( $temp );
				return false;
			}

			// Silenced for the reason given at \Nino\Filesystem::putFileContent(): opcache.restrict_api makes this call warn
			if( function_exists( 'opcache_invalidate' ) === true )
				@opcache_invalidate( $to, true );

			return true;
		}

		/**
		 *	Whether what was copied is what there was to copy: every file of the source is at the target and is not shorter than it. A copy answers
		 *	true only where it wrote every byte, so a file that is cut is shorter than its source; one that is longer was written to by another process
		 *	after the copy - a database that is in use grows, and the restore of it is not done in part for that
		 *
		 *	A file that was put back under the lock of its writers (see _putBack()) is no database that grows: $exact asks for the size of the source and for
		 *	its hash, the bytes of the archive and nothing else
		 *
		 *	@param		string		$source				A staged file or directory
		 *	@param		string		$target				Where it was copied to
		 *	@param		bool			$exact				Whether a file must be what the source is, byte for byte
		 *
		 *	@return 	bool
		 */
		private static function _whole( string $source, string $target, bool $exact = false ): bool {

			clearstatcache();

			if( is_file( $source ) === true ) {

				if( is_file( $target ) === false )
					return false;

				if( $exact === false )
					return filesize( $target ) >= filesize( $source );

				$hash = @hash_file( 'sha256', $source );

				return filesize( $target ) === filesize( $source ) && $hash !== false && @hash_file( 'sha256', $target ) === $hash;
			}

			foreach( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $source, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::LEAVES_ONLY ) as $file ) {

				$there = $target. substr( $file->getPathname(), strlen( $source ) );

				if( is_file( $there ) === false || filesize( $there ) < $file->getSize() )
					return false;
			}

			return true;
		}

		/**
		 *	Archive the *current* on-disk state before overwriting it, same
		 *	tar+gzip+encrypt shape as \Nino\Modules\Backups::_create() (duplicated, not
		 *	called into - see this class' own docblock; the file manifest
		 *	and the note of the state it comes from are shared via
		 *	\Nino\Backup::manifest() and ::stamp(), which carry no such
		 *	coupling), so it holds what an archive holds: the templates and the
		 *	assets with the rest, and the stamp. Named distinctly from a dated
		 *	backup so it's never mistaken for one and never collides with/gets
		 *	pruned by Backup's own retention sweep
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$dir					Absolute path to the backup directory
		 *	@param		string		$key					Raw (not base64) 32-byte AES key
		 *	@param		string		$name					The id of the snapshot, 'pre-restore-Y-m-d-His', taken before the locks of the writers (see \Nino\Modules\Backups::freeId())
		 *	@param		string		&$hook				(reference) The key of the feature that was asked for a copy of its data last, '' once none is being asked (see \Nino\Backup::stage())
		 *	@param		array 		&$short				(reference) Set where the copies the features handed over left the disk without the room for the packing: [ megabytes needed, megabytes free ]
		 *	@param		array 		&$raw					(reference) The keys of the features whose files the snapshot holds as they lie, because their hook could not hand over a copy
		 *	@param		array 		&$held				(reference) The archive names of the files the snapshot lacks because this request holds a lock on them (see \Nino\Backup::pack())
		 *	@param		array 		&$snap				(reference) Set: archive name -> [ absolute path, size, mtime, inode, ctime, the second the list was made in ] of the files of the project the snapshot holds, as they were when its manifest was made - the files a restore may remove (see \Nino\Backup::stale())
		 *	@param		array 		&$unfit				(reference) Set: the archive names of the files the snapshot lacks because the archive cannot carry their names (see \Nino\Backup::pack())
		 *
		 *	@return 	string									The id of the snapshot, as the list names it
		 */
		private static function _safetySnapshot( array &$appData, string $dir, string $key, string $name, string &$hook = '', array &$short = [], array &$raw = [], array &$held = [], array &$snap = [], array &$unfit = [] ): string {

			/*	The shape Backups::_create() has, which this had drifted from:
				the file tempnam() makes was never removed - one per restore,
				for the life of the server - and a file the manifest names but
				that cannot be read was false into addFromString(), a TypeError
				out of the panel with the temp files left behind. Everything
				this makes is removed on every way out, and what cannot be read
				or written throws, which restore() answers as a refusal before
				it touches anything	*/
			$temp = \Nino\Backup::tempFile( $appData, 'snapshot' );
			if( $temp === false )
				throw new \RuntimeException( 'the temporary snapshot file could not be created', \Nino\Backup::WRITE_FAILED );

			[ $tmpBase, $lease ] = $temp;

			$tmpTar = $tmpBase. '.tar';

			// What a request that php ends takes with it: the plain tar of the project is no file to leave in the temporary directory
			[ $guardFiles, $guardDirs ] = self::_guard();
			$guardFiles->exchangeArray( [ $tmpTar, $tmpTar. '.gz', $tmpBase ] );
			$guardDirs->exchangeArray( [ $tmpBase. '.staging' ] );

			try {
				// The features that keep a database hand over a copy of it that is whole, as they do for a backup, and what is packed is that copy;
				// the disk is asked again with what they wrote
				// A net under the state as it IS: a hook that fails is no reason to keep a restore from happening, which is what a database that
				// is broken needs. That feature's files are packed as they lie, with what an open database keeps beside them, and the stamp says so
				$notes		= [];
				$listed		= \Nino\Backup::second();
				$whole		= \Nino\Backup::manifest( $appData );

				// What the snapshot holds of the project, as it lies: a file that is made after this is no file of the snapshot, and a restore leaves it where it is
				foreach( $whole as $absolute => $archived ) {

					$stat = @lstat( $absolute );

					if( $stat !== false && ( $stat['mode'] & 0170000 ) === 0100000 )
						$snap[$archived] = [ $absolute, $stat['size'], $stat['mtime'], $stat['ino'], $stat['ctime'], $listed ];
				}

				$manifest = \Nino\Backup::stage( $appData, $whole, $tmpBase. '.staging', static function( string $feature ) use ( &$hook ): void {
					$hook = $feature;
				}, true, $notes );

				$bytes = 0;

				foreach( array_keys( $manifest ) as $absolute )
					$bytes += (int) @filesize( $absolute );

				$room = \Nino\Backup::spaceShort( $appData, $bytes, count( $manifest ), $dir );

				// The copies filled the disk: the files as they lie are what there is room for, or there is none
				if( $room !== null && $notes['copies'] !== [] ) {

					\Nino\Filesystem::removeDir( $tmpBase. '.staging' );

					$notes['raw']		= array_fill_keys( $notes['asked'], 'the disk had no room for the copies' );
					$notes['copies']	= [];
					$notes['links']		= [];
					$notes['companions'] = [];
					$manifest 				= \Nino\Backup::raw( $appData, $whole, $notes['asked'], $notes['links'], $notes['companions'] );
					$bytes 						= 0;

					foreach( array_keys( $manifest ) as $absolute )
						$bytes += (int) @filesize( $absolute );

					$room = \Nino\Backup::spaceShort( $appData, $bytes, count( $manifest ), $dir );
				}

				if( $room !== null ) {
					$short = $room;
					throw new \RuntimeException( 'the disk has no room', \Nino\Backup::DISK_SHORT );
				}

				// One pass over the files, as a backup is made (see \Nino\Backup::pack())
				$raw = array_map( 'strval', array_keys( (array) ( $notes['raw'] ?? [] ) ) );

				// The notices of the packing are raised once the snapshot is published (see \Nino\Modules\Backups::_create())
				$packed = [];
				$told = [];

				\Nino\Backup::hold( static function() use ( &$appData, $manifest, $tmpTar, $notes, &$held, &$packed, &$unfit ): void {
					\Nino\Backup::pack( $appData, $manifest, $tmpTar, $notes, $held, $packed, $unfit );
				}, $told );

				// What this request holds a lock on is not in the snapshot, and so is no file to give back, nor is a name the tar does not carry as it is
				$snap = array_intersect_key( array_diff_key( $snap, array_flip( $held ) ), array_flip( $packed ) );

				$snapshot	= $dir. '/'. $name. '.php';

				// Sealed in chunks as it is written, and put into place like a backup
				// itself, which never replaces an archive of the name: a snapshot the list
				// offers is a whole one or none
				\Nino\Modules\Backups::publish( $snapshot, \Nino\Backup\Seal::pieces( $tmpTar. '.gz', $key ) );

				\Nino\Backup::tell( $told );
			}
			finally {
				@unlink( $tmpTar );
				@unlink( $tmpTar. '.gz' );
				@unlink( $tmpBase );
				\Nino\Filesystem::removeDir( $tmpBase. '.staging' );
				fclose( $lease );
				$guardFiles->exchangeArray( [] );
				$guardDirs->exchangeArray( [] );
			}

			self::_pruneSnapshots( $appData, $dir );

			return basename( $snapshot, '.php' );
		}

		/**
		 *	Keep the newest SNAPSHOT_KEEP safety snapshots and drop the rest.
		 *
		 *	Backups::_prune() deliberately walks past these - they are not
		 *	dated backups and must not be swept up with them - which left
		 *	every restore a project ever did as a full encrypted copy on disk,
		 *	for good. Their own bound rather than the daily retention in days:
		 *	what makes a snapshot worth keeping is that it is recent in
		 *	restores, not in days, and a project that restores twice a year
		 *	would lose its way back out after two weeks of nothing happening.
		 *
		 *	A snapshot whose restore removed files (see KEPT) is not counted among the newest: it is the only archive that holds those files, and the
		 *	next restores must not push it out. Of those the newest max( SNAPSHOT_KEEP, the number of daily archives that are kept ) stay, and the mark with each
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$dir					Absolute path to the backup directory
		 *
		 *	@return 	void
		 */
		private static function _pruneSnapshots( array &$appData, string $dir ): void {

			$all = glob( $dir. '/pre-restore-*.php' ) ?: [];

			// The name carries the timestamp, so sorting it sorts them by age
			rsort( $all );

			$marked		= array_values( array_filter( $all, static fn( string $file ): bool => is_file( substr( $file, 0, -4 ). self::KEPT ) === true ) );
			$plain		= array_values( array_diff( $all, $marked ) );
			$doomed		= array_merge( array_slice( $plain, self::SNAPSHOT_KEEP ), array_slice( $marked, max( self::SNAPSHOT_KEEP, \Nino\Modules\Backups::keptDaily( $appData ) ) ) );

			foreach( $doomed as $file ) {
				@unlink( $file );
				@unlink( substr( $file, 0, -4 ). self::KEPT );
			}
		}
	}
}
