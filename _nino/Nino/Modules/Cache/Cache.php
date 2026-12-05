<?php
declare(strict_types=1);
/**
 *	Nino								A compact filesystembased php framework
 *	Modules\\Cache				see _nino/Nino/Modules/Modules.php for the
 *											package-level docblock
 *
 *	@package						Dape/Nino
 *	@author							David Perchermeier <mail@dape.io>
 *	@link								https://github.com/dapeio/nino
 */
namespace Nino\Modules {

	/**
	 *	Nino								A compact filesystembased php framework
	 *	Modules							All optional modules
	 *	Cache								Full-page cache for anonymous GET requests. A hit skips
	 *											the render - routing, template reads, the fill and
	 *											shortcode passes - and answers from a stored copy.
	 *
	 *											It does not skip \Nino\init(), and cannot: a stored page
	 *											carries two values that belong to whoever is asking for
	 *											it, not to whoever it was rendered for, and both are only
	 *											knowable once the session is up.
	 *
	 *											  - the [csrf] token. Serving one visitor's token to
	 *											    everybody would leak it and 403 every form
	 *											    submission but theirs.
	 *											  - the [jstext] nonce, which the Content-Security-Policy
	 *											    header whitelists for that one response. Freezing it
	 *											    for the life of a cache entry makes it readable by
	 *											    anyone who fetches the page, which is exactly the
	 *											    property a nonce may not have - and Http's own
	 *											    default policy comment notes that the csp is
	 *											    load-bearing here, since textfills go into the page
	 *											    unescaped.
	 *
	 *											Both are therefore stored as markers and stamped with
	 *											this request's values on the way out (see _stamp()), and
	 *											the header keeps the nonce Jstext just generated. Serving
	 *											before the boot would mean giving up one or the other.
	 *
	 *											The Content-Security-Policy the page was sent with is
	 *											stored beside it, nonce as a marker, and put back on a
	 *											hit. A hit never renders, so a module that widens the
	 *											policy for what a page uses (an embed's frame-src, a
	 *											consent placeholder's script-src) would not run for it,
	 *											and the page would be served under the narrower default.
	 *											That is why the output callback runs at priority 9: after
	 *											every callback at a lower priority, a feature's at the
	 *											default 5 among them, so the stored policy is the final one.
	 *
	 *											What is never cached, regardless of configuration: any
	 *											method but GET, anything with query vars, any uri under
	 *											/_admin (the workbench - see TOOL_PREFIXES) or /. (module
	 *											endpoints), any response that is not a plain 200, every
	 *											request from a logged in user, every page whose own route
	 *											has a response callback registered for it, since
	 *											answering from here would never call it, everything a
	 *											wildcard route answers, where the addresses are the
	 *											visitor's to invent and one entry per invented one is
	 *											disk a stranger decides the size of, and every response
	 *											that names a file, which the kernel sends from the file.
	 *
	 *	@package						Dape/Nino
	 *	@author							David Perchermeier <mail@dape.io>
	 *	@link								https://github.com/dapeio/nino
	 */

	class Cache {

		// Under /data, ie. the private tree - never served by a webserver, and
		// dropped wholesale by _invalidate()
		private const string DIR = '/data/cache';

		// The mark of the last drop, beside the pages and not in their folder: _invalidate() writes a new one before it removes
		// anything, and a page is stored only if the mark it was rendered under is still the one there (see callbackOutput()).
		// A dot segment, like the lock files beside it: a backup leaves it out
		private const string GENERATION = '/data/.cache-generation';

		private const int DEFAULT_TTL = 3600;

		// Stand-ins for the two per-request values, long and unguessable enough
		// that no page content can collide with them
		private const string CSRF_MARK	= '@@nino-cache-csrf-2f8a@@';
		private const string NONCE_MARK	= '@@nino-cache-nonce-2f8a@@';

