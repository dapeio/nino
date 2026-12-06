<?php
declare(strict_types=1);
/**
 *	Nino								A compact filesystembased php framework
 *	Journal			The writes of one step to several files, given back where a later one fails
 *
 *	@package						Dape/Nino
 *	@author							David Perchermeier <mail@dape.io>
 *	@link								https://github.com/dapeio/nino
 */
namespace Nino {

	/**
	 *	Journal - what a step that writes several .php files has to do to be all or nothing. The journal is a plain array that
	 *	the caller passes by reference: edit() and remove() write a file and note in it what undo() needs to give the file back,
	 *	and undo() gives back what the journal holds, the last write first. A journal is keyed by the canonical virtual path
	 *	(\Nino\Filesystem::lockKey()), whatever spelling the caller used.
	 *
	 *	A file is given back from its bytes where nobody wrote it since, and from the changes of this step alone where somebody
	 *	did: what the other writer put in stays, what it took out stays out. A file that cannot be given back - its lock cannot
	 *	be had, it does not parse, it holds no array or another kind of array than the step wrote, the write fails - is left as
	 *	the other writer left it and named in the answer of undo(). A kept path whose lock the request does not hold any more is given
	 *	back all the same: undo() takes the lock for it and lets it go with the entry, and never lets go one the request holds.
	 *
	 *	Two ways to write a file:
	 *	- keep false: Filesystem::mutate() takes the lock of the file or reuses the one the request holds, and the write lets
	 *		it go. A step that writes one file after the other, each under its own lock, is this
	 *	- keep true: the caller holds the lock of the file (edit() ends the request where it does not) and keeps it through
	 *		the write and through undo(). A step that has to decide on what several files hold, and write them before anybody
	 *		else can, takes the locks of all of them with lock(), reads with read(), decides, writes with edit( keep: true ),
	 *		gives back with undo() where a write fails and lets the locks go with unlock()
	 *
	 *	Every holder of more than one lock takes them in the order of order(): a request that holds one of two files waits
	 *	for the other only where the request that holds that one waits for none that comes before it
	 *
	 *	What the journal does not do: remove() takes no lock, lock() waits for a lock as long as lockFile() does, a merge of a
	 *	file that another writer changed keeps neither the order of its keys nor a value it holds twice, and a changed value
	 *	whose content the other writer wrote once more in another key order counts as the other writer's and stays
	 *
	 *	@package						Dape/Nino
	 *	@author							David Perchermeier <mail@dape.io>
	 *	@link								https://github.com/dapeio/nino
	 */
	class Journal {

		// The file that is locked first
		private const string FIRST = '/config.php';

		// The file that is locked last but one; meta.php, \Nino\Text::META_PATH, is locked last
		private const string BLACKLIST = '/text/blacklist.php';

		// The keys of config.php that edit() may change and undo() gives back
		private const array CONFIG_KEYS = [ '/nino/http/routes', '/nino/html/images', '/nino/html/navroutes' ];

		/**
		 *	The order the locks of several files are taken in: config.php first, then every other file by its path - the text files
		 *	of the languages and global.php - then the blacklist, then meta.php. A path is put in the name it is locked under
		 *	(\Nino\Filesystem::lockKey()) first, so that two spellings of one file are one place in the order
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$paths				Virtual paths, in any spelling lockFile() takes
		 *
		 *	@return 	array										The same files by their canonical paths in that order, none twice
		 */
		public static function order( array &$appData, array $paths ): array {

			$paths = array_values( array_unique( array_map( static fn( mixed $path ): string => \Nino\Filesystem::lockKey( $appData, (string) $path ), $paths ) ) );
			$rest 	= array_values( array_diff( $paths, [ self::FIRST, self::BLACKLIST, \Nino\Text::META_PATH ] ) );

			sort( $rest );

			return array_merge(
				in_array( self::FIRST, $paths, true ) === true ? [ self::FIRST ] : [],
				$rest,
				in_array( self::BLACKLIST, $paths, true ) === true ? [ self::BLACKLIST ] : [],
				in_array( \Nino\Text::META_PATH, $paths, true ) === true ? [ \Nino\Text::META_PATH ] : []
			);
		}

