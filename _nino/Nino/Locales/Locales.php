<?php
declare(strict_types=1);
/**
 *	Nino								A compact filesystembased php framework
 *	Locales				Current-locale resolution, switching, and redirects
 *
 *	@package						Dape/Nino
 *	@author							David Perchermeier <mail@dape.io>
 *	@link								https://github.com/dapeio/nino
 */
namespace Nino {

	// Locales - current-locale resolution, switching, and redirects
	class Locales {

		// A locale id is exactly language_TERRITORY. Narrow on purpose: the value
		// becomes a filename (text/<locale>.php), so anything looser is a path
		// question, and every locale Nino itself ships uses this shape. What the
		// Language panel validates a new language with, and getTextLocales() lists by
		public const string PATTERN = '/^[a-z]{2}_[A-Z]{2}$/D';

		// A language in its own tongue: the name a visitor of that language reads in
		// the language switch of the site (the fill /_nino/locale/<code>/name), which
		// the setup wizard and the Language panel write when they add a language to a
		// project - from then on it is the editors' to change. The codes are the ones
		// that turn up in practice, never a whitelist of what a project may add: a
		// language with no entry here is named by its code
		public const array ENDONYMS = [
			'de_DE' => 'Deutsch',
			'de_AT' => 'Deutsch (Österreich)',
			'de_CH' => 'Deutsch (Schweiz)',
			'en_US' => 'English (US)',
			'en_GB' => 'English (UK)',
			'fr_FR' => 'Français',
			'it_IT' => 'Italiano',
			'es_ES' => 'Español',
			'nl_NL' => 'Nederlands',
			'pl_PL' => 'Polski',
			'pt_PT' => 'Português',
			'cs_CZ' => 'Čeština',
			'da_DK' => 'Dansk',
			'sv_SE' => 'Svenska',
		];

		// Where getTextLocales() keeps its answer for the length of the request
		private const string TEXT_CACHE = './nino/locales/text';

		public static function init( array &$appData ): void {

			// The project's configured native locale is the default for anyone
			// who hasn't picked one. AppData::$_initialInstance can only seed a
			// hardcoded placeholder there, since config.php isn't read until
			// AppData::init() - which runs immediately before this. Left at that
			// placeholder, every first visit rendered in whatever locale was
			// hardcoded rather than the project's own, and a project that does
			// not install that locale at all fell through to a text file that
			// does not exist: an unresolved [[key]] in place of every per-locale
			// fill on the page, the <html lang> and <title> included (since the
			// fill chain of \Nino\Html::getFills() such a language shows the
			// native language's texts; the default is still resolved here, so
			// that a first visit is in the project's own language).
			//
			// A native locale that isn't among the available ones is a broken
			// config: neither Install\Setup nor the Language panel writes one,
			// only a hand edit of config.php can - and the first available
			// locale is still a far better answer than a locale this project
			// has no text for at all.
			//
			// Assigned directly rather than through setCurrentLocale(): a
			// default nobody chose has no business being written into the
			// visitor's session, where it would then outlive a later change of
			// the project's native locale. useLocale() below is that same
			// intent under a name, for the callers that have one to reach for;
			// this assignment stands before the fallback it would use means
			// anything - './nino/locales/current' is still AppData's
			// hardcoded placeholder at this point, not a locale.
			$default = self::_default( $appData );

			if( $default !== '' )
				$appData['./nino/locales/current'] = $default;

			/*	A locale the visitor picked themselves still wins over that
				default - useLocale() verifies it and falls back to the value
				just set if it isn't available anymore.

				useLocale() rather than setCurrentLocale(), for the same reason
				the assignment above is a direct one. Where the stored locale is
				one the project has since dropped, the fallback is the default
				just resolved, and setCurrentLocale() wrote that default back
				into the visitor's session - a locale nobody chose, pinned there
				by init() itself, in exactly the place the comment above says it
				must never be. From then on this same line read it back and let
				it win, so a project that changed its native locale never
				reached that visitor again.

				What they did choose is left in the session untouched: it is not
				honoured while the project does not have that locale, and it is
				theirs again if it comes back.	*/
			$currentLocale = \Nino\Runtime::getSessionValue( $appData, './nino/locales/current' );

			if( is_string( $currentLocale ) === true )
				\Nino\Locales::useLocale( $appData, $currentLocale );

			// Registered rather than called directly out of \Nino\request(): a
			// route can declare its own 'statusCode' (eg. GET://_admin), and
			// Http::response() array_merge()s the route into the response array
			// *after* seeding it - calling this any earlier had the merge wipe
			// the 302 this sets right back to the route's own status, so the
			// Location header ended up in the response with a 200 and the
			// browser never followed it. Hooking '/nino/http/response' runs
			// this after that merge, same as Modules\Localepicker's own
			// locale-switch callback.
			\Nino\Callbacks::registerCallback( $appData, '/nino/http/response', [ self::class, 'callbackResponse' ] );
		}