		// A write through one of these drops the cache. The tools are ordinary
		// requests from here, so this needs no hook inside _admin/ - which a module has no business
		// reaching into anyway.
		private const array TOOL_PREFIXES = [ '/_admin' ];

		/**
		 *	Module initiating
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	void
		 */
		public static function init( array &$appData ): void {

			self::_begin( $appData );

			// Priority 9, ie. after \Nino\Csrf (1) and Modules\Jstext (0): a hit
			// is answered from inside this callback and never reaches the render,
			// so everything that composes the response header has to have run
			\Nino\Callbacks::registerCallback( $appData, '/nino/http/response', [ self::class, 'callbackResponse' ], 9 );

			// The only hook with a finished body in hand - registered whether or
			// not the cache is on, so that switching it off (itself a write
			// through /_admin) still drops what is stored. Priority 9 as well:
			// it stores the policy, and a feature widens that in its own output
			// callback (priority 5, and features initialise after the kernel's
			// modules) - stored earlier, it would be the unwidened one
			\Nino\Callbacks::registerCallback( $appData, '/nino/http/output', [ self::class, 'callbackOutput' ], 9 );
		}

		/**
		 *	Say, while a page renders, that the page must not live in the cache
		 *	past a moment: a shortcode whose output depends on the clock ("open
		 *	today", "until tomorrow") calls it with the moment its output stops
		 *	being true, and the page that is stored carries the earliest moment
		 *	any call named, if that is before the configured lifetime ends. It
		 *	never extends a lifetime, and several calls keep the smallest.
		 *
		 *	The moment is measured against the clock the cache itself reads,
		 *	time(): code that keeps a clock of its own works out the seconds left
		 *	on it and passes time() + that, not a moment taken from its own clock.
		 *
		 *	It is a runtime value of the request being rendered ('./nino/cache/until'),
		 *	so nothing a visitor sends and nothing the workbench writes reaches
		 *	it, and it is not stored in a configuration. Where the cache is off, or
		 *	the page is not one the cache stores, it does nothing. A moment that has
		 *	passed already means the page is not stored at all.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		int				$until				A unix timestamp: the page is good until then
		 *
		 *	@return 	void
		 */
		public static function limit( array &$appData, int $until ): void {

			$set = $appData['./nino/cache/until'] ?? null;

			if( is_int( $set ) === false || $until < $set )
				$appData['./nino/cache/until'] = $until;
		}

		/**
		 *	Answer from the cache if there is a fresh copy, otherwise fall
		 *	through and let the request render normally
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current request
		 *
		 *	@return 	void
		 */
		public static function callbackResponse( array &$appData, array &$request ): void {

			if( self::_prepare( $appData, $request ) === false )
				return;

			// Ends the request here: no route callbacks, no fills, no render.
			// That is the entire point of the module, and _servable() has
			// already established there is nothing registered that this would
			// silently skip
			\Nino\Http::output( $appData, $request );
		}

		/**
		 *	Decide whether this request is answered from the cache and, if so,
		 *	shape $request into that answer - body, header, and the locale the
		 *	page was rendered in. Split out from callbackResponse() so the
		 *	decision is testable without the exit that follows it in
		 *	production, the same split Modules\Maintenance makes
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current request
		 *
		 *	@return 	bool										Whether a stored page was applied
		 */
		public static function _prepare( array &$appData, array &$request ): bool {

			// The lists as they stand before the page is drawn: a shortcode that adds a file while it draws is no change of the lists
			$appData['./nino/cache/assets'] = self::_assets( $appData );

			if( self::_servable( $appData, $request ) === false )
				return false;

			if( self::_answer( $appData, $request ) === true )
				return true;

			return false;
		}

		/**
		 *	Record the mark of the last drop where the request starts: a page is stored only if no drop has run since (see callbackOutput()).
		 *	Called from init(), the first thing of the cache that a request reaches, so that what the render reads after it - the
		 *	routes, the fills, the templates - is not older than the mark. What the kernel read before the modules started (config.php)
		 *	is older, and a drop between that read and this one is not seen. One small read of a file, and none where the cache is off
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	void
		 */
		public static function _begin( array &$appData ): void {

			if( ( $appData['/nino/cache/status'] ?? false ) === true )
				$appData['./nino/cache/generation'] = self::_generation( $appData );
		}