		/**
		 *	The locks of several files, taken in the order of order() and waited for. All of them or none
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$paths				Virtual paths
		 *
		 *	@return 	array|string						The canonical paths this call took - one the request held already is not taken and not listed -, or the first path whose lock could not be had, with every lock this call took let go
		 */
		public static function lock( array &$appData, array $paths ): array|string {

			$paths = self::order( $appData, $paths );
			$taken = [];

			foreach( $paths as $path ) {

				if( \Nino\Filesystem::isLocked( $appData, $path ) === true )
					continue;

				if( \Nino\Filesystem::lockFile( $appData, $path ) === false ) {
					self::unlock( $appData, $taken );
					return $path;
				}

				$taken[] = $path;
			}

			// What this request read of these files before it had their locks may be older than the files, and so may what it
			// made of them: the next read of each is a read of the disk
			foreach( $paths as $path )
				self::_fresh( $appData, $path );

			unset( $appData['./nino/html/filecache'], $appData['./nino/locales/text'] );

			return $taken;
		}

		/**
		 *	Let the locks go that lock() answered. A path that a write let go already is no error
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$taken				What lock() answered
		 *
		 *	@return 	void
		 */
		public static function unlock( array &$appData, array $taken ): void {

			foreach( $taken as $path )
				\Nino\Filesystem::unlockFile( $appData, (string) $path );
		}

		/**
		 *	A file as it is on the disk: the read a decision is made on
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$path					A virtual path
		 *	@param		mixed			$default			What a file that is not there reads as
		 *
		 *	@return 	mixed
		 */
		public static function read( array &$appData, string $path, mixed $default = [] ): mixed {

			// The slot of the cache is dropped, not asked: its fingerprint is the mtime in seconds and the size, so a file that
			// was rewritten with as many bytes within the second it was read in is served from the slot as it was. The compiled
			// copy of OPcache goes as well: it is checked once in revalidate_freq seconds, and a hand edit in between is not seen
			self::_fresh( $appData, $path );

			return \Nino\Filesystem::getFileContent( $appData, $path, $default );
		}

		/**
		 *	One write of a step: a file of the project changed, with what is needed to give it back noted - what this call took
		 *	out, put in or set to another value, and where it stood, and nothing else.
		 *
		 *	The request ends with \Nino\Runtime::fail() where the path is in the journal already (a writer composes one change of
		 *	a file; a change that had nothing to change journals nothing and is no first edit), where keep is true and the request
		 *	does not hold the lock of the path, and where the change of config.php touches a key but the three that are given back
		 *	(/nino/http/routes, /nino/html/images, /nino/html/navroutes): undo() gives back no other
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$journal			(reference) Canonical virtual path => what undo() needs: 'before' and 'after' (the bytes, null for no file), 'mode', 'keep' and, of a list or a map, 'kind', 'removed', 'order', 'added' and 'changed'
		 *	@param		string		$path					A virtual path of a .php file
		 *	@param		callable	$change				function( array $state ): ?array - the new content, null where there is nothing to change
		 *	@param		bool			$dropEmpty		Whether a file that holds nothing after the change is no file: global.php, meta.php and the blacklist are none while they are empty, a file of a language is a language
		 *	@param		bool			$keep					Whether the caller holds the lock of the file and keeps it: the file is read from the disk, written beside and renamed over, and the lock stays
		 *
		 *	@return 	bool										False where the file could not be written - a file with nothing to change is none
		 */
		public static function edit( array &$appData, array &$journal, string $path, callable $change, bool $dropEmpty = false, bool $keep = false ): bool {

			$path = \Nino\Filesystem::lockKey( $appData, $path );

			// A writer composes one change of a file: a second would be given back from a state the first one has not left
			if( isset( $journal[$path] ) === true )
				\Nino\Runtime::fail( 'Journal: "'. $path. '" is written twice in one journal' );

			// A write beside and renamed over that no lock keeps out of the way of another writer is the loss it is there to prevent
			if( $keep === true && \Nino\Filesystem::isLocked( $appData, $path ) === false )
				\Nino\Runtime::fail( 'Journal: "'. $path. '" is written with the lock kept, and this request holds none' );

			$real 		= \Nino\Filesystem::path( $appData, $path );
			$entry 		= null;
			$nothing 	= false;

			$apply = function( mixed $state ) use ( $change, $real, $keep, $path, &$entry, &$nothing ): ?array {

				$state = is_array( $state ) === true ? $state : [];
				$new 	 = $change( $state );

				if( $new === null ) {
					$nothing = true;
					return null;
				}

				if( $path === self::FIRST && array_diff_key( $state, array_flip( self::CONFIG_KEYS ) ) !== array_diff_key( $new, array_flip( self::CONFIG_KEYS ) ) )
					\Nino\Runtime::fail( 'Journal: a change of config.php that touches a key besides '. implode( ', ', self::CONFIG_KEYS ). ' cannot be given back' );

				// The bytes putFileContent() writes of an array: what the file holds when this is written, and what is compared to it
				$entry = [ 'before' => self::_fileBytes( $real ), 'after' => '<?php return '. var_export( $new, true ). ';', 'mode' => @fileperms( $real ), 'keep' => $keep ] + self::_taken( $state, $new, $path === self::FIRST );

				return $new;
			};

			if( $keep === true ) {

				$new = $apply( self::read( $appData, $path, [] ) );

				if( $new === null )
					return true;

				$written = self::_replace( $real, $entry['after'], $entry['mode'] );

				self::_forget( $appData, $path );

			} else
				$written = \Nino\Filesystem::mutate( $appData, $path, $apply );

			if( $written === true ) {

				// Taken away only while it holds what was written: a writer that came in between has put its own in
				if( $dropEmpty === true && $entry['after'] === '<?php return '. var_export( [], true ). ';' && self::_fileBytes( $real ) === $entry['after'] && @unlink( $real ) === true ) {
					$entry['after'] = null;
					self::_forget( $appData, $path );
				}

				$journal[$path] = $entry;
			}

			return $written === true || $nothing === true;
		}

