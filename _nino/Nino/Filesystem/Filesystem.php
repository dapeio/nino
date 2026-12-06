<?php
declare(strict_types=1);
/**
 *	Nino								A compact filesystembased php framework
 *	Filesystem				Central file I/O with an in-request cache, locking, and automatic .php/.json (de)serialization
 *
 *	@package						Dape/Nino
 *	@author							David Perchermeier <mail@dape.io>
 *	@link								https://github.com/dapeio/nino
 */
namespace Nino {

	// Filesystem - central file I/O with an in-request cache, locking, and
	// automatic .php/.json (de)serialization
	class Filesystem {

		// How often lockFile() opens and locks a lock file that was replaced while it waited, before it gives the lock up
		private const int LOCK_ATTEMPTS = 50;


		// './nino/uid' is what \Nino\init() derives from where _nino/ sits,
		// the project root - this gives it the name the rest of this class
		// reads it by
		public static function init( array &$appData ): void {

			$appData['./nino/filesystem/path'] = $appData['./nino/uid'];
		}

		/**
		 *	The content of a file, by its virtual project path: a .php file is
		 *	included and answers what it returns, a .json file is decoded, any
		 *	other file is its text. A file is read anew only when its
		 *	modification time, change time, size or inode differs from the last
		 *	read of this request; php's stat() has whole seconds, so two
		 *	rewrites of the same length within one second by another process can
		 *	leave a reader with the older one (the inode of the first is
		 *	reused by the second). No lock is taken - a write replaces the file
		 *	whole (see putFileContent()), so a reader sees all of the old one or
		 *	all of the new one; a read that is followed by a write of the same
		 *	file belongs in mutate().
		 *
		 *	$default is what a file that is not there - also one that is removed
		 *	while it is read -, a path with '..' or a NUL byte in it, and a .json
		 *	that does not decode answer.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$filename			A virtual path, eg. '/data/hello.php', '/text/en_US.php', '/features/Hello/templates/hello.tpl' (see path())
		 *	@param		mixed		$default			Answered where there is no content to give
		 *
		 *	@return 	mixed							The content, or $default
		 */
		public static function getFileContent( array &$appData, string $filename, mixed $default = false ): mixed {

			// Every call site is expected to already validate $filename against
			// its own whitelist (element type/uri, locale, image slot, ...) -
			// this rejection is defense-in-depth only, so a call site that
			// forgets to validate its input can't turn into a path-traversal
			// read. See _unusablePath() for the two things it refuses
			if( self::_unusablePath( $filename ) === true )
				return $default;

			if( self::_prepareFileCache( $appData, $filename ) === false )
				return $default;

			$path = $appData['./nino/filesystem/cache'][$filename]['path'];

			// No flock() on the read side: a LOCK_SH here would first downgrade,
			// then drop, an exclusive lock a caller may already hold on this
			// same handle mid read-modify-write (Elements does exactly that
			// between lockFile() and putFileContent()). Writes are atomic (see
			// _writeFile()), so a reader always sees either the whole old file
			// or the whole new one and needs no lock of its own.
			clearstatcache( true, $path );
			$stat = @stat( $path );

			if( $stat === false )
				return $default;

			// mtime and ctime have 1-second resolution, so a rewrite of the same
			// length in the same second leaves both as they were. A write
			// replaces the file by renaming a new one over it (see _writeFile()),
			// and the new file has an inode of its own: the inode tells a single
			// such rewrite apart. Size and ctime stay for a file that is changed
			// in place. Two rewrites of the same length in one second by another
			// process are not seen: the file system hands the inode of the first
			// file to the second (measured on ext4), and the second looks like the
			// first as far as this fingerprint goes. A read-modify-write cannot
			// miss one: mutate() drops the fingerprint under its lock before it
			// reads.
			$fingerprint = self::_fingerprint( $stat );

			if( $appData['./nino/filesystem/cache'][$filename]['fstat'] !== $fingerprint ) {

				// The fingerprint is stored only once the include has returned: a
				// file that is broken after an earlier read throws on this read,
				// and with the new fingerprint already in the slot the next read
				// of the request found it equal and answered the old content as
				// if nothing had happened. Kept back, every read of the broken
				// file meets the same throw, and the repaired file is read anew.
				// Measured with a probe: good file, then a parse error, then two
				// more reads of the same request.
				//
				// A file that is removed between the stat() above and the read
				// below answers $default, as one that was not there at all: the
				// include of a missing file raises a warning, and a warning php
				// raised itself ends the request (\Nino\Runtime::handleError()).
				// Measured with a second process that removed and linked three
				// files in a loop and a reader under that handler: the include
				// ended the reader, and a text file was answered as '' - a
				// content - where only a .json fell back to $default. Only the
				// warning of the open of a file that is gone is taken (see
				// _swallowGone()); every other error, one of the included file's
				// own code and the open of a file that is there but cannot be
				// opened among them, goes to the handler of the request. The
				// slot is left as it is for a file that is gone
				$gone = false;

				if( substr( $filename, -4 ) === '.php' ) {

					// This request read the file before and the fingerprint says it is another file. OPcache goes by
					// mtime alone: a file written by a writer that did not tell it, with the mtime of the file before,
					// is answered from the compiled copy of that one. Measured with opcache.enable_cli: a file renamed
					// over with the same length and the same mtime was included as it had been. Not for the first read
					// of a request, which would compile every file on every request
					if( $appData['./nino/filesystem/cache'][$filename]['fstat'] !== [] && function_exists( 'opcache_invalidate' ) === true )
						@opcache_invalidate( $path, true );

					self::_swallowGone( $path, $gone );

					try {
						$read = include $path;
					}
					finally {
						restore_error_handler();
					}
				}
				else {

					self::_swallowGone( $path, $gone );

					try {
						$read = (string) @file_get_contents( $path );
					}
					finally {
						restore_error_handler();
					}
				}

				if( $gone === true )
					return $default;

				if( substr( $filename, -5 ) === '.json' )
					$read = json_decode( $read, true );

				$appData['./nino/filesystem/cache'][$filename]['content']	= $read;
				$appData['./nino/filesystem/cache'][$filename]['fstat'] 	= $fingerprint;
			}

			$content = $appData['./nino/filesystem/cache'][$filename]['content'];

			/*	A .json that did not decode is not content. json_decode() answers
				null for an empty file, a truncated one and one holding anything
				but json, and that null went out as the file's content - where
				$default is what a file that cannot be read answers three times
				above, and what mutate() promises its callback: one typed for
				the array it had been given as the default met a TypeError
				instead. Kept in the slot as it is, so the fingerprint above
				still spares the re-read, and answered here as what it means.	*/
			if( $content === null && substr( $filename, -5 ) === '.json' )
				return $default;

			return $content;
		}