		/**
		 *	Shape $request into the stored page of this uri, if there is a fresh one that fits this request - the half of _prepare()
		 *	that reads the entry
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current request
		 *
		 *	@return 	bool										Whether a stored page was applied
		 */
		private static function _answer( array &$appData, array &$request ): bool {

			$path		= self::DIR. '/'. self::_key( $request ). '.php';

			// The file itself and not Filesystem::getFileContent(), which asks stat() and then includes without a guard: a drop that removes
			// the page between the two raises a warning from the include, and a warning php raised itself ends the request
			// (\Nino\Runtime::handleError()). Here the @ makes a page that is gone a miss. Measured with writers and readers of one page
			// against a dropper, 150 drops: without it the readers ended in that warning; the key is a sha1, so there is no path to refuse.
			// The stat comes first all the same: OPcache answers an include of a removed file from its compiled copy, so a page that a
			// drop removed would be served until the copy is evicted (measured with opcache.enable_cli: a hit with the old body 3 s
			// after the drop). The drop and the removals below tell OPcache as well (see _forget())
			$file		= \Nino\Filesystem::path( $appData, $path );

			clearstatcache( true, $file );

			if( is_file( $file ) === false )
				return false;

			$entry	= @include $file;

			if( is_array( $entry ) === false || is_string( $entry['body'] ?? null ) === false )
				return false;

			// A page stored with other bundle lists than this request has - after an update that moved files from one bundle
			// to another, or added a bundle - names the files of that time, and a form drawn from it has no look and no script.
			// It is drawn again. The entry goes right away, like one past its lifetime below: a page that is not stored a second
			// time - its route is gone, or it is not servable any more - would leave it lying until the whole cache is dropped
			if( ( $entry['assets'] ?? null ) !== $appData['./nino/cache/assets'] ) {
				self::_forget( \Nino\Filesystem::path( $appData, $path ) );
				return false;
			}

			// An entry past its lifetime goes now rather than being read and
			// rejected on every request until something drops the whole cache
			if( ( $entry['expires'] ?? 0 ) < time() ) {
				self::_forget( \Nino\Filesystem::path( $appData, $path ) );
				return false;
			}

			// The route's own locale, which \Nino\request() applies through
			// Locales::response() right after this callback round - which
			// answering here skips. Without this a visit to a locale-bound page
			// would stop switching the session over as soon as it was cached.
			//
			// Only where it differs from the one the visitor is served in, as
			// Locales::response() has it: every entry names a locale, the
			// page of a route with none of its own that of the visitor, and
			// writing that into the session would give each hit a cookie
			if( is_string( $entry['locale'] ?? null ) === true && $entry['locale'] !== '' && $entry['locale'] !== \Nino\Locales::getCurrentLocale( $appData ) )
				\Nino\Locales::setCurrentLocale( $appData, $entry['locale'] );

			// The policy the page was sent with, widened by whatever the
			// features that rendered it added. Without one (an entry from
			// before the policy was stored, or a page sent without any) the
			// header composed by the response callbacks stands - and so it does
			// when the stored one cannot be completed: a policy stored with a
			// nonce, read by a request that has none, would otherwise be sent
			// with 'nonce-@@...@@' in it
			if( is_string( $entry['csp'] ?? null ) === true && $entry['csp'] !== '' ) {

				$policy = self::_stamp( $appData, $entry['csp'], false );

				if( str_contains( $policy, self::NONCE_MARK ) === false )
					$request['/nino/http/response']['header']['Content-Security-Policy'] = $policy;
			}

			$request['/nino/http/response']['body'] 									= self::_stamp( $appData, $entry['body'], false );
			$request['/nino/http/response']['header']['X-Nino-Cache']	= 'hit';

			return true;
		}