		/**
		 *	A file taken away whole, to be given back from its bytes. No lock is taken: the caller's step is what keeps another
		 *	writer out of the file, or does not
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$journal			(reference) See edit()
		 *	@param		string		$path					A virtual path
		 *
		 *	@return 	bool										False where the file is there and could not be removed - a file that is not there is none to remove
		 */
		public static function remove( array &$appData, array &$journal, string $path ): bool {

			$path = \Nino\Filesystem::lockKey( $appData, $path );

			if( isset( $journal[$path] ) === true )
				\Nino\Runtime::fail( 'Journal: "'. $path. '" is written twice in one journal' );

			$real = \Nino\Filesystem::path( $appData, $path );
			$done = true;

			if( file_exists( $real ) === true || is_link( $real ) === true ) {

				$entry = [ 'before' => self::_fileBytes( $real ), 'after' => null, 'mode' => @fileperms( $real ), 'keep' => false ];

				if( @unlink( $real ) === false )
					$done = false;
				else
					$journal[$path] = $entry;

				self::_forget( $appData, $path );
			}

			return $done;
		}

		/**
		 *	Give back what the journal holds, the last write first. An entry that cannot be given back - the lock cannot be had, the
		 *	file does not parse, holds no array or another kind of array than the step wrote, the write fails - leaves the file as
		 *	the other writer left it, is named in the answer, and the entries before it are given back all the same
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$journal			See edit()
		 *
		 *	@return 	array										The virtual paths that could not be given back
		 */
		public static function undo( array &$appData, array $journal ): array {

			$lost = [];

			foreach( array_reverse( $journal, true ) as $path => $entry ) {

				$path = (string) $path;

				// The lock of a kept path is the caller's, and is never let go here. A caller that let it go - a helper wrote the
				// path in between, or the caller unlocked before it undid - has none to keep this file out of the way: the lock is
				// taken for this entry and let go with it
				$held = \Nino\Filesystem::isLocked( $appData, $path );

				if( \Nino\Filesystem::lockFile( $appData, $path ) === false ) {
					$lost[] = $path;
					continue;
				}

				$done = false;

				try {
					$done = self::_giveBack( $appData, $path, $entry );
				} finally {

					if( $entry['keep'] === false || $held === false )
						\Nino\Filesystem::unlockFile( $appData, $path );
				}

				if( $done === false )
					$lost[] = $path;

				self::_forget( $appData, $path );
			}

			return $lost;
		}