		// Switch locale via the '/_nino/locales/current' query param and
		// redirect back to the current uri in the new locale
		public static function callbackResponse( array &$appData, array &$request ): void {

			self::switchFromQuery( $appData, $request, '/_nino/locales/current' );
		}

		/**
		 *	Apply the locale a query string asked for, and send the visitor to
		 *	that locale's own address for the page they are on.
		 *
		 *	The key is a parameter because there are two switches, not one:
		 *	this kernel class answers '?/_nino/locales/current=de_DE', and the
		 *	Localepicker module answers its own
		 *	'?/_nino/localepicker/current=de_DE' beside it. The picker's links
		 *	carry the second key, and have in every release; nothing Nino
		 *	draws carries the first, which stays for a link written by hand
		 *	and for a project that switched the picker off. The module used to
		 *	carry a verbatim copy of this method - two places to fix whenever
		 *	one of them turned out to be wrong.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *	@param		string		$queryKey			The query variable that carries the wanted locale
		 *
		 *	@return 	void
		 */
		public static function switchFromQuery( array &$appData, array &$request, string $queryKey ): void {

			// A request the csrf guard refused is answered with its 403 and
			// changes nothing, a switch asked for in its query string included
			if( \Nino\Csrf::blocked( $request ) === true )
				return;

			// Catch locale change. parse_str() legitimately creates arrays for a
			// query such as current[]=de_DE; only scalar locale ids are valid.
			$requestedLocale = $request['/nino/http/request']['query'][$queryKey] ?? null;
			if( is_string( $requestedLocale ) === false )
				return;

			$locale = \Nino\Locales::setCurrentLocale( $appData, $requestedLocale );

			// Keep the response's own 'locale' in sync with the switch just
			// made - \Nino\request() calls Locales::response() right after
			// Http::response()'s callbacks run, and that method reverts the
			// current locale straight back if it doesn't match this field.
			// Left at whatever Http::request() seeded it with (the locale
			// *before* this switch), that's exactly what would happen: the
			// switch above would never survive past this same request
			$request['/nino/http/response']['locale'] = $locale;

			// A GET route: a page can share its Element-URI with the endpoint its
			// form posts to, and that one is no place to send a visitor
			$newUri = \Nino\Http::findRouteUri( $appData, $request['/nino/http/response']['uri'], $locale, 'GET' );

			// Redirect via the response array - a direct header() call would be
			// overwritten by Http::output()'s own http_response_code() pass.
			// The route key is project-relative, the address a browser is sent
			// to is not: a site served from a directory puts it in front, or
			// the switch lands beside the site (see Http::_projectUri())
			if( $newUri !== null )
				\Nino\Http::redirect( $appData, $request, substr( $newUri, strlen( 'GET:/' ) ), 302 );
		}