		/**
		 *	Store a finished response, or drop the whole cache if this request
		 *	was a successful write through one of the tools
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Finished request
		 *
		 *	@return 	void
		 */
		public static function callbackOutput( array &$appData, array &$request ): void {

			$method	= (string) ( $request['/nino/http/request']['method'] ?? '' );
			$uri 		= (string) ( $request['/nino/http/request']['uri'] ?? '' );
			$status	= (int) ( $request['/nino/http/response']['statusCode'] ?? 0 );

			// Checked here rather than in callbackResponse(): only the finished
			// response says whether the write was accepted, and a rejected one
			// (a 403 from the csrf guard, a validation error) changed nothing
			// that would need dropping
			if( $status === 200 && in_array( $method, [ 'GET', 'HEAD', 'OPTIONS' ], true ) === false && self::_isTool( $uri ) === true ) {
				self::_invalidate( $appData );
				return;
			}

			if( self::_cacheable( $appData, $request ) === false || $status !== 200 )
				return;

			$body = $request['/nino/http/response']['body'] ?? null;

			// A json body is an api answer, not a page; a redirect's body is
			// beside the point and its Location header is not stored at all; and
			// a response that names a file, or carries the stream of one, is sent
			// from the file and not from its body (see \Nino\Http::output()) -
			// whatever body it still has is not the answer, and a copy of the
			// bytes would outlive the file and the lifetime its headers give
			if( is_string( $body ) === false || $body === '' || isset( $request['/nino/http/response']['header']['Location'] ) === true
				|| isset( $request['/nino/http/response']['file'] ) === true || isset( $request['./nino/http/stream'] ) === true )
				return;

			// A download (\Nino\Http::download()) is bytes with a name and a type that the stored body would lose: a copy of them would be served as a page.
			// Cache-Control is no word on this: it speaks to browsers and proxies, and every page carries no-store by default (\Nino\Http)
			if( ( $request['/nino/http/response']['raw'] ?? false ) === true )
				return;

			// The lifetime the configuration gives, cut short by a shortcode that
			// said where its output stops being true (see limit()); a moment that
			// has passed leaves nothing worth storing, and a page that is not
			// stored is not marked as one that was
			$expires = time() + self::_ttl( $appData );
			$until	 = $appData['./nino/cache/until'] ?? null;

			if( is_int( $until ) === true && $until < $expires )
				$expires = $until;

			if( $expires <= time() )
				return;

			// A page rendered before the cache was dropped holds what the drop was made to remove: an edit in the workbench writes, and
			// drops the cache after it, and a render that read the old data and finishes after the drop would store it for the whole
			// lifetime. The mark read when the render began (see _prepare()) is compared with the one that is there at the store; without a mark of the
			// render's own (the output of a request that did not come through _prepare()) the one of this moment is the start
			$generation	= $appData['./nino/cache/generation'] ?? self::_generation( $appData );

			if( self::_generation( $appData ) !== $generation )
				return;

			// Says so on the way out as well as on a hit: without both, whether
			// the cache is doing anything is only visible by timing the request
			$request['/nino/http/response']['header']['X-Nino-Cache'] = 'miss';

			$policy = $request['/nino/http/response']['header']['Content-Security-Policy'] ?? '';
			$path		= self::DIR. '/'. self::_key( $request ). '.php';

			if( \Nino\Filesystem::putFileContent( $appData, $path, [
				'expires'	=> $expires,
				'locale'	=> (string) ( $request['/nino/http/response']['locale'] ?? '' ),
				'assets'	=> $appData['./nino/cache/assets'] ?? self::_assets( $appData ),
				'body' 		=> self::_stamp( $appData, $body, true ),
				'csp' 		=> is_string( $policy ) === true ? self::_stamp( $appData, $policy, true ) : '',
			] ) === false )
				return;

			// The comparison above and this write are two steps, and a drop can run between them: it writes its mark first and removes the folder
			// after, so a page written after the folder was listed is not removed by it - and the mark it wrote is there to be seen. The mark
			// is read once more after the write, and a page that was written across a drop is removed. Either the drop's removal takes
			// the page or this read sees the drop's mark: the mark is written before the removal starts, the page is written before this read.
			// At worst a page that a request stored anew after the drop goes with it, which is a miss. Measured with a render held
			// by signal files while another process dropped the cache (tests/cache-generation-smoke.php)
			if( self::_generation( $appData ) !== $generation )
				self::_forget( \Nino\Filesystem::path( $appData, $path ) );
		}