		/**
		 *	Give back what the journal holds, the last write first, and stop at the first entry that cannot be given back: the files
		 *	before it stay as the step wrote them. What stays of a step that could not be given back is then a prefix of its writes -
		 *	a step whose writes are ordered so that every prefix of them loses nothing loses nothing here - where undo(), which goes
		 *	on with the earlier entries, leaves any selection of them
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$journal			See edit()
		 *
		 *	@return 	array<int, string>	No path where everything was given back; else the path that could not be given back and every path written before it, in the order they were written
		 */
		public static function unwind( array &$appData, array $journal ): array {

			$paths = self::paths( $journal );

			foreach( array_reverse( $journal, true ) as $path => $entry )
				if( self::undo( $appData, [ $path => $entry ] ) !== [] )
					return array_slice( $paths, 0, (int) array_search( (string) $path, $paths, true ) + 1 );

			return [];
		}

		/**
		 *	The paths a journal has written, in the order they were written
		 *
		 *	@param		array 		$journal			See edit()
		 *
		 *	@return 	array
		 */
		public static function paths( array $journal ): array {
			return array_map( 'strval', array_keys( $journal ) );
		}

		/**
		 *	What a change took out of a file's content, what it put in or set to another value, and the order the content stood in:
		 *	all that giving it back may touch
		 *
		 *	@param		array 		$state				The content before
		 *	@param		array 		$new					The content after
		 *	@param		bool			$config				Whether the file is config.php
		 *
		 *	@return 	array										[ 'removed' => ..., 'order' => ..., 'added' => ..., 'changed' => ..., 'kind' => ... ]: a list, a map or - for config.php - a map of the three keys that are written
		 */
		private static function _taken( array $state, array $new, bool $config ): array {

			// A key that is in both and holds another value: key => [ 'was' => ..., 'is' => ... ]
			$differ = static function( array $was, array $now ): array {

				$changed = [];

				foreach( $now as $key => $value )
					if( array_key_exists( $key, $was ) === true && $was[$key] !== $value )
						$changed[$key] = [ 'was' => $was[$key], 'is' => $value ];

				return $changed;
			};

			if( $config === true ) {

				$removed = [];
				$order 	 = [];
				$added 	 = [];
				$changed = [];

				foreach( self::CONFIG_KEYS as $key ) {

					$was = is_array( $state[$key] ?? null ) === true ? $state[$key] : [];
					$now = is_array( $new[$key] ?? null ) === true ? $new[$key] : [];

					$removed[$key] = array_diff_key( $was, $now );
					$order[$key] 	 = array_keys( $was );
					$added[$key] 	 = array_diff_key( $now, $was );
					$changed[$key] = $differ( $was, $now );
				}

				return [ 'removed' => $removed, 'order' => $order, 'added' => $added, 'changed' => $changed, 'kind' => 'config' ];
			}

			// A file that was empty is a list or a map by what is written into it
			if( array_is_list( $state === [] ? $new : $state ) === true )
				return [
					'removed' => array_values( array_filter( $state, static fn( mixed $value ): bool => in_array( $value, $new, true ) === false ) ), 'order' => $state,
					'added' => array_values( array_filter( $new, static fn( mixed $value ): bool => in_array( $value, $state, true ) === false ) ), 'changed' => [], 'kind' => 'list',
				];

			return [ 'removed' => array_diff_key( $state, $new ), 'order' => array_keys( $state ), 'added' => array_diff_key( $new, $state ), 'changed' => $differ( $state, $new ), 'kind' => 'map' ];
		}