		// Apply the locale of the resolved route, if it declares one (eg.
		// config.php's 'GET://rechtliches' => [ ..., 'locale' => 'de_DE' ]).
		//
		// Has to run after Http::response(): the route - and with it its
		// 'locale' - is only merged into the response array there, so
		// comparing response locale against current locale any earlier
		// only ever sees the seeded default, not the route's own choice.
		public static function response( array &$appData, array &$request ): void {

			$locale = $request['/nino/http/response']['locale'] ?? '';

			if( is_string( $locale ) === false || $locale === '' || $locale === \Nino\Locales::getCurrentLocale( $appData ) )
				return;

			// setCurrentLocale() also persists into the session, same as the
			// query switches above - visiting a locale-specific
			// page is a locale choice like any other. It is what the next
			// request on a route with no locale of its own, a form's
			// endpoint or a page that serves every language, is served in; a
			// visitor who only reads such pages carries the session for that
			$request['/nino/http/response']['locale'] = \Nino\Locales::setCurrentLocale( $appData, $locale );
		}

		/**
		 *	The language this request is rendered in: the project's native one
		 *	unless the visitor picked another of the available ones (kept in their
		 *	session) or the route names its own. setCurrentLocale() and
		 *	useLocale() switch it.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	string							A locale id, eg. 'de_DE'
		 */
		public static function getCurrentLocale( array &$appData ): string {
			return $appData['./nino/locales/current'];
		}

		/**
		 *	The project's own language, '/nino/locales/native' in config.php -
		 *	what a visitor who picked none is served.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	string							A locale id, eg. 'de_DE'
		 */
		public static function getNativeLocale( array &$appData ): string {
			return $appData['/nino/locales/native'];
		}

		/**
		 *	The languages the site has, '/nino/locales/available' in config.php,
		 *	in the order it lists them.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array							Locale ids, eg. [ 'de_DE', 'en_US' ]
		 */
		public static function getAvailableLocales( array &$appData ): array {
			return $appData['/nino/locales/available'];
		}

		/**
		 *	Whether a language is one of the site's - the check before a locale id
		 *	from a request becomes a path segment (/text/<locale>.php) or a key.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$locale				A locale id
		 *
		 *	@return 	bool							Whether it is among getAvailableLocales()
		 */
		public static function verifyLocale( array &$appData, string $locale ): bool {

			return in_array( $locale, \Nino\Locales::getAvailableLocales( $appData ) );
		}

		/**
		 *	Every language that has a text file, /text/<locale>.php, in the project:
		 *	the available ones first, in the order config.php lists them, then the
		 *	others by their codes. A language the Language panel made a skeleton of
		 *	and left off is one of the others, and so is one whose file was copied
		 *	or imported in - what is translated there is shown by the Text panel
		 *	before the language is switched on, and a page that lacks a text falls
		 *	back to it as a last resort (see \Nino\Html::getFills()). The name of the
		 *	file has to be a locale id (PATTERN) and the file a file. The directory
		 *	is read once for the request; a write under /text/ drops the answer
		 *	(see \Nino\Filesystem::putFileContent()). The website serves the
		 *	available languages only, verifyLocale() is unchanged by this.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array							Locale ids, eg. [ 'de_DE', 'en_US', 'fr_FR' ]
		 */
		public static function getTextLocales( array &$appData ): array {

			if( isset( $appData[self::TEXT_CACHE] ) === true )
				return $appData[self::TEXT_CACHE];

			$found = [];

			foreach( glob( \Nino\Filesystem::path( $appData, '/text' ). '/*.php' ) ?: [] as $file ) {

				$locale = basename( $file, '.php' );

				if( preg_match( self::PATTERN, $locale ) === 1 && is_file( $file ) === true )
					$found[] = $locale;
			}

			sort( $found );

			$available = array_values( array_intersect( \Nino\Locales::getAvailableLocales( $appData ), $found ) );

			return $appData[self::TEXT_CACHE] = array_merge( $available, array_values( array_diff( $found, $available ) ) );
		}