		/**
		 *	Remove a stored page, and its compiled copy where OPcache keeps one: the include of a file that is gone is answered from the
		 *	copy while it lives
		 *
		 *	@param		string		$file					The absolute path of the page
		 *
		 *	@return 	void
		 */
		private static function _forget( string $file ): void {

			if( function_exists( 'opcache_invalidate' ) === true )
				@opcache_invalidate( $file, true );

			@unlink( $file );
		}

		/**
		 *	The mark of the last drop of the cache: a read of the file itself, not through the cache of the
		 *	file system of this request, which would answer with what the request read first
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	string									The mark, empty where the cache was never dropped
		 */
		private static function _generation( array &$appData ): string {

			$path = \Nino\Filesystem::path( $appData, self::GENERATION );

			clearstatcache( true, $path );

			return trim( (string) @file_get_contents( $path ) );
		}

		/**
		 *	Swap the two per-request values for their markers, or back again.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$html
		 *	@param		bool			$store				true = on the way in, false = on the way out
		 *
		 *	@return 	string
		 */
		private static function _stamp( array &$appData, string $html, bool $store ): string {

			$nonce	= (string) ( $appData['./nino/jstext/nonce'] ?? '' );

			// The token is looked up where it can be in the text: stored, the
			// one this visitor's session already holds - a page that rendered
			// no form has none in it, and minting one here would hand every
			// anonymous hit a session and a cookie for nothing -, and served,
			// only where the page carries the marker. A page with a form gets
			// its token for this visitor right here, as it always did
			$csrf		= '';

			if( $store === true )
				$csrf = (string) \Nino\Runtime::getSessionValue( $appData, './nino/csrf/token', '' );
			elseif( str_contains( $html, self::CSRF_MARK ) === true )
				$csrf = \Nino\Csrf::getToken( $appData );

			// An absent nonce (Jstext not enabled) must not become an empty
			// needle - str_replace() with one is a no-op, but pairing it with a
			// marker on the way out would put the marker into the page
			// A token that is not there is an empty needle, which replaces
			// nothing, and the marker is not in a page that has none to give
			$live 	= [ $csrf ];
			$marks	= [ self::CSRF_MARK ];

			if( $nonce !== '' ) {
				$live[] 	= $nonce;
				$marks[]	= self::NONCE_MARK;
			}

			return $store === true ? str_replace( $live, $marks, $html ) : str_replace( $marks, $live, $html );
		}

		/**
		 *	Whether this request may be answered from the cache. Everything
		 *	_cacheable() requires - a handler registered for this exact route
		 *	among it - plus the one condition that only matters for answering:
		 *	the route resolved to a plain 200.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$request
		 *
		 *	@return 	bool
		 */
		private static function _servable( array &$appData, array $request ): bool {

			if( self::_cacheable( $appData, $request ) === false )
				return false;

			return (int) ( $request['/nino/http/response']['statusCode'] ?? 0 ) === 200;
		}