		/**
		 *	Write a file by its virtual project path: the whole file, atomically
		 *	(a temporary file next to it is renamed over it, so a reader never
		 *	sees half of one). A .php file is written as <?php return ...; from
		 *	the value, a .json file as json, any other as the string; the
		 *	directory is made where it is missing, and the file keeps its mode - or
		 *	has the one the caller names in $mode, which a file that is there with
		 *	another mode gets with this write.
		 *	The file is locked while it is written, unless the caller holds the
		 *	lock already ($nolock - lockFile() and mutate() do), and the lock is
		 *	released when this returns.
		 *
		 *	It writes what it is given over whatever the file holds now. A change
		 *	that depends on what is in the file is a read-modify-write and belongs
		 *	in mutate().
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$filename			A virtual path, see getFileContent()
		 *	@param		mixed		$content			The value to write
		 *	@param		bool		$nolock				The caller holds the lock of this file already
		 *	@param		int|null	$mode				The mode of the file, null to keep the one it has (a new file has the one the umask gives it); a system without modes takes it as no error
		 *
		 *	@return 	bool							Whether it was written; false for an unusable path, a lock that could not be taken, a value json cannot encode and a failed write - the file is then as it was
		 */
		public static function putFileContent( array &$appData, string $filename, mixed $content, bool $nolock = false, ?int $mode = null ): bool {

			// See getFileContent() - same defense-in-depth rejection, on the
			// write side, where a nul byte is the half that is not theoretical:
			// @fopen() throws a ValueError for one rather than answering false
			if( self::_unusablePath( $filename ) === true )
				return false;

			self::_prepareFileCache( $appData, $filename );

			self::forceDir( $appData, dirname( ltrim( $filename, '/' ) ) );

			$path = $appData['./nino/filesystem/cache'][$filename]['path'];

			// Take the lock unless the caller already holds it via lockFile()
			if( $nolock === false && self::lockFile( $appData, $filename ) === false )
				return false;

			// Preserve the caller-facing value for the cache. Serialization and
			// disk I/O must succeed before it becomes observable in this request.
			$cacheContent = $content;

			// Prepare content
			if( substr( $filename, -5 ) === '.json' ) {
				$content = json_encode( $content, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
				if( $content === false ) {
					self::unlockFile( $appData, $filename );
					return false;
				}
			}
			if( substr( $filename, -4 ) === '.php' )
				$content = '<?php return '. var_export( $content, true ). ';';

			$success = self::_writeFile( $path, (string) $content, $mode );

			/*	The compiled copy of a .php file goes while the lock is still held. A reader takes the lock, includes the
				file and writes what it read back with its own change: released first, the lock let the next one in
				while OPcache still answered the include with the list as it was before this write - a file older than
				opcache.file_update_protection is kept there - and that writer put the old list back with its entry
				added, so the entry written here was gone, both calls answering true. Measured without the kernel, 20
				writers at once on a file ten seconds old, 25 rounds: one entry lost in every round in the other order,
				none in this one	*/
			// Silenced: a host that sets opcache.restrict_api answers with a warning, and the handler of the kernel ends the request on a warning
			// PHP raised itself - the file is written by then, and a request that saved would end without saying so. Measured with
			// -d opcache.enable_cli=1 -d opcache.restrict_api=/nowhere
			if( $success === true && function_exists( 'opcache_invalidate' ) === true && is_file( $path ) === true )
				@opcache_invalidate( $path, true );

			// Released either way, including for $nolock === true: the write is
			// the end of the caller's read-modify-write sequence (lockFile() ->
			// read -> putFileContent()), which is exactly where the previous
			// implementation dropped its flock too. Holding on past it would
			// block the next sequence in the same process - two appData copies
			// in one request, or simply the next write of the same file.
			self::unlockFile( $appData, $filename );

			// A failed atomic replace leaves the old file in place, so discard
			// the slot: the next read must reflect disk rather than the value
			// this call attempted to write.
			if( $success === false ) {
				unset( $appData['./nino/filesystem/cache'][$filename] );
				return false;
			}

			// Update cache only after persistence
			$appData['./nino/filesystem/cache'][$filename]['content'] = $cacheContent;

			/*	What the text files feed is made once for a request and kept: the
				fills of a language with where each came from (\Nino\Html::getFills())
				and the list of the languages that have a file
				(\Nino\Locales::getTextLocales()). A write under /text/ makes both stale
				for the rest of the request, and a save of a text in a workbench
				request is seen by the next fill. mutate() ends in this method, so
				this is the one place.	*/
			if( str_starts_with( '/'. ltrim( $filename, '/' ), '/text/' ) === true )
				unset( $appData['./nino/html/filecache'], $appData['./nino/locales/text'] );

			// Refresh the fingerprint getFileContent() compares against, so the
			// write this call just made doesn't look like someone else's change
			clearstatcache( true, $path );
			$stat = @stat( $path );

			if( $stat !== false )
				$appData['./nino/filesystem/cache'][$filename]['fstat'] = self::_fingerprint( $stat );

			return true;
		}

		// Replace a file's content atomically: write a temp file next to it,
		// then rename() over the target. A plain ftruncate()+fwrite() leaves
		// the file empty for the duration of the write and, if the process
		// dies in between (php timeout, oom kill, deploy restart), leaves it
		// empty for good - for config.php that is every route, every module
		// binding and every password hash gone. rename() within the same
		// directory is atomic, so a concurrent reader sees either the whole
		// old file or the whole new one, never a half-written one.
		//
		// $mode, where the caller names one, is the mode of the file whatever it had before. Where it
		// shuts the group and the others out, the temp file is made in a folder of its own beside the
		// file, PRIVATE_TEMP, which has the mode 0700 and the owner of this process: nobody else can
		// open the file while it is made, and so none holds a handle to it when its mode is set - a
		// file made with the mode of the umask is open to whoever opens it before the chmod() and
		// reads what is written after it. The folder is made with mkdir(), which needs no umask; one
		// that is there is checked - no link, a directory, the owner and the mode - and is a failed
		// write where it is not what it should be. The temp file is made exclusively and gets the
		// mode before the first byte is written to it. The umask of the process is not touched: it is
		// the process's, and in a server that runs threads it is the threads' too
		private static function _writeFile( string $path, string $content, ?int $mode = null ): bool {

			$name		= basename( $path ). '.'. bin2hex( random_bytes( 6 ) ). '.tmp';
			$temp		= dirname( $path ). '/'. $name;

			if( $mode !== null && ( $mode & 0077 ) === 0 ) {

				$folder = dirname( $path ). '/'. self::PRIVATE_TEMP;

				if( self::_privateFolder( $folder ) === false )
					return false;

				$temp = $folder. '/'. $name;
			}

			// @ on every primary I/O call below, not just the cleanup ones -
			// a disk-full/quota/permission failure here otherwise raises a
			// plain E_WARNING, which Runtime::handleError() (deliberately)
			// still treats as fatal. Without @, that warning - not the
			// === false check three lines down - is what ends the request,
			// and every caller's carefully worded "could not be written"/
			// "could not be locked" message not currently reachable
			$handle	= @fopen( $temp, $mode === null ? 'wb' : 'xb' );

			if( $handle === false )
				return false;

			// A system that has no modes answers true to a chmod() that did nothing; one that has them and refuses is a failed write
			if( $mode !== null && @chmod( $temp, $mode & 0777 ) === false ) {
				fclose( $handle );
				@unlink( $temp );
				return false;
			}

			$written = @fwrite( $handle, $content );

			// fflush() before closing: a short write (full disk, quota) has to
			// fail here, while the temp file is still the only thing affected
			if( $written === false || $written !== strlen( $content ) || @fflush( $handle ) === false ) {
				fclose( $handle );
				@unlink( $temp );
				return false;
			}

			fclose( $handle );

			// Keep the existing file's mode - the temp file was created fresh
			// under the current umask, so without this a rewrite could quietly
			// widen (or narrow) permissions on eg. config.php
			$kept = $mode === null ? @fileperms( $path ) : false;
			if( $kept !== false )
				@chmod( $temp, $kept & 0777 );

			if( @rename( $temp, $path ) === false ) {
				@unlink( $temp );
				return false;
			}

			return true;
		}

		// The folder of the temp files of the writes that shut others out: made with 0700, or one that is there and is a directory
		// of this process's owner with the mode 0700 and no link. A system that has no owners or modes (no posix) is taken as it is
		private static function _privateFolder( string $folder ): bool {

			if( is_link( $folder ) === false && is_dir( $folder ) === false && @mkdir( $folder, 0700 ) === true && ( (int) @fileperms( $folder ) & 0777 ) !== 0700 )
				@chmod( $folder, 0700 );

			$stat = @lstat( $folder );

			if( $stat === false || ( $stat['mode'] & 0170000 ) !== 0040000 )
				return false;

			if( function_exists( 'posix_geteuid' ) === true && $stat['uid'] !== posix_geteuid() )
				return false;

			return PHP_OS_FAMILY === 'Windows' || ( $stat['mode'] & 0777 ) === 0700;
		}

		// Lock a file for a read-modify-write sequence. The lock lives on a
		// side-car file in /data/.locks rather than on the file itself: the
		// data file is replaced by rename() (see _writeFile()), and a lock
		// held on the replaced inode stops serializing anything the moment
		// that happens. The lock file is made where it is missing and is not
		// written to; one that was removed is made anew by the next lock, which
		// is why the handle is compared with the path below.
		// $wait false is for the caller that answers "busy" rather than queues:
		// it gets false at once while another holds the lock
		public static function lockFile( array &$appData, string $filename, bool $wait = true ): bool {

			// The lock's own file name is a sha1, so a traversal could not have
			// escaped through it - but a caller that may not read or write this
			// path may not hold a lock on it either, and mutate() reads the
			// answer as "may I proceed". The rule itself, not
			// _prepareFileCache()'s answer: that one says whether the file is
			// there, and a first write locks a file that is not there yet
			if( self::_unusablePath( $filename ) === true )
				return false;

			self::_prepareFileCache( $appData, $filename );

			// Not the caller's spelling - see _canonicalPath()
			$lockKey = self::_canonicalPath( $appData, $filename );

			// Already holding it (eg. lockFile() followed by a putFileContent()
			// that takes its own lock) - flock() is per handle, so re-locking
			// the same handle is a no-op rather than a deadlock, but there is
			// no point in opening a second one
			if( is_resource( $appData['./nino/filesystem/locks'][$lockKey] ?? null ) === true )
				return true;

			self::forceDir( $appData, '/data/.locks' );

			$lockPath	= self::path( $appData, '/data' ). '/.locks/'. sha1( $lockKey ). '.lock';

			// A lock holds only while the file at the path is the file that was locked. Whoever removes a lock file (Modules\Cache::_invalidate(),
			// a person, a restore) while one process holds the lock and another waits for it leaves the waiter with a lock on a file that is
			// not there any more, and a process that comes after the removal opens - makes - a new file and locks that: both are in at once.
			// So after every acquisition the handle (fstat) is compared with the path (stat) by device and inode, and a handle that is not the
			// file there is closed and the file at the path is opened and locked anew. Measured with three processes (one holds, one waits, the file is
			// removed, one comes) in 25 rounds: the waiter and the newcomer were in together in all 25 before this, in none after it.
			// The bound only keeps a path that is replaced over and over from keeping a request here for good; past it the lock is not had
			for( $attempt = 0; ; $attempt++ ) {

				if( $attempt === self::LOCK_ATTEMPTS )
					return false;

				// See _writeFile()'s @fopen() - same reasoning: without it, a permission/quota failure here 500s before "could not be locked
				// for writing" (mutate(), writeContentData(), Elements) ever gets a chance to run
				$handle = @fopen( $lockPath, 'c' );

				if( $handle === false )
					return false;

				if( flock( $handle, $wait === true ? LOCK_EX : LOCK_EX | LOCK_NB ) === false ) {
					fclose( $handle );
					return false;
				}

				// The stat cache of php holds the answer for a path it was asked about before: the path is asked about for the file that is there when it is asked
				clearstatcache( true, $lockPath );

				$held = fstat( $handle );
				$path = @stat( $lockPath );

				if( is_array( $held ) === true && is_array( $path ) === true && $held['ino'] === $path['ino'] && $held['dev'] === $path['dev'] )
					break;

				fclose( $handle );
			}

			// Deliberately NOT in the file's cache slot: putFileContent() drops
			// a slot when a write fails, _prepareFileCache() rebuilds one whole
			// when its path is not set up yet, and _admin drops the whole cache
			// array at once (the Backups restore) - any of which would take the
			// only reference to this resource with it, closing the handle and
			// releasing the lock while the caller still believes it holds one.
			// Locks live in their own map for that reason.
			$appData['./nino/filesystem/locks'][$lockKey] = $handle;

			// What this request read of the file before it had the lock may be older than the file: another writer had the lock
			// and changed it, and the fingerprint (mtime and ctime in seconds, size, inode) cannot tell a change that left the size and the second
			// as they were. The first read under the lock is a read of the disk, as mutate() makes it
			$appData['./nino/filesystem/cache'][$filename]['fstat'] = [];

			return true;
		}

		/**
		 *	Whether the lock file of a path can be opened at all - which is what
		 *	tells a lock that is taken (lockFile() answers false at once, $wait
		 *	false) from one that cannot be had: a directory of the locks that is
		 *	missing or not writable, a file of another owner, a directory in the
		 *	place of the file. Nothing is locked
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$filename			A virtual path, see lockFile()
		 *
		 *	@return 	bool
		 */
		public static function lockUsable( array &$appData, string $filename ): bool {

			if( self::_unusablePath( $filename ) === true )
				return false;

			self::forceDir( $appData, '/data/.locks' );

			$handle = @fopen( self::path( $appData, '/data' ). '/.locks/'. sha1( self::_canonicalPath( $appData, $filename ) ). '.lock', 'c' );

			if( $handle === false )
				return false;

			fclose( $handle );

			return true;
		}

		public static function unlockFile( array &$appData, string $filename ): bool {

			// The key lockFile() stored it under, not what this caller happened
			// to spell - see _canonicalPath()
			$lockKey	= self::_canonicalPath( $appData, $filename );
			$handle 	= $appData['./nino/filesystem/locks'][$lockKey] ?? null;

			if( is_resource( $handle ) === false )
				return false;

			flock( $handle, LOCK_UN );
			fclose( $handle );

			unset( $appData['./nino/filesystem/locks'][$lockKey] );

			return true;
		}

		/**
		 *	Whether this request holds the lock of a path: taken by lockFile() or by mutate() and not let go yet. The key is the
		 *	one lockFile() stored it under, so either spelling of a path asks for the same lock
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$filename			A virtual path, see lockFile()
		 *
		 *	@return 	bool
		 */
		public static function isLocked( array &$appData, string $filename ): bool {
			return is_resource( $appData['./nino/filesystem/locks'][ self::_canonicalPath( $appData, $filename ) ] ?? null );
		}

		/**
		 *	The name a path is locked under whatever spelling a caller reached it by - the key lockFile(), unlockFile() and
		 *	isLocked() use. A caller that has to put paths in an order, or to tell whether two are one file, compares these
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$filename			A virtual path, see lockFile()
		 *
		 *	@return 	string									Eg. '/text/de_DE.php'
		 */
		public static function lockKey( array &$appData, string $filename ): string {
			return self::_canonicalPath( $appData, $filename );
		}

		/**
		 *	Lock -> invalidate -> read -> write, in that order, around a
		 *	callback that computes the new state - the shape every
		 *	read-modify-write cycle on a file needs, written once. Reading
		 *	before locking leaves a window for exactly the concurrent write
		 *	the lock exists to exclude. $fn is fn(mixed $state, array
		 *	&$appData): mixed, returning either the new state to write or
		 *	null to abort - which still releases the lock, so a caller with
		 *	an early exit doesn't need its own unlockFile() call. A callback
		 *	that throws releases it too, and the throwable carries on.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$path				A virtual path, see getFileContent()
		 *	@param		callable	$fn					function( mixed $state, array &$appData ): mixed
		 *	@param		mixed		$default			The state of a file that is not there
		 *
		 *	@return 	bool							Whether the new state was written; false when the lock could not be taken, when the file is there and cannot be read (a .php one excepted), when $fn answered null (nothing is written) and when the write failed
		 */
		public static function mutate( array &$appData, string $path, callable $fn, mixed $default = [] ): bool {

			if( self::lockFile( $appData, $path ) === false )
				return false;

			$appData['./nino/filesystem/cache'][$path]['fstat'] = [];

			// A file that is there and cannot be read - one another user uploaded with a mode that shuts PHP out - answers $default or '' to
			// getFileContent(), the callback builds on that and the write renames its result over the file: what it held is gone. Nothing is
			// written then. A .php file is left to getFileContent(), which ends the request on the failed open. Measured as root with the
			// process turned into nobody, over a .json and a text file of mode 0600
			$real = $appData['./nino/filesystem/cache'][$path]['path'] ?? '';

			if( substr( $path, -4 ) !== '.php' && $real !== '' && is_file( $real ) === true && is_readable( $real ) === false ) {
				self::unlockFile( $appData, $path );
				return false;
			}

			// The lock has to come off however this leaves, not only on the two
			// ways out below. A callback that throws - a data file that is not
			// the array its signature asks for, a random_bytes() that ran out -
			// and an include of a .php file that no longer parses both walk out
			// of here past every unlockFile() there is, and the handle is held
			// deliberately outside the cache slot, so nothing else drops it
			// either: the file stays locked against every other process for the
			// rest of a request that has no reason left to hold it. Rethrown
			// unchanged - whether the failure is fatal is the caller's decision,
			// the lock is not
			try {
				$state 	= self::getFileContent( $appData, $path, $default );
				$new 		= $fn( $state, $appData );
			}
			catch( \Throwable $e ) {
				self::unlockFile( $appData, $path );
				throw $e;
			}

			if( $new === null ) {
				self::unlockFile( $appData, $path );
				return false;
			}

			return self::putFileContent( $appData, $path, $new, true );
		}

		/**
		 *	Whether a regular file is there, by its virtual project path. A
		 *	directory, a path that is not there and a path with '..' or a NUL byte
		 *	in it are not.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$filename			A virtual path, see getFileContent()
		 *
		 *	@return 	bool
		 */
		public static function fileExists( array &$appData, string $filename ): bool {

			// Force file array cache
			if( self::_prepareFileCache( $appData, $filename ) === false )
				return false;

			// Check file
			return is_file( $appData['./nino/filesystem/cache'][$filename]['path'] );
		}


		// The virtual path prefix everything under the private directory is
		// addressed by. Callers keep using '/private/...' whatever
		// NINO_PRIVATE_DIR points at, so a moved private directory changes
		// no call site - the same indirection '/config.php' already has
		public const string CONTENT_DIR = '/private';

		// The folder beside a file where the temporary file of a write is made when the mode of the file shuts others out (see
		// putFileContent()): its own mode is 0700, so that nobody else can open the file while it is made. A leading dot keeps it out of a backup
		public const string PRIVATE_TEMP = '.private-tmp';
		// Everything a project keeps that a webserver must never serve: its
		// configuration, the templates it renders, the text and elements it
		// renders them from, the data its visitors produce, and the stylesheet
		// and script sources the asset bundle is built out of. Addressed by
		// these virtual paths throughout, resolved against the private root -
		// see path(), and getPath()'s own docblock for the other half.
		//
		// /assets is here rather than opposite because nothing ever requests
		// one of those files: Modules\Assets reads them off disk, concatenates
		// them into /.cache/<bundle> and links only that. A source served
		// alongside its own bundle is the same css twice on one host, one copy
		// of it unversioned, and a preview of the project's private authoring
		// state on top - see url(), which no caller ever hands an /assets path.
		public const array PRIVATE_DIRS = [ '/config.php', '/templates', '/text', '/elements', '/data', '/assets' ];

		// The mirror of it: everything a browser loads directly - the pictures,
		// the webfonts a stylesheet points at, the favicon set, and the bundles
		// built out of the sources above. Kept together under the public root
		// so the project root is code and nothing else - the tool folders stay
		// put, since they serve their own js/css from where they are
		public const array PUBLIC_DIRS = [ '/images', '/favicon', '/fonts', '/.cache' ];

		// The installed features: resolved against \Nino\Features::dir(), which
		// is features/ below the project root or wherever NINO_FEATURES_DIR
		// points - never served, but read for a feature's own files
		public const string FEATURES_DIR = '/features';

		// Map a virtual, project-relative path onto its real location on
		// disk:
		//
		//	- config.php may live outside the webroot on its own (NINO_CONFIG_DIR)
		//	- everything under CONTENT_DIR is this project's own state and
		//	  moves with NINO_PRIVATE_DIR
		//	- everything under PRIVATE_DIRS resolves against the private root
		//	- everything else - /images, /fonts, the asset cache - is public
		//	  and stays where the webserver can reach it
		//
		private static function _resolvePath( array &$appData, string $filename ): string {

			$filename = '/'. ltrim( $filename, '/' );

			if( $filename === '/config.php' && ( $appData['./nino/filesystem/configpath'] ?? '' ) !== '' )
				return $appData['./nino/filesystem/configpath']. '/config.php';

			if(
				( $appData['./nino/filesystem/contentpath'] ?? '' ) !== ''
				&& ( $filename === self::CONTENT_DIR || str_starts_with( $filename, self::CONTENT_DIR. '/' ) === true )
			)
				return rtrim( $appData['./nino/filesystem/contentpath']. substr( $filename, strlen( self::CONTENT_DIR ) ), '/' );

			// The same root as the branch above, and deliberately the same key:
			// '/private/data/x' and '/data/x' are one file addressed two ways
			// (that is what CONTENT_DIR's indirection is for), so two keys were
			// two places for one answer to be given differently. Moving the
			// private root used to move the PRIVATE_DIRS and leave everything
			// addressed through the '/private' prefix behind
			if( self::_isIn( self::PRIVATE_DIRS, $filename ) === true && ( $appData['./nino/filesystem/contentpath'] ?? '' ) !== '' )
				return rtrim( $appData['./nino/filesystem/contentpath']. $filename, '/' );

			// The installed features, wherever NINO_FEATURES_DIR put them - so
			// a feature names its own files as '/features/<Name>/...', for an
			// asset it adds to a bundle, and they are found after a relocation
			if( $filename === self::FEATURES_DIR || str_starts_with( $filename, self::FEATURES_DIR. '/' ) === true )
				return rtrim( \Nino\Features::dir(). substr( $filename, strlen( self::FEATURES_DIR ) ), '/' );

			if( self::_isIn( self::PUBLIC_DIRS, $filename ) === true && ( $appData['./nino/filesystem/publicpath'] ?? '' ) !== '' )
				return rtrim( $appData['./nino/filesystem/publicpath']. $filename, '/' );

			return rtrim( $appData['./nino/filesystem/path']. $filename, '/' );
		}

		/**
		 *	The one name a file is locked under, whatever spelling a caller
		 *	reached it by. _resolvePath() answers one path for several virtual
		 *	ones on purpose - a missing or repeated separator is nothing, and
		 *	'/private/data/x.php' is the same file as '/data/x.php' (that is what
		 *	CONTENT_DIR's indirection is for, and the comment there says so). The
		 *	spelling used to reach the sidecar name unchanged, so two call sites
		 *	naming one file differently took two locks and serialized against
		 *	nothing at all.
		 *
		 *	Still a *virtual* path, deliberately rather than the resolved one: the
		 *	sidecar is sha1() of this, and Modules\Cache::_invalidate() rebuilds
		 *	that name from the virtual path it knows. Hashing the absolute answer
		 *	would rename every lock on disk and silently stop that cleanup. A path
		 *	that is already canonical - which is every one in the tree - hashes
		 *	exactly as it did before.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$filename			A virtual path, as a caller passes it
		 *
		 *	@return 	string									Eg. '/data/x.php'
		 */
		private static function _canonicalPath( array &$appData, string $filename ): string {

			$filename = (string) preg_replace( '#/+#', '/', '/'. $filename );

			if( str_starts_with( $filename, self::CONTENT_DIR. '/' ) === false )
				return $filename;

			$stripped = substr( $filename, strlen( self::CONTENT_DIR ) );

			// Asked of _resolvePath() rather than of PRIVATE_DIRS, so the two
			// spellings are only folded together where they really are one file.
			// '/private/config.php' is not '/config.php' wherever configpath
			// points somewhere else, and '/private/.auth/pw.php' has no
			// prefix-less spelling at all - '/.auth/pw.php' is under the project
			// root, a different file
			return ( self::_resolvePath( $appData, $stripped ) === self::_resolvePath( $appData, $filename ) )
				? $stripped
				: $filename;
		}

		// Whether a virtual path belongs to one of these directories - the
		// whole entry, never a prefix match on a partial segment: '/textures'
		// must not read as '/text', '/imagesets' not as '/images'
		private static function _isIn( array $dirs, string $filename ): bool {

			foreach( $dirs as $dir )
				if( $filename === $dir || str_starts_with( $filename, $dir. '/' ) === true )
					return true;

			return false;
		}

		/**
		 *	Resolve a virtual, project-relative path to the absolute one it
		 *	lives at - for the handful of callers that need a real path rather
		 *	than a getFileContent()/mutate() call, typically to glob() a
		 *	directory. Everything else should keep passing virtual paths and
		 *	let the filesystem functions resolve them
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$filename			Eg. '/elements', '/templates/page-home.tpl'
		 *
		 *	@return 	string									Absolute path, existing or not
		 */
		public static function path( array &$appData, string $filename ): string {

			// Same rejection as every reader and writer (see
			// _prepareFileCache()). A path nobody may read is a path nobody may
			// build either, and answering '' rather than a resolved traversal
			// is what makes a call site that forgot to validate fail visibly
			if( self::_unusablePath( $filename ) === true ) {
				trigger_error( 'Filesystem::path(): refusing an unusable path: \''. addcslashes( $filename, "\0" ). '\'', E_USER_WARNING );
				return '';
			}

			return self::_resolvePath( $appData, $filename );
		}

		/**
		 *	Make a directory by its virtual project path, with the directories
		 *	above it, where it is not there yet (mode 0755). Quiet about the rest:
		 *	a directory that exists is nothing to do, a path with '..' or a NUL
		 *	byte in it is a warning, and a directory that could not be made shows
		 *	at the write that needed it.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$dirpath			A virtual path, eg. '/data/hello'
		 *
		 *	@return 	void
		 */
		public static function forceDir( array &$appData, string $dirpath ): void {

			// See path()
			if( self::_unusablePath( $dirpath ) === true ) {
				trigger_error( 'Filesystem::forceDir(): refusing an unusable path: \''. addcslashes( $dirpath, "\0" ). '\'', E_USER_WARNING );
				return;
			}

			$dirpath = self::_resolvePath( $appData, $dirpath );

			// 0755, not 0777: with the umask cleared (not unusual on shared
			// hosting, and the default in some cli/cron contexts) 0777 really
			// does mean world-writable - for /images, /data and the asset cache,
			// ie. directories the webserver serves from
			//
			// @ on mkdir(), whose return value this never checked anyway
			// (best-effort - a real failure surfaces properly at the actual
			// file write that follows): without it, two concurrent requests
			// racing to create the same missing directory raise "File
			// exists" as a plain E_WARNING on whichever one loses the race,
			// which - unguarded - 500s a request that has nothing wrong
			// with it; the directory exists either way once either finishes
			if( is_dir( $dirpath ) === false )
				@mkdir( $dirpath, 0755, true );
		}

		// The project root containing the entry points, kernel and tool code.
		// Project-owned public and private files live in their own roots; use
		// path() instead of concatenating either kind onto this directory.
		public static function getPath( array &$appData ): string {

			return $appData['./nino/filesystem/path'];

		}

		/**
		 *	The project's *public content* root - images, fonts, the favicon
		 *	set and the generated bundles (see PUBLIC_DIRS). Inside the
		 *	webroot, one level down from it, so the project root keeps only
		 *	the code that runs the site
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	string							Absolute path
		 */
		public static function getPublicPath( array &$appData ): string {

			return $appData['./nino/filesystem/publicpath'];

		}

		/**
		 *	The url one virtual path is reached under - the mirror of path().
		 *	A public-content path (PUBLIC_DIRS) gets the public prefix, a tool
		 *	folder's own file gets the plain project dir: /_admin bundles its
		 *	login css into /_admin/.cache/, which is code shipped with the
		 *	tool, not this project's public content, and must keep resolving
		 *	next to the tool itself
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$filename			Eg. '/.cache/style.css', '/_admin/.cache/login.js'
		 *
		 *	@return 	string
		 */
		public static function url( array &$appData, string $filename ): string {

			// See path() - a url is built from the same virtual path, and a
			// traversal in one is a link out of the project's own tree
			if( self::_unusablePath( $filename ) === true ) {
				trigger_error( 'Filesystem::url(): refusing an unusable path: \''. addcslashes( $filename, "\0" ). '\'', E_USER_WARNING );
				return '';
			}

			$filename = '/'. ltrim( $filename, '/' );

			$prefix = self::_isIn( self::PUBLIC_DIRS, $filename ) === true
				? self::getPublicDir( $appData )
				: self::getDir( $appData );

			return rtrim( $prefix, '/' ). $filename;
		}

		/**
		 *	The url prefix those same files are reached under - getDir() plus
		 *	the public directory's own segment. Rendered as the
		 *	[[/nino/public]] fill, which is what every template, stylesheet
		 *	and admin preview builds an image or asset url from.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	string									Eg. '/public', '/subdir/public'
		 */
		public static function getPublicDir( array &$appData ): string {

			return rtrim( self::getDir( $appData ), '/' ). '/public';

		}

		// Return the path config.php actually lives under - normally the
		// same as getPath(), but distinct when NINO_CONFIG_DIR moves it
		// outside the webroot (see \Nino\init()). Callers that build a list
		// of on-disk files by hand (Backup, Restore) must resolve config.php
		// through this, not getPath(), or they miss/misplace it entirely
		// under a hardened, out-of-webroot setup.
		public static function getConfigPath( array &$appData ): string {

			return $appData['./nino/filesystem/configpath'];

		}

		// Return the path this project's own, non-code state lives under -
		// normally <project>/private, moved by NINO_PRIVATE_DIR (see
		// \Nino\init()). The generalisation of getConfigPath(): where that
		// one moves a single file, this moves everything that makes one
		// installation differ from another, so the tool folders stay pure
		// code an update may replace outright.
		//
		public static function getContentPath( array &$appData ): string {

			return $appData['./nino/filesystem/contentpath'];

		}

		/**
		 *	The directory the project is served from, as an address carries it: ''
		 *	at the domain root, '/shop' for a site at example.com/shop/. It is the
		 *	fill '/nino/dir', and the prefix of every address a page builds;
		 *	config.php names it, and where it does not the entry script's address
		 *	does (see deriveDir()).
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	string							Eg. '', '/shop'
		 */
		public static function getDir( array &$appData ): string {

			return $appData['/nino/dir'];

		}

		/**
		 *	The directory the project is served from, read off the entry
		 *	script: the part of its url that is not its path inside the
		 *	project. '/shop/_admin/index.php' for a file that is
		 *	'/_admin/index.php' under the project root is a site at '/shop';
		 *	'/index.php' for '/index.php' is one at the root. Nothing else can
		 *	know this before config.php exists - and the wizard that writes
		 *	config.php runs from a subdirectory too, posting to an endpoint
		 *	that has to carry it. \Nino\request() asks only when config.php
		 *	left '/nino/dir' empty, so a project behind a proxy that rewrites
		 *	its path keeps naming the directory itself.
		 *
		 *	'' where the pair does not describe a file under this project -
		 *	the cli, a server that composes no SCRIPT_NAME, a router script
		 *	outside the tree - which is what a root install answers too.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$server				The server array of this request ($_SERVER)
		 *
		 *	@return 	string									Eg. '', '/shop'
		 */
		public static function deriveDir( array &$appData, array $server ): string {

			$scriptName = (string) ( $server['SCRIPT_NAME'] ?? '' );
			$scriptFile = (string) ( $server['SCRIPT_FILENAME'] ?? '' );

			if( $scriptName === '' || $scriptFile === '' )
				return '';

			$script	= realpath( $scriptFile );
			$root		= realpath( self::getPath( $appData ) );

			if( $script === false || $root === false || str_starts_with( $script, $root. DIRECTORY_SEPARATOR ) === false )
				return '';

			// The script's path inside the project, in url form
			$inside = str_replace( DIRECTORY_SEPARATOR, '/', substr( $script, strlen( $root ) ) );

			if( $scriptName === $inside )
				return '';

			return str_ends_with( $scriptName, $inside ) === true
				? substr( $scriptName, 0, -strlen( $inside ) )
				: '';
		}

		public static function copyDir( string $source, string $dest ): bool {

			// @ throughout - see forceDir()'s identical reasoning: none of
			// these return values were ever checked (this is used for a
			// single request's own restore/backup copy, not concurrent
			// writers, but a permission/quota failure mid-copy is exactly
			// as real), and an unguarded warning here 500s a restore before
			// it can report anything more useful than that

			// 0755, see forceDir() - this one copies backup/restore trees, so a
			// world-writable mode here would land on the backup directory too
			if( ! file_exists( dirname( $dest ) ) )
				@mkdir( dirname( $dest ), 0755, true );

			if( is_file( $source ) )
				return @copy( $source, $dest );

			if( is_dir( $dest ) === false && @mkdir( $dest, 0755, true ) === false && is_dir( $dest ) === false )
				return false;

			$ok = true;
			foreach( @scandir( $source ) ?: [] as $object ) {

				if( $object === '.' || $object === '..' )
					continue;

				if( self::copyDir( $source. '/'. $object, $dest. '/'. $object ) === false )
					$ok = false;
			}

			return $ok;
		}


		/**
		 *	Delete a file, or a directory with everything in it - a pipe or a socket among it. Quiet about what
		 *	is not there. A link - to a file or to a directory, working or broken,
		 *	at any depth and as $target itself, with or without a slash or a dot at the
		 *	end of the path - is removed as the link it is, with
		 *	unlink(), and never entered, so that what it points at is not touched.
		 *	It takes an absolute path and checks nothing of what it deletes: the
		 *	caller has proven the path is its own (see \Nino\Features::remove()).
		 *
		 *	@param		string		$target				An absolute path
		 *
		 *	@return 	void
		 */
		public static function removeDir( string $target ): void {

			// A path that ends in a slash or in /. names what a link points at, not the link: is_link() resolves it. The slashes and the dots at the end
			// are taken off, so that the link is the link and the root is none to remove
			$target = (string) preg_replace( '#(?:/\.?)+$#', '', $target );

			if( $target === '' )
				return;

			// Before is_file() and is_dir(), which follow a link: a link to a
			// folder is dropped and never walked, a broken one is dropped as well
			if( is_link( $target ) ) {

				// A link to a folder is a folder to rmdir() on a system that has
				// no other way to drop it
				if( @unlink( $target ) === false )
					@rmdir( $target );

				return;
			}

			if( is_file( $target ) ) {
				@unlink( $target );
				return;
			}

			if( ! is_dir( $target ) ) {

				// A pipe or a socket is neither: it is an entry all the same, and a folder that holds one is not empty until it is gone
				if( @lstat( $target ) !== false )
					@unlink( $target );

				return;
			}

			// @ throughout: two concurrent cleanups (or a request racing this
			// same recursion) can both reach a since-removed entry - is_dir()
			// above and each unlink()/rmdir() below all have their own TOCTOU
			// gap, and scandir() on the way in warns just as unguarded on an
			// unreadable directory, taking the foreach below with it
			foreach( @scandir( $target ) ?: [] as $object ) {
				if( $object === '.' || $object === '..' )
					continue;

				self::removeDir( $target. '/'. $object );
			}

			@rmdir( $target );
		}

		/**
		 *	Write a file's content atomically: a temp file next to it, then
		 *	rename() over the target - so a concurrent reader sees either the
		 *	old file or the new one, never a half-written one.
		 *
		 *	A real path, not a virtual one, and no lock, no cache: for a file
		 *	that putFileContent() cannot express - a php *stub* under the
		 *	content directory, the recovery hash, the activity log's day files, a
		 *	sealed archive written in pieces. The caller holds the lock it needs.
		 *	It checks nothing about where the path lies: the caller has proven the
		 *	path is its own (see removeDir())
		 *
		 *	@param		string		$path
		 *	@param		string|iterable	$content		The bytes, or the pieces of them in order (see \Nino\Backup\Seal::pieces())
		 *
		 *	@return 	bool										False when the file could not be written, the target as it was and no temporary file left. A piece of an
		 *																			iterable that throws is no false: the exception reaches the caller, with the target as it was and no temporary file left
		 */
		public static function writeAtomic( string $path, string|iterable $content ): bool {

			// @ on every php call that touches the disk, as _writeFile() has it: a full disk, a quota or a permission failure makes php raise a
			// notice (fwrite(), fflush()) or a warning (fopen(), rename()) of its own, and Runtime::handleError() ends the request on either - with
			// the temporary file left behind, and the false this method answers unreachable
			$temp 	= $path. '.'. bin2hex( random_bytes( 6 ) ). '.tmp';
			$handle = @fopen( $temp, 'wb' );

			if( $handle === false )
				return false;

			$renamed = false;

			// Every way out after the temporary file was made removes it unless the rename took it: a piece that is made while it is written (an
			// archive sealed in chunks) can throw in the middle, and so can a stream when it is flushed or closed - the exception goes on to the
			// caller
			try {

				$written	= 0;
				$expected	= 0;

				foreach( is_string( $content ) === true ? [ $content ] : $content as $piece ) {
					$expected += strlen( $piece );
					$put = @fwrite( $handle, $piece );
					if( $put === false ) {
						$written = false;
						break;
					}
					$written += $put;
				}

				$flushed = @fflush( $handle );
				@fclose( $handle );

				// fwrite() reports a short write rather than failing, and without
				// the fflush() a rename() can win the race against the bytes ever
				// reaching disk - either way the result is a truncated file, and
				// for the recovery hash one that would lock the operator out
				if( $written === false || $written !== $expected || $flushed === false )
					return false;

				$mode = @fileperms( $path );
				if( $mode !== false )
					@chmod( $temp, $mode & 0777 );

				if( @rename( $temp, $path ) === false )
					return false;

				$renamed = true;
			}
			finally {

				// A handle that is still open: a piece threw before the file was closed
				if( is_resource( $handle ) === true ) {
					try {
						@fclose( $handle );
					}
					catch( \Throwable ) {
					}
				}

				if( $renamed === false )
					@unlink( $temp );
			}

			// The readers of these files take the bytes directly rather than
			// including them, so opcache never sits in that path - but the
			// file is still php a webserver may compile if it is requested,
			// and leaving a stale compiled copy of a credential file around is
			// not something to rely on being harmless
			// Silenced for the reason given at putFileContent(): opcache.restrict_api makes this call warn
			if( function_exists( 'opcache_invalidate' ) === true )
				@opcache_invalidate( $path, true );

			return true;
		}

		// The ".." rejection getFileContent()/putFileContent() have always made,
		// in the one place every reader, writer and locker passes through: it
		// is documented as a protective layer under the whole class (see
		// docs/development.md), and a layer that only two of its doors have is
		// not one. Every call site is still expected to validate its own input
		// against its own whitelist - this is what catches the one that forgot
		/**
		 *	A virtual path this class refuses to touch, whatever the caller
		 *	meant by it.
		 *
		 *	Two rules, in one place because they belong to every entry point
		 *	rather than to one of them - docs/development.md says as much, and
		 *	it used to be true of the readers and writers only.
		 *
		 *	'..' is the traversal guard: every call site is expected to
		 *	validate its own input, so this is defense-in-depth.
		 *
		 *	A nul byte is not defense in depth. Every i/o call in this class
		 *	carries an @ so that a failure comes back as false and the
		 *	caller's own "could not be written" message is reachable - but @
		 *	does not suppress an exception, and mkdir(), fopen(), rename() and
		 *	glob() all throw a ValueError for a path containing one. So a nul
		 *	where a '..' would have answered false was an uncaught ValueError,
		 *	ie. a 500, for any caller whose own allowlist let one through (a
		 *	pattern without the D modifier is enough).
		 *
		 *	@param		string		$filename			A virtual path, as a caller passes it
		 *
		 *	@return 	bool
		 */
		private static function _unusablePath( string $filename ): bool {

			return str_contains( $filename, '..' ) === true || str_contains( $filename, "\0" ) === true;
		}

		// Installs an error handler for one read of $path (the caller restores
		// it): the warnings of the open of a file that is gone are answered
		// here and set $gone, every other error is handed to the handler that
		// was there, or to php's own where there was none - whatever levels that
		// handler was registered for, which php does not tell. Only a warning
		// raised by the include or the file_get_contents() of this class for
		// exactly $path counts: the included file's own code may fail to open
		// a path that merely starts with it ('conf.php.local' beside 'conf.php').
		// "Gone" is a file
		// that is not there after the stat cache is dropped, or the open that
		// says so itself - the file can be back by the time it is asked
		private static function _swallowGone( string $path, bool &$gone ): void {

			$previous = null;
			$previous = set_error_handler( static function( int $no, string $message, string $file = '', int $line = 0 ) use ( &$previous, &$gone, $path ): bool {

				if( $no === E_WARNING && $file === __FILE__ && ( str_contains( $message, '('. $path. '): Failed to open stream' ) === true || str_contains( $message, "Failed opening '". $path. "'" ) === true ) ) {

					clearstatcache( true, $path );

					if( $gone === true || is_file( $path ) === false || str_contains( $message, 'No such file or directory' ) === true ) {
						$gone = true;
						return true;
					}
				}

				return $previous === null ? false : (bool) $previous( $no, $message, $file, $line );
			} );
		}

		// What getFileContent() compares to tell a file it has read from one that
		// was written since: where the file is, when it was changed and what
		// it was before (see the comment there)
		private static function _fingerprint( array $stat ): array {

			return [ 'mtime' => $stat['mtime'], 'ctime' => $stat['ctime'], 'size' => $stat['size'], 'ino' => $stat['ino'] ];
		}

		private static function _prepareFileCache( array &$appData, string $filename ): bool {

			if( self::_unusablePath( $filename ) === true )
				return false;

			// 'fstat' is the mtime/ctime/size/inode fingerprint getFileContent() decides
			// staleness by; lock handles deliberately live outside this slot,
			// see lockFile()
			// Keyed on 'path', not on the slot as a whole: a caller that
			// invalidated the fingerprint (['fstat'] = []) leaves a slot behind
			// that exists but isn't set up yet.
			// The cache key stays the virtual path callers pass in, while
			// 'path' is where it actually lives - see _resolvePath(), which is
			// what lets config.php and everything under /private sit outside
			// the project root without any call site knowing
			if( isset( $appData['./nino/filesystem/cache'][$filename]['path'] ) === false )
				$appData['./nino/filesystem/cache'][$filename] = [
					'path'				=> self::_resolvePath( $appData, $filename ),
					'content'			=> '',
					'fstat'				=> [],
				];

			return is_file( $appData['./nino/filesystem/cache'][$filename]['path'] );
		}

	}
}