		/**
		 *	The language the site shows the visitor of this browser: the one they
		 *	picked, kept in their session, where it is one of the available ones,
		 *	else the project's own default - the native language, or the first
		 *	available if that is none - as init() starts every request with.
		 *
		 *	Not getCurrentLocale(), which in a workbench request is the interface
		 *	language the workbench speaks (see \Nino\Admin\Admin::sessionLocale()).
		 *	What draws the site for somebody who is working on it - a preview of
		 *	the site in the workbench - asks this instead.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	string							A locale id, eg. 'de_DE'
		 */
		public static function getVisitorLocale( array &$appData ): string {

			$picked = \Nino\Runtime::getSessionValue( $appData, './nino/locales/current' );

			if( is_string( $picked ) === true && \Nino\Locales::verifyLocale( $appData, $picked ) === true )
				return $picked;

			return self::_default( $appData );
		}

		/**
		 *	The BCP 47 tag of a locale id, what a lang attribute is written in:
		 *	de_DE is de-DE
		 *
		 *	@param		string		$locale				A locale id, eg. 'fr_FR'
		 *
		 *	@return 	string							Its language tag, eg. 'fr-FR'
		 */
		public static function languageTag( string $locale ): string {

			return str_replace( '_', '-', $locale );
		}

		/**
		 *	The language a visitor who picked none is served - init() says why it
		 *	is the native one, and the first available where that is none of them
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	string							A locale id; '' where the project lists none
		 */
		private static function _default( array &$appData ): string {

			$available 	= $appData['/nino/locales/available'] ?? [];
			$default 		= (string) ( $appData['/nino/locales/native'] ?? '' );

			if( in_array( $default, $available, true ) === false )
				$default = (string) ( $available[0] ?? '' );

			return $default;
		}

		/**
		 *	Switch the locale for the rest of this request and remember the
		 *	choice in the visitor's session, so the next request starts in it.
		 *
		 *	For a choice. init()'s own comment says why: a locale nobody
		 *	picked has no business in the session, where it outlives the
		 *	reason it was written. A switch that is nobody's choice - a mail
		 *	rendered in the site's native locale while the visitor's own
		 *	stays theirs - is useLocale() below.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$locale				The wanted locale id
		 *
		 *	@return 	string									The locale now current - the wanted one,
		 *																	or the one before it where that is not available
		 */
		public static function setCurrentLocale( array &$appData, string $locale ): string {

			$verified = \Nino\Locales::verifyLocale( $appData, $locale );
			$locale 	= \Nino\Locales::useLocale( $appData, $locale );

			// Only a locale the project has is a choice: the fallback of a
			// request for one it has not is what the visitor was served
			// anyway, and pinning it would start a session for a query string
			if( $verified === true )
				\Nino\Runtime::setSessionValue( $appData, './nino/locales/current', $locale );

			return $locale;
		}

		/**
		 *	Switch the locale for the rest of this request without
		 *	remembering it - what a render in a locale the visitor did not
		 *	choose needs, and nothing else.
		 *
		 *	\Nino\Form::send() is the caller: the owner's notification goes
		 *	out in the site's native locale whatever language the visitor
		 *	filled the form in. Written through setCurrentLocale(), that
		 *	switch and the switch back both landed in the visitor's session -
		 *	and the one back wrote whatever getCurrentLocale() had answered,
		 *	which for a visitor who never chose anything is the project's
		 *	default. One contact form, and a default nobody picked was pinned
		 *	in their session for as long as it lives: change the project's
		 *	native locale afterwards and they still get the old one, because
		 *	init() reads that session value back and lets it win.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$locale				The wanted locale id
		 *
		 *	@return 	string									The locale now current - the wanted one,
		 *																	or the one before it where that is not available
		 */
		public static function useLocale( array &$appData, string $locale ): string {

			// Verify, if requested locale is available
			$appData['./nino/locales/current'] = ( \Nino\Locales::verifyLocale( $appData, $locale ) === true ) ? $locale : \Nino\Locales::getCurrentLocale( $appData );

			return $appData['./nino/locales/current'];
		}
	}
}