		/**
		 *	Whether this request's output may be stored at all - the rules that
		 *	hold in both directions, so that nothing can be served under
		 *	conditions it was not stored under
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$request
		 *
		 *	@return 	bool
		 */
		private static function _cacheable( array &$appData, array $request ): bool {

			if( ( $appData['/nino/cache/status'] ?? false ) !== true )
				return false;

			// rawMethod as well as method: a HEAD is folded to GET for routing
			// (see Http::_cleanRawMethod()) and answers without a body, which is
			// neither worth storing nor safe to store under a GET's key
			if( ( $request['/nino/http/request']['method'] ?? '' ) !== 'GET' || ( $request['/nino/http/request']['rawMethod'] ?? '' ) !== 'GET' )
				return false;

			// A page is only the same page for everyone if nothing in the query
			// reached it - the locale switch is exactly such a query
			if( ( $request['/nino/http/request']['query'] ?? [] ) !== [] )
				return false;

			// Someone is signed in, so the page may carry their name, their
			// permissions, or an editing affordance nobody else may see
			if( \Nino\Auth::getCurrentUser( $appData ) !== false )
				return false;

			$uri 		= (string) ( $request['/nino/http/request']['uri'] ?? '' );
			$method	= (string) ( $request['/nino/http/request']['method'] ?? '' );

			// The tools and the module endpoints, always, whatever the
			// blacklist happens to say
			if( $uri === '' || self::_isTool( $uri ) === true || str_starts_with( $uri, '/.' ) === true )
				return false;

			// A project's own module may hang a handler off one specific route
			// (the shape Modules\Form and Modules\Newsletter use for their
			// endpoints, and the catalogue's Posts feature for its pages).
			// Answering from here would never call it - so such a page is not
			// stored either: those entries could only ever be written, never
			// read, and the page was told it was a miss for nothing
			if( isset( $appData['./nino/callbacks'][ '/nino/http/response/'. $method. ':/'. ( $request['/nino/http/response']['uri'] ?? '' ) ] ) === true )
				return false;

			// A wildcard route ('GET://blog/*') answers an unbounded set of
			// addresses, and the key is the address as asked for - so every
			// made-up one under it became an entry of its own, with a lock
			// side-car beside it, and an anonymous client could grow
			// private/data/ as fast as it could send requests. The wildcard's
			// own address is a route of its own and stays cacheable; what it
			// covers is answered live
			if( isset( $appData['/nino/http/routes'][ $method. ':/'. $uri ] ) === false
				&& \Nino\Http::requestRoute( $appData, $uri, $method ) !== null )
				return false;

			return \Nino\Http::matchesPath( $uri, (array) ( $appData['/nino/cache/blacklist'] ?? [] ) ) === false;
		}

		/**
		 *	@param		string		$uri
		 *
		 *	@return 	bool										Whether the uri addresses one of Nino's own tools
		 */
		private static function _isTool( string $uri ): bool {

			foreach( self::TOOL_PREFIXES as $prefix )
				if( $uri === $prefix || str_starts_with( $uri, $prefix. '/' ) === true )
					return true;

			return false;
		}

		/**
		 *	The bundle lists of this request as a stamp: what every page links is named by them, and they follow the code
		 *	that registers them as well as the configuration
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	string
		 */
		private static function _assets( array &$appData ): string {
			return sha1( serialize( [ $appData['/nino/html/assets'] ?? [], $appData['./nino/assets/followers'] ?? [] ] ) );
		}

		/**
		 *	@param		array			$request
		 *
		 *	@return 	string									Storage key: the requested uri and the locale it rendered in
		 */
		private static function _key( array $request ): string {

			// The request uri, not the response's: two routes can resolve to the
			// same page while the page itself still differs by the uri it was
			// asked for (html-header.tpl's canonical link is exactly that).
			// Hashed because a uri is not a filename.
			return sha1( ( $request['/nino/http/request']['uri'] ?? '' ). '|'. ( $request['/nino/http/response']['locale'] ?? '' ) );
		}

		/**
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	int											Configured lifetime in seconds, one hour if unset or nonsense
		 */
		private static function _ttl( array &$appData ): int {

			$ttl = $appData['/nino/cache/ttl'] ?? null;

			return ( is_int( $ttl ) === true && $ttl > 0 ) ? $ttl : self::DEFAULT_TTL;
		}