		/**
		 *	The content of a file that somebody else changed meanwhile, with this step's changes taken back and nothing else: what
		 *	this step took out is put back where it stood, what it put in is taken out, what it set is set back, and every one
		 *	of the last two only while the file holds what this step wrote - a key another writer changed since is theirs. What the
		 *	other writer took out stays out
		 *
		 *	@param		array 		$now					What the file holds
		 *	@param		array 		$entry				See edit()
		 *
		 *	@return 	array
		 */
		private static function _putBack( array $now, array $entry ): array {

			// A map: the keys this step put in or set go first, then what it took out comes back in the order it stood
			$merge = static function( array $now, array $removed, array $order, array $added, array $changed ): array {

				foreach( $added as $key => $value )
					if( array_key_exists( $key, $now ) === true && $now[$key] === $value )
						unset( $now[$key] );

				foreach( $changed as $key => $values )
					if( array_key_exists( $key, $now ) === true && $now[$key] === $values['is'] )
						$now[$key] = $values['was'];

				$out = [];

				foreach( $order as $key )
					if( array_key_exists( $key, $now ) === true )
						$out[$key] = $now[$key];
					else if( array_key_exists( $key, $removed ) === true )
						$out[$key] = $removed[$key];

				return $out + $now;
			};

			if( $entry['kind'] === 'config' ) {

				foreach( $entry['removed'] as $key => $removed )
					if( $removed !== [] || ( $entry['added'][$key] ?? [] ) !== [] || ( $entry['changed'][$key] ?? [] ) !== [] )
						$now[$key] = $merge( is_array( $now[$key] ?? null ) === true ? $now[$key] : [], $removed, $entry['order'][$key], $entry['added'][$key] ?? [], $entry['changed'][$key] ?? [] );

				return $now;
			}

			if( $entry['kind'] === 'list' ) {

				// A value this step put in is taken out where it is: in a list the value is all there is to tell it by
				$now = array_values( array_filter( $now, static fn( mixed $value ): bool => in_array( $value, $entry['added'], true ) === false ) );
				$out = [];

				foreach( $entry['order'] as $value )
					if( in_array( $value, $now, true ) === true || in_array( $value, $entry['removed'], true ) === true )
						$out[] = $value;

				return array_values( array_unique( array_merge( $out, $now ), SORT_REGULAR ) );
			}

			return $merge( $now, $entry['removed'], $entry['order'], $entry['added'], $entry['changed'] );
		}

		/**
		 *	One entry given back, under the lock the request holds
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$path					A canonical virtual path
		 *	@param		array 		$entry				See edit()
		 *
		 *	@return 	bool										False where the file could not be given back and was left as it is
		 */
		private static function _giveBack( array &$appData, string $path, array $entry ): bool {

			$real 	= \Nino\Filesystem::path( $appData, $path );
			$bytes 	= self::_fileBytes( $real );
			$made 	= $entry['before'] === null;

			// What this step wrote is still there: the file has the bytes it had. Anything else was written by another
			// writer since, whose keys stay, and only what this step changed is given back. Compared first: a file that holds
			// what was written needs no merge, and the merge of a file that holds more could not tell what is the step's own
			// from what the other writer made equal to it
			if( $bytes === $entry['after'] ) {

				if( $made === false )
					return self::_replace( $real, $entry['before'], $entry['mode'] );

				// A file taken away whole, that is a link nobody can re-create, is not there either, and is not given back
				return self::_absent( $real ) === true ? isset( $entry['kind'] ) : @unlink( $real );
			}

			if( isset( $entry['kind'] ) === false )
				return false;

			// A file the step made and another writer took away is as it was before the step
			if( $made === true && self::_absent( $real ) === true )
				return true;

			// What the other writer left, read here and nowhere else: a file that does not parse is the one thing that is no bug of
			// this code, and it is left as it is. An error anywhere else comes out
			try {
				$now = self::read( $appData, $path, [] );
			} catch( \Nino\Failure $failure ) {
				throw $failure;
			} catch( \Throwable ) {
				return false;
			}

			if( self::_mergeable( $now, $entry ) === false )
				return false;

			if( $entry['keep'] === true )
				return self::_putBackKept( $appData, $path, $entry, $now );

			$outcome = null;

			// Under the lock of this call to the end: a file the step made that nothing else is left in is taken away inside the
			// callback, so that no writer that waits for the lock can write into it between the answer and the unlink
			$done = \Nino\Filesystem::mutate( $appData, $path, static function( mixed $now ) use ( $entry, $real, &$outcome ): ?array {

				$back = self::_putBack( is_array( $now ) === true ? $now : [], $entry );

				if( $entry['before'] === null && $back === [] ) {
					$outcome = @unlink( $real );
					return null;
				}

				return $back;
			} );

			return $outcome ?? $done;
		}