		/**
		 *	Drop every stored page. The whole directory rather than a matching
		 *	subset: one edit in a tool can change a textfill every page renders,
		 *	so there is no useful smaller unit, and dropping the lot also keeps
		 *	entries for uris nobody visits again from accumulating.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	void
		 */
		public static function _invalidate( array &$appData ): void {

			$dir = \Nino\Filesystem::path( $appData, self::DIR );

			// A new mark before anything is removed: a page whose render began under the old one is not stored once this has run (see
			// callbackOutput()). Random and not a count, so that a restore of the data tree that brings back an older mark cannot make a
			// page rendered before the drop look current. A mark that cannot be written leaves the drop as it was
			// Said only where the cache is on: a drop runs on every write of the workbench, and where nothing is stored there is nothing it could miss
			// The request that drops the cache has what it wrote behind it: where no other drop came since it took its mark (see _begin()), it
			// takes the new one, so that a page it renders after its own drop is stored. Read and written under the lock of the mark (the
			// write lets it go): a drop of another process in between would otherwise be taken for its own
			$locked	= \Nino\Filesystem::lockFile( $appData, self::GENERATION );
			$before	= self::_generation( $appData );
			$mark		= bin2hex( random_bytes( 8 ) );
			$marked	= \Nino\Filesystem::putFileContent( $appData, self::GENERATION, $mark, $locked ) !== false;

			if( $marked === true && $locked === true && ( $appData['./nino/cache/generation'] ?? null ) === $before )
				$appData['./nino/cache/generation'] = $mark;

			if( $marked === false && ( $appData['/nino/cache/status'] ?? false ) === true )
				trigger_error( 'The cache could not be marked as dropped; a page that is being rendered may be stored after the drop', E_USER_WARNING );

			// The lock side-car every write creates belongs to the entry (see
			// Filesystem::lockFile), and nothing else ever removes one - so
			// /data/.locks kept an empty file per page ever cached, for good.
			// Only one that nobody holds goes: it is locked without waiting and
			// removed under that lock. A lock file removed under a holder leaves
			// the holder with a lock on a file that is not there, and a writer that
			// comes after the removal locks the new one and is in beside it (measured
			// with three processes, 25 rounds: in together in every one). A process
			// that waits for the file while it is removed is let go with its lock on
			// a removed file, which lockFile() finds out and takes the new one.
			// The lock file that was opened is the one removed, and only if it
			// is still the file at the path once it is locked: between the
			// opening and the lock another invalidation can have removed it and
			// a writer made and locked a new one, which is not this one to remove.
			// A lock file that is held stays, and is looked at only when its page
			// has been stored anew and the cache is dropped once more
			$locks = \Nino\Filesystem::path( $appData, '/data' ). '/.locks';

			foreach( glob( $dir. '/*.php' ) ?: [] as $entry ) {

				// The compiled copy of the page goes with it (see _forget())
				if( function_exists( 'opcache_invalidate' ) === true )
					@opcache_invalidate( $entry, true );

				$lock		= $locks. '/'. sha1( self::DIR. '/'. basename( $entry ) ). '.lock';
				// 'r' makes no file: one that is not there is one less to remove
				$handle	= @fopen( $lock, 'r' );

				if( $handle === false )
					continue;

				if( flock( $handle, LOCK_EX | LOCK_NB ) === true ) {

					clearstatcache( true, $lock );

					$held = fstat( $handle );
					$path = @stat( $lock );

					if( is_array( $held ) === true && is_array( $path ) === true && $held['ino'] === $path['ino'] && $held['dev'] === $path['dev'] )
						@unlink( $lock );

					flock( $handle, LOCK_UN );
				}

				fclose( $handle );
			}

			\Nino\Filesystem::removeDir( $dir );

			// The trees kept of the templates are tidied away with the pages (see \Nino\Html::dropTrees())
			\Nino\Html::dropTrees( $appData );
		}
	}

}