		/**
		 *	_putBack() of a file whose lock the caller keeps: read from the disk, and written beside and renamed over, so that
		 *	the lock is not let go by the write
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$path					A virtual path
		 *	@param		array 		$entry				See edit()
		 *	@param		mixed			$now					What the file holds, read from the disk under the lock: an array of the kind of the entry
		 *
		 *	@return 	bool
		 */
		private static function _putBackKept( array &$appData, string $path, array $entry, mixed $now ): bool {

			$real = \Nino\Filesystem::path( $appData, $path );

			$back = self::_putBack( is_array( $now ) === true ? $now : [], $entry );

			// A file this step made and nothing else is in: no file is what it was
			if( $entry['before'] === null && $back === [] )
				return @unlink( $real );

			// The mode the file has at that moment, as mutate() leaves it: a writer that changed it since has the say
			return self::_replace( $real, '<?php return '. var_export( $back, true ). ';', @fileperms( $real ) );
		}

		/**
		 *	Whether what a file holds is what an entry can be merged into: an array of the kind the step wrote
		 *
		 *	@param		mixed			$now					What the file holds
		 *	@param		array 		$entry				See edit()
		 *
		 *	@return 	bool
		 */
		private static function _mergeable( mixed $now, array $entry ): bool {

			if( is_array( $now ) === false )
				return false;

			if( $entry['kind'] === 'list' )
				return array_is_list( $now );

			if( $now !== [] && array_is_list( $now ) === true )
				return false;

			if( $entry['kind'] === 'config' )
				foreach( self::CONFIG_KEYS as $key )
					if( array_key_exists( $key, $now ) === true && is_array( $now[$key] ) === false )
						return false;

			return true;
		}

		/**
		 *	Whether nothing is at a real path: no file, no directory, no link
		 *
		 *	@param		string		$real
		 *
		 *	@return 	bool
		 */
		private static function _absent( string $real ): bool {

			clearstatcache( true, $real );

			return file_exists( $real ) === false && is_link( $real ) === false;
		}

		/**
		 *	What the request and OPcache know of a file forgotten: the next read is a read of the disk
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$path					A virtual path
		 *
		 *	@return 	void
		 */
		private static function _fresh( array &$appData, string $path ): void {

			unset( $appData['./nino/filesystem/cache'][$path], $appData['./nino/filesystem/cache'][ \Nino\Filesystem::lockKey( $appData, $path ) ] );

			$real = \Nino\Filesystem::path( $appData, $path );

			// Silenced for the reason given at \Nino\Filesystem::putFileContent(): opcache.restrict_api makes this call warn
			if( function_exists( 'opcache_invalidate' ) === true && is_file( $real ) === true )
				@opcache_invalidate( $real, true );
		}

		/**
		 *	The bytes of a file at its real path, null for none
		 *
		 *	@param		string		$real
		 *
		 *	@return 	string|null
		 */
		private static function _fileBytes( string $real ): ?string {

			clearstatcache( true, $real );
			$read = is_file( $real ) === true ? @file_get_contents( $real ) : false;

			return $read === false ? null : $read;
		}

		/**
		 *	A file put back as the bytes it had, beside it and renamed over: whole or not there, with the mode it had
		 *
		 *	@param		string		$real
		 *	@param		string		$bytes
		 *	@param		int|false	$mode
		 *
		 *	@return 	bool
		 */
		private static function _replace( string $real, string $bytes, int|false $mode ): bool {

			$temp = $real. '.'. bin2hex( random_bytes( 6 ) ). '.tmp';

			if( @file_put_contents( $temp, $bytes ) !== strlen( $bytes ) ) {
				@unlink( $temp );
				return false;
			}

			if( $mode !== false )
				@chmod( $temp, $mode & 0777 );

			if( @rename( $temp, $real ) === false ) {
				@unlink( $temp );
				return false;
			}

			return true;
		}

		/**
		 *	What the request has read of a file that was written outside of Filesystem, forgotten
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$path					A virtual path
		 *
		 *	@return 	void
		 */
		private static function _forget( array &$appData, string $path ): void {

			unset( $appData['./nino/filesystem/cache'][$path], $appData['./nino/html/filecache'], $appData['./nino/locales/text'] );

			$real = \Nino\Filesystem::path( $appData, $path );

			// Silenced for the reason given at \Nino\Filesystem::putFileContent(): opcache.restrict_api makes this call warn
			if( function_exists( 'opcache_invalidate' ) === true && is_file( $real ) === true )
				@opcache_invalidate( $real, true );
		}
	}
}
