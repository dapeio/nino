<?php
declare(strict_types=1);
/**
 *	Nino							A compact filesystembased php framework
 *	Admin							The workbench: setup wizard, developer tooling and editorial
 *												work behind one login. This file is the base and nothing
 *												else - the shell (Admin), the panel registry (Panels) and
 *												the recovery secret (Recovery). Every screen is a module
 *												under _admin/Nino/Modules/, or one a runtime module brings
 *												along (see Panels).
 *
 *	@package					Dape/Nino
 *	@author						David Perchermeier <mail@dape.io>
 *	@link							https://github.com/dapeio/nino
 */
namespace Nino\Admin {

	/**
	 *	Nino							A compact filesystembased php framework
	 *	Admin							The workbench's shell: one login for developers and editors
	 *											alike, and what an account sees is what its permissions
	 *											allow. The shell brings no screen of its own. Everything
	 *											on screen is a panel a module brought - the workbench's
	 *											own under _admin/Nino/Modules/ (modules()), a runtime
	 *											module's wherever that module lives (adminPanels()) - and
	 *											the navigation, the panes, the bundles and the text fills
	 *											are rendered from that registry (see Panels). Take the
	 *											modules away and this is a login and an empty rail, which
	 *											is what it is meant to be. The only class _admin/index.php
	 *											calls into: routes, assets and the GET/POST /_admin handling
	 *											are registered here, the panels only fill the response.
	 *
	 *											Until a project exists this same route serves the setup
	 *											wizard instead (see init() and _admin/install/Install.php),
	 *											and _admin/recovery.php is the way back in when the
	 *											accounts themselves are what is broken (see Recovery).
	 *
	 *	@package					Dape/Nino
	 *	@author						David Perchermeier <mail@dape.io>
	 *	@link							https://github.com/dapeio/nino
	 */
	class Admin {

		// The project root the workbench sits in. The registry resolves a
		// panel's assets against it
		public const string ROOT = __DIR__. '/..';

		// What a page of the website must look like to be shown in the follow
		// window (see handleGet()): a path below this site, so no scheme, no
		// host and no '//', which a browser reads as one; not the workbench's
		// own (/_admin and below, or the window would show itself); and
		// nothing that ends an attribute, starts a tag or is a control
		// character. follow.js holds the same rule for the address a message
		// names and the one it remembers
		public const string FOLLOW_PATH = '/^\/(?!\/)(?!_admin(?:[\/?#]|$))[^\s<>"\'\\\\\x00-\x1f\x7f]*$/iD';

		// What the head of the rail names when the project has no name of its
		// own: the product. The setup wizard writes PLACEHOLDER_NAME as the name
		// of a project that was given none (install/library/base/text/global.php),
		// and the shell takes that word for no name at all. The word is copied
		// here and not read from the wizard's file, since a delivery drops the
		// wizard's directory once the project is set up
		public const string PLACEHOLDER_NAME = 'Your Company';
		public const string PRODUCT_NAME = 'Nino';

		// What the search of the workbench holds to (apiFind()): the hits a
		// panel gives for its group, the time a panel has and the time the
		// whole request has, in milliseconds, the shortest query it answers,
		// the words and the bytes of a query it reads
		public const int FIND_MOST = 8;
		public const int FIND_PANEL_MS = 150;
		public const int FIND_TOTAL_MS = 400;
		public const int FIND_MIN = 3;
		public const int FIND_WORDS = 8;
		public const int FIND_BYTES = 200;

		// The marks fold() takes off a character: the combining marks of Unicode's first block
		private const string FOLD_MARKS = '/[\x{0300}-\x{036f}]/u';

		// While a search runs: the moment the panel being asked has to be done by (hrtime, ns) and the work language of the
		// request. Neither is anything outside apiFind(): both are null when it ends, by every way it can end
		private static ?int $_findDeadline = null;
		private static ?string $_findLocale = null;

		/*	The language switchers, the fragments this class renders itself -
			declared once rather than concatenated inside _localePickerHtml().
			Being a property is the point: a project that wants a different
			control replaces the entry rather than the method. Every other
			piece of the shell is a fragment of \Nino\Admin\Panels::$html or
			a line of _admin/templates/ - see AGENTS.md, "Markup belongs in a
			template"	*/
		public static
			$html = [
				// aria-label rather than a <label>: the switcher sits in the
				// rail's settings popover and on the login card, neither of
				// which has room for a visible word beside it - and a select
				// with no name at all is announced as "combo box", which says
				// nothing about what changing it does
				'localepicker'	=> '<select id="admin-localepicker" aria-label="[[/_admin/label/language]]">[[content]]</select>',
				'locale-option'	=> '<option value="?locale=[[locale]]"[[selected]]>[[label]]</option>',
				// The choice of the language content is edited in (see contentLocale()),
				// once at the foot of the rail and once in the account menu,
				// each with its word: the stylesheet shows the one that fits the rail's
				// state, and Nino.admin.workLocale fills both with the same options
				'worklocale-rail'	=> '<div class="nino-admin-worklocale nino-admin-worklocale--rail"><label for="admin-worklocale-rail">[[/_admin/label/worklocale]]</label><select id="admin-worklocale-rail" data-worklocale></select></div>',
				'worklocale-menu'	=> '<div class="nino-admin-worklocale nino-admin-worklocale--menu"><label for="admin-worklocale-menu">[[/_admin/label/worklocale]]</label><select id="admin-worklocale-menu" data-worklocale></select></div>',
			];

		/**
		 *	Bootstrap the admin area: register routes, assets, textfills and
		 *	the response callbacks for every admin route
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	void
		 */
		public static function init( array &$appData ): void {

			// These runtime-only routes are owned by the tool itself and must win
			// over a stale or hand-written config entry at the same uri - a
			// persisted 'GET://_admin' (hand-written through the Config panel,
			// or a webpage entry created before the reserved-uri check existed)
			// would otherwise shadow the whole tool, and leave no ui path back
			// to the route that did it
			$appData['/nino/http/routes']['GET://_admin'] = [
				'uri' 				=> '/_admin',
				'body'				=> '[template /_admin/templates/page-index]',
				'statusCode'	=> 200
			];
			$appData['/nino/http/routes']['POST://_admin'] = [ 'uri' => '/_admin' ];

			// No project yet: the same route serves the setup wizard, which
			// registers its own handlers on it and locks itself out for good
			// with its last step (see isInstalled()). The wizard is a
			// directory a delivery may drop after setup - without it, an
			// uninstalled project gets a notice rather than a login form that
			// has no accounts behind it
			if( self::isInstalled( $appData ) === false ) {

				if( is_file( __DIR__. '/install/Install.php' ) === true ) {
					require_once __DIR__. '/install/Install.php';
					\Nino\Install\Install::init( $appData );
					return;
				}

				$appData['/nino/http/routes']['GET://_admin']['body'] = '[template /_admin/templates/page-locked]';
				return;
			}

			// Both bundles are built from the panel registry, so every panel
			// ships its own script and stylesheet (see panels()) and nothing
			// here has to know which ones exist. What is listed here is the
			// base a panel is written against and nothing a screen owns: the
			// framework's browser half, the design system's behaviour, and
			// the shell script that seeds the namespace every panel file
			// attaches to. html-editor.js is not among them - it is a
			// primitive the panels that want it name in their own assets()
			$styles 	= [ '/_admin/assets/style.css' ];
			$scripts	= [
				'/_nino/Nino.js',
				'/_admin/assets/Nino.admin.js',
				'/_admin/assets/script.js',
			];

			foreach( self::allPanels( $appData ) as $panel )
				foreach( $panel['assets'] as $asset )
					if( str_ends_with( $asset, '.css' ) === true )
						$styles[] = $asset;
					else
						$scripts[] = $asset;

			$appData['/nino/html/assets']['/_admin/.cache/style.css'] = array_values( array_unique( $styles ) );
			$appData['/nino/html/assets']['/_admin/.cache/script.js'] = array_values( array_unique( $scripts ) );
			// The login page is no workbench: the framework and its own
			// shell, with the blocks its two fields are drawn with and
			// without the panels built on them
			$appData['/nino/html/assets']['/_admin/.cache/login.js'] = [
				'/_nino/Nino.js',
				'/_admin/assets/Nino.admin.js',
				'/_admin/assets/login.js',
			];
			// The follow window is no workbench either: no rail, no panels, so
			// the kit its switch is built with and its own script, nothing else
			$appData['/nino/html/assets']['/_admin/.cache/follow.js'] = [
				'/_nino/Nino.js',
				'/_admin/assets/Nino.admin.js',
				'/_admin/assets/follow.js',
			];

			// A GET ?locale=xx (used by the UI-chrome picker) works even
			// logged out, login screen included - unlike the POST
			// admin/locale action Elements/Text's live content-locale
			// switch uses, this needs no guard() at all: GET /_admin is
			// already reachable without a session, so there's nothing to
			// loosen. Persists to ./admin/locale, the interface language -
			// the working language the panels' selects name is another
			// session value (see contentLocale()), and this never writes it
			// is_string(), not a cast: '?locale[]=x' is a query anybody can
			// send, and casting the array it parses to raises "Array to
			// string conversion" - a level the runtime treats as fatal, ie.
			// a 500 on the workbench's own address plus a log line per hit
			// (see \Nino\Form::posted(), which reads a post the same way)
			$queryLocale = is_string( $_GET['locale'] ?? null ) === true ? $_GET['locale'] : '';
			if( $queryLocale !== '' && \Nino\Locales::verifyLocale( $appData, $queryLocale ) === true )
				\Nino\Runtime::setSessionValue( $appData, './admin/locale', $queryLocale );

			// The workbench renders in its own interface language (the session
			// locale) for the rest of this request, and leaves it at that:
			// useLocale() does not persist, and ./nino/locales/current is the
			// visitor's own choice, the public site's - the one a picker on
			// the site made - which the workbench never writes. Before
			// loading the tool's own text fills, which are read per locale
			\Nino\Locales::useLocale( $appData, self::sessionLocale( $appData ) );

			$currentLocale = \Nino\Locales::getCurrentLocale( $appData );
			\Nino\Html::addFills( $appData, self::textFills( $appData, '/_admin/text', $currentLocale ), $currentLocale );

			// A panel's own words join the shell's - the same file shape
			// _admin/text/<locale>.php has, read from wherever the panel
			// says its text lives (see panels()). The shell's own file holds
			// what the shell renders and what every panel may reach for
			// (/_admin/common/*); everything a screen says travels with it
			foreach( self::allPanels( $appData ) as $panel )
				if( $panel['text'] !== '' )
					\Nino\Html::addFills( $appData, self::textFills( $appData, $panel['text'], $currentLocale ), $currentLocale );

			// The language the shell's words are in, which is the interface language
			// where the workbench has words of it and English where it has none - not
			// the website's own lang, which belongs to the website
			\Nino\Html::addFills( $appData, [
				'[[/_admin/localepicker]]'	=> self::_localePickerHtml( $appData, $currentLocale ),
				'[[/_admin/lang]]'					=> \Nino\Locales::languageTag( self::textLocale( $appData, '/_admin/text', $currentLocale ) ),
			], '*' );

			// The workbench's own scripts read their words out of the inline
			// [jstext] block, so the shell says which those are - the block
			// carries what is published to it and nothing else (see
			// \Nino\Modules\Jstext::publish())
			if( class_exists( '\\Nino\\Modules\\Jstext' ) === true )
				\Nino\Modules\Jstext::publish( $appData, [ '/_admin/' ] );

			\Nino\Callbacks::registerCallback( $appData, '/nino/http/response/GET://_admin', 	[ self::class, 'handleGet' ] );
			\Nino\Callbacks::registerCallback( $appData, '/nino/http/response/POST://_admin', [ self::class, 'handlePost' ] );
		}

		/**
		 *	Fill the GET /_admin response: dashboard if logged in, else the login form
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function handleGet( array &$appData, array &$request ): void {

			self::_logLoginOnce( $appData );

			// What a page that outlived its session asks before it does
			// anything else (see Nino.adminUi.api): who is signed in here now,
			// and the token this session holds. Answered before the login
			// form on purpose - a logged-out session has a token too, and the
			// login that follows needs it. Nothing but the account's mail
			// and a token that is no secret from the session it belongs to
			if( isset( $_GET['session'] ) === true ) {
				$request['/nino/http/response']['header']['Cache-Control'] = 'no-store';
				$user = \Nino\Auth::getCurrentUser( $appData );
				\Nino\Http::ok( $request, [
					'user' 	=> $user === false ? '' : (string) ( $user['mail'] ?? '' ),
					'csrf' 	=> \Nino\Csrf::getToken( $appData ),
				] );
				return;
			}

			if( \Nino\Auth::getCurrentUser( $appData ) === false ) {
				// Whoever signs in next - the same account or another - starts on the
				// native language, as the first one did: the choice lasts as long as the sign-in
				\Nino\Runtime::unsetSessionValue( $appData, './admin/content-locale' );
				$request['/nino/http/response']['body'] = '[template /_admin/templates/page-login]';
				return;
			}

			// The window that shows the website and loads it anew after every
			// write of the workbench: /_admin/?follow&uri=<page>, a query of the
			// one address every server setup forwards to the workbench - a path
			// of its own is no file, and a server that forwards what is no file
			// to the site's index.php never reaches the workbench's routes. A
			// screen of its own and no pane of the rail, so no fills of the
			// rail. The frame is at the page uri names, or at the home page
			if( isset( $_GET['follow'] ) === true ) {

				$uri = is_string( $_GET['uri'] ?? null ) === true && preg_match( self::FOLLOW_PATH, $_GET['uri'] ) === 1 ? $_GET['uri'] : '/';

				// The uri goes into an attribute of a template the kernel
				// renders as HTML+: escaped for the attribute, and a '[' written
				// as the entity, which a browser reads back as the character
				// but the fill pass does not take for the start of a shortcode
				// (AGENTS.md, "Rendering and escaping rules")
				\Nino\Html::addFills( $appData, [
					'[[/_admin/follow/uri]]' => str_replace( '[', '&#91;', htmlspecialchars( $uri, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) ),
				], '*' );
				$request['/nino/http/response']['body'] = '[template /_admin/templates/page-follow]';
				return;
			}

			// The limits an image upload runs into, for the browser to check a
			// file against before it is sent (see Nino.adminUi.limits())
			$limits = \Nino\Images::limits();

			// The two facts the shell asks how much to ask by (see
			// Nino.admin.mode): the project's mode - one of the two, whatever
			// else a hand-edited config.php holds - and whether the site shows
			// its maintenance page, which is what makes a change that visitors
			// see safe to make
			$mode = ( $appData['/nino/mode'] ?? '' ) === 'development' ? 'development' : 'production';

			// The languages content can be edited in, and the one it is edited in now:
			// what the script of the shell (Nino.admin.workLocale) starts from
			$workLocales = self::workLocales( $appData );

			// Only the panels this account may use are rendered at all - the
			// permission checks in every action stay authoritative, this keeps
			// the navigation honest and the page free of predictable 403s
			\Nino\Html::addFills( $appData, [
				'[[/_admin/worklocale/current]]'	=> self::contentLocale( $appData ),
				'[[/_admin/worklocale/native]]'		=> \Nino\Locales::getNativeLocale( $appData ),
				'[[/_admin/worklocale/locales]]'	=> str_replace( '[', '&#91;', htmlspecialchars( json_encode( $workLocales, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ?: '[]', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) ),
				'[[/_admin/project/name]]'				=> self::_projectName( $appData ),
				'[[/_admin/user/initial]]'				=> self::_userInitial( $appData ),
				'[[/_admin/worklocale/rail]]'			=> count( $workLocales ) > 1 ? self::$html['worklocale-rail'] : '',
				'[[/_admin/worklocale/menu]]'			=> count( $workLocales ) > 1 ? self::$html['worklocale-menu'] : '',
				'[[/_admin/nav]]'						=> self::navHtml( $appData ),
				'[[/_admin/panes]]'					=> self::panesHtml( $appData ),
				'[[/_admin/upload/bytes]]'	=> (string) $limits['bytes'],
				'[[/_admin/upload/pixels]]'	=> (string) $limits['pixels'],
				'[[/_admin/mode]]'					=> $mode,
				'[[/_admin/maintenance]]'		=> ( $appData['/nino/maintenance/status'] ?? false ) === true ? '1' : '0',
			], '*' );
		}

		/**
		 *	The navigation for the current account - see Panels::navHtml()
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	string
		 */
		public static function navHtml( array &$appData ): string {

			return Panels::navHtml( self::visiblePanels( $appData ) );
		}

		/**
		 *	The content panes for the current account - see Panels::panesHtml() -
		 *	with the template of a panel that has one drawn: the panes are the value
		 *	of a fill, and the value of a fill is put into the page as it is and read
		 *	by nobody, so the calls in it are drawn here, where it is made. What
		 *	Panels::panesHtml() writes is the shell's own markup, the words of a
		 *	panel as fills and the literal ones with their brackets as entities
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	string
		 */
		public static function panesHtml( array &$appData ): string {

			// Drawn here, in the init of the workbench, which runs before the request fills (\Nino\request(), the fills of the
			// uri and the language) are added: a call in a panel template sees the fills of the site and of the text files in its
			// arguments, not those of the request. The shell is a fill whose value is made once, and nothing between the
			// response round and the page offers a place to draw it later without making the fill a callback

			return \Nino\Html::renderSource( $appData, Panels::panesHtml( self::visiblePanels( $appData ) ) );
		}

		/**
		 *	The panels the current account holds the permission for - a
		 *	panel without perm() is everyone's
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										Same shape as panels(), filtered
		 */
		public static function visiblePanels( array &$appData ): array {

			$allowed = static fn( array $panel ): bool => self::mayUse( $appData, $panel );
			$visible = [];

			foreach( self::panels( $appData ) as $uri => $panel ) {

				// A tab is its own screen with its own permission: the pane
				// shows the tabs the account holds, and stays in the rail as
				// long as one of them - or the panel's own screen - is
				$panel['own']		= $allowed( $panel );
				$panel['tabs']	= array_filter( $panel['tabs'], $allowed );

				if( $panel['own'] === true || $panel['tabs'] !== [] )
					$visible[$uri] = $panel;
			}

			return $visible;
		}

		/**
		 *	Every panel and every tab of the registry as one flat list, in
		 *	navigation order with a panel's tabs right after it - for the
		 *	callers that care about screens rather than the rail: the action
		 *	map, the bundles, the fills, the dashboard tiles, the permission
		 *	lists
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										[ uri => entry ], see panels()
		 */
		public static function allPanels( array &$appData ): array {

			$all = [];

			foreach( self::panels( $appData ) as $uri => $panel ) {
				$all[$uri] = $panel;
				foreach( $panel['tabs'] as $tabUri => $tab )
					$all[$tabUri] = $tab;
			}

			return $all;
		}

		/**
		 *	Whether this project has been set up: the wizard's last step
		 *	writes the recovery secret and a marker, and either alone keeps
		 *	the wizard shut - losing one file must not hand it back to
		 *	whoever asks for it on a live site
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	bool
		 */
		public static function isInstalled( array &$appData ): bool {

			if( ( $appData['/nino/install/completed'] ?? false ) === true )
				return true;

			return Recovery::hash( $appData ) !== null;
		}

		// Where the workbench's own modules live - one directory per screen,
		// the same shape a runtime module has under _nino/ or app/ (see
		// modules(), and the autoloader at the bottom of _nino/Nino.php)
		public const string MODULES = __DIR__. '/Nino/Modules';

		/**
		 *	The workbench's own panels: one per module directory under
		 *	_admin/Nino/Modules/, read off the disk rather than a list kept
		 *	here. The shell is the base and brings no screen of its own -
		 *	every one of them is a module that can be added, updated or
		 *	deleted on its own, and a workbench without the directory is a
		 *	login and an empty rail rather than a broken one.
		 *
		 *	A module's screen is <Name>/Admin/Admin.php, the class
		 *	\Nino\Modules\<Name>\Admin - the same file the autoloader
		 *	resolves, so nothing here has to require anything. Its tabs are
		 *	its own business (see tabs() in the panel contract), and the
		 *	order of this list is irrelevant: each panel's nav() says where
		 *	it sits.
		 *
		 *	@return 	array										Class names, alphabetically by module
		 */
		public static function modules(): array {

			// Read once per process, not once per caller: self::MODULES is a
			// fixed directory inside the tool, and nothing installs into it at
			// runtime - a feature's panel arrives through adminPanels() (see
			// collect()), not by appearing here. panels() asks four times in a
			// single GET, and each asking was a glob
			static $cached = null;

			if( $cached !== null )
				return $cached;

			$classes = [];

			foreach( glob( self::MODULES. '/*/Admin/Admin.php' ) ?: [] as $file ) {

				$name = basename( dirname( dirname( $file ) ) );

				// A class name segment, as a feature's directory is (see
				// Features::DIRECTORY_PATTERN). Written the way ::class writes
				// it - no leading separator - so a core panel and a
				// module-contributed one compare equal
				if( preg_match( \Nino\Features::DIRECTORY_PATTERN, $name ) === 1 )
					$classes[] = 'Nino\\Modules\\'. $name. '\\Admin';
			}

			$cached = $classes;

			return $classes;
		}

		/**
		 *	Every panel on offer, in navigation order - the one place the
		 *	shell reads. The workbench's own modules come first (see
		 *	modules()), then every panel a runtime module contributes by
		 *	answering adminPanels() with a class name, so a runtime module
		 *	can add a screen but never take one over - the screens of the
		 *	kernel's own modules (Navigations, Submissions, Maintenance)
		 *	included, wherever the module list has them (see
		 *	Panels::collect()). A panel is a class
		 *	with actions() and nav(), and optionally perm(), panes(), template(),
		 *	layout(), head(), icon(), tab(), tabs(), assets(), text(), summary(),
		 *	log(), scopes() and find() (see Panels, and docs/recipes/admin-panel.md, "The
		 *	panel contract").
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										[ uri => entry ], see Panels::collect()
		 */
		public static function panels( array &$appData ): array {

			return Panels::collect( $appData, self::modules(), 'adminPanels' );
		}

		/**
		 *	Every action every panel dispatches. The shell's own action comes
		 *	first, then those of the tool's own panels - the classes modules()
		 *	lists - and their tabs, then those of the panels a module brought
		 *	through adminPanels(), each with +=, so the first claim
		 *	of a name stands: a module can add an action but never take over
		 *	a core one by reusing its name, however far ahead of the core
		 *	panel its weight puts its own in the rail. Between two module
		 *	panels the registry's order decides
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										[ 'panel/action' => [ class, method ] ]
		 */
		public static function actions( array &$appData ): array {

			$actions = [ 'admin/locale' => [ Admin::class, 'apiSetLocale' ], 'admin/manual' => [ Admin::class, 'apiManual' ], 'admin/find' => [ Admin::class, 'apiFind' ] ];
			$panels	 = self::allPanels( $appData );
			$core		 = array_filter( $panels, static fn( array $panel ): bool => $panel['core'] === true );

			// A union keeps the order of its left side and appends what only
			// the right side holds: the core panels, then the others as they come
			foreach( $core + $panels as $panel )
				$actions += $panel['class']::actions();

			return $actions;
		}

		/**
		 *	Record a successful login to the activity log, the first time
		 *	the now-authenticated session touches the workbench.
		 *
		 *	Not hooked directly into Auth's login (the obvious-seeming
		 *	approach) because that goes through the kernel's generic
		 *	/.nino/auth/login uri, which - unlike GET/POST /_admin - isn't
		 *	guaranteed to be routed through _admin/index.php at all: a
		 *	typical webserver config maps /_admin/* to _admin/index.php via
		 *	its own directory/file, but /.nino/auth/login matches no real
		 *	file under _admin/ and falls through to the site's root
		 *	index.php instead, which never calls Admin::init() and so never
		 *	registers any workbench callback. Piggybacking on guard()/
		 *	handleGet() instead sidesteps that entirely, since the workbench's own
		 *	bootstrap is guaranteed to run for every real GET/POST /_admin
		 *	request regardless of which uri physically carried the login.
		 *
		 *	The "loginLoggedFor" session marker is cleared as soon as
		 *	there's no current user, so a logout followed by a fresh login
		 *	(same or different user, same browser session) is always logged
		 *	again, not just the first login of the session
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	void
		 */
		private static function _logLoginOnce( array &$appData ): void {

			$user = \Nino\Auth::getCurrentUser( $appData );

			if( $user === false ) {
				\Nino\Runtime::unsetSessionValue( $appData, './admin/loginLoggedFor' );
				return;
			}

			if( \Nino\Runtime::getSessionValue( $appData, './admin/loginLoggedFor', '' ) === $user['mail'] )
				return;

			\Nino\Runtime::setSessionValue( $appData, './admin/loginLoggedFor', $user['mail'] );

			self::record( $appData, $user['mail'], 'Login' );
		}

		/**
		 *	Fill the POST /_admin response. Every admin api request goes
		 *	through this single route and is dispatched by $_POST['action'],
		 *	so the frontend never depends on the webserver routing anything
		 *	beyond the one already-required /_admin uri.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function handlePost( array &$appData, array &$request ): void {

			// Respect a rejection from an earlier global callback (eg. Csrf) -
			// and say what it was, because the csrf guard answers a bare 403
			// and a page that outlived its session reads that as "not allowed"
			if( $request['/nino/http/response']['statusCode'] !== 200 ) {
				if( \Nino\Csrf::blocked( $request ) === true )
					self::failBlocked( $request );
				return;
			}

			$actions = self::actions( $appData );
			// A non-string action is no action. Left as posted, the isset()
			// below is "Illegal offset type in isset" for 'action[]=x' - a
			// TypeError, so a 500 where the answer is the 404 two lines down
			$action	 = is_string( $_POST['action'] ?? null ) === true ? $_POST['action'] : '';

			if( isset( $actions[$action] ) === false ) {
				\Nino\Http::fail( $request, 404, 'unknown action' );
				return;
			}

			[ $class, $method ] = $actions[$action];

			// A page of the site hands its token to every visitor, so the token
			// says nothing about who sends the request: an account is required
			// before any action is called. What that account may do is the
			// action's to say (guardPerm()). The refusal is announced like any
			// other answer of an action, for a listener that counts them
			if( self::_requireSession( $appData, $request ) === false ) {
				self::_announce( $appData, $class, $action, $request );
				return;
			}

			// call_user_func() can't pass $appData/$request by reference, so dispatch via a
			// dynamic static call instead - same pattern as Callbacks::doCallbacks()
			$class::{$method}( $appData, $request );

			// Deliberately not a listener on the event below: an audit line that
			// can be lost by not registering a callback is not an audit line.
			// The log is the tool's own guarantee, the event is for modules
			if( $request['/nino/http/response']['statusCode'] === 200 )
				self::_logAction( $appData, $class, $action );

			self::_announce( $appData, $class, $action, $request );
		}

		/**
		 *	Answer a request the csrf guard refused: with a token that is no
		 *	longer this session's (code 'csrf', the page then asks for the
		 *	current one and sends the request again - see Nino.adminUi.api, and
		 *	Nino.install.apiCall() for the setup wizard, which is answered the same),
		 *	or with a body that never arrived at all. php drops the whole
		 *	body of a post above post_max_size, token included, so such a
		 *	request is refused for a missing token while the cause is its
		 *	size - and no retry changes that
		 *
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function failBlocked( array &$request ): void {

			\Nino\Auth::deny( $request, \Nino\Auth::blockedRefusal( $request ) );
		}

		/**
		 *	Tell whoever is listening that a panel action ran - the workbench's
		 *	one reaction point, and the counterpart to the declarations a panel
		 *	makes through \Nino\Admin\Panels.
		 *
		 *	The registry says what a module *is* in the workbench; this says what
		 *	just *happened* in it. Without it a module could only ever observe
		 *	the panel it owns itself: an audit or notification module, one that
		 *	reacts to another panel's save, or one that needs to drop a cache
		 *	after any change at all had nowhere to attach. '/nino/admin/restore'
		 *	was the same need, solved once for one case.
		 *
		 *	Notification only, and after the fact by construction: the action has
		 *	already run and written its response, so a listener can act on what
		 *	happened but cannot change or refuse it. Refusing is guardPerm()'s
		 *	job and stays there.
		 *
		 *	Fires for a failed action too, with its status - a listener watching
		 *	for repeated 403s wants exactly the ones the log leaves out. It does
		 *	not fire for an action no panel registered: nothing ran.
		 *
		 *	What changed to the *content* is not this event's business - the
		 *	kernel says that itself, per element ('/nino/elements/committed'),
		 *	per account ('/nino/auth/user/...'). This one says who did what in
		 *	the tool.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$class				The panel class that handled the action
		 *	@param		string		$action				The dispatched action name (eg. "elements/save")
		 *	@param		array 		$request			The request, already answered
		 *
		 *	@return 	void
		 */
		private static function _announce( array &$appData, string $class, string $action, array $request ): void {

			$user = \Nino\Auth::getCurrentUser( $appData );

			// The posted payload without the secrets in it: a password of the
			// Users panel, the one an account confirms with, the recovery
			// password the Recovery tab changes. A listener sees that one was
			// sent - the key stays - and never which
			$data = self::postData();
			foreach( [ 'pw', 'current', 'currentPassword' ] as $secret )
				if( array_key_exists( $secret, $data ) === true )
					$data[$secret] = '';

			// ...and what a person typed into the search of the workbench:
			// nothing may keep the words somebody looked for (see apiFind())
			if( $action === 'admin/find' && array_key_exists( 'q', $data ) === true )
				$data['q'] = '';

			// ...and a feature's secret setting, which travels under the name
			// its manifest gives it, inside the fields of features/settings:
			// the ones its manifest types 'secret' come out blank the same way
			if( $action === 'features/settings' && is_string( $data['key'] ?? null ) === true && is_array( $data['fields'] ?? null ) === true )
				foreach( ( \Nino\Features::get( $appData, $data['key'] )['settings'] ?? [] ) as $name => $schema )
					if( ( $schema['type'] ?? '' ) === 'secret' && array_key_exists( $name, $data['fields'] ) === true )
						$data['fields'][$name] = '';

			// A plain description rather than the request itself: handed the
			// response by reference, a listener could rewrite an answer the
			// panel has already given, which is a veto through the back door
			$event = [
				'action' 	=> $action,
				'panel' 	=> $class,
				'status' 	=> (int) ( $request['/nino/http/response']['statusCode'] ?? 0 ),
				'user' 		=> ( $user !== false ) ? (string) $user['mail'] : '',
				'data' 		=> $data,
			];

			\Nino\Callbacks::doCallbacks( $appData, '/nino/admin/action', $event );
		}

		/**
		 *	Describe one mutating action for the activity log, and record
		 *	it - a no-op for actions that only read data (eg. elements/list,
		 *	users/list), since those aren't meaningful audit events
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$class				The panel class that handled the action
		 *	@param		string		$action				The dispatched action name (eg. "elements/save")
		 *
		 *	@return 	void
		 */
		private static function _logAction( array &$appData, string $class, string $action ): void {

			// The panel that handled the action phrases the line itself - its
			// log() answers '' for a read, and a panel without one logs nothing
			if( method_exists( $class, 'log' ) === false )
				return;

			$message = (string) $class::log( $action, self::postData() );

			if( $message === '' )
				return;

			$user = \Nino\Auth::getCurrentUser( $appData );

			if( $user !== false )
				self::record( $appData, $user['mail'], $message );
		}

		/**
		 *	Hand one line to the activity log, if this installation has one.
		 *
		 *	The log is a module like every other screen
		 *	(_admin/Nino/Modules/Logs) and a delivery may drop it, so the
		 *	shell asks rather than assumes: without it the workbench keeps
		 *	working and records nothing. class_exists() is what asks - it
		 *	runs the autoloader, so a present module answers true without
		 *	anything here naming a file. The line is cleaned by
		 *	\Nino\Activity::write() whoever writes it: one line, the
		 *	three fields kept, 300 characters for the message and 254 for the
		 *	actor, nothing written for a field that is not valid UTF-8 or is
		 *	empty.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$actor				Who did it - an account's mail address
		 *	@param		string		$message			The line, already phrased
		 *
		 *	@return 	void
		 */
		public static function record( array &$appData, string $actor, string $message ): void {

			if( class_exists( '\\Nino\\Modules\\Logs\\Admin' ) === true )
				\Nino\Modules\Logs\Admin::record( $appData, $actor, $message );
		}

		/**
		 *	Require a signed-in account: the answer guard() gives, 401 with the
		 *	code 'session', and the one handlePost() gives before it hands an
		 *	action on. A locked or deactivated account, a session that has
		 *	ended or been revoked has no current user, so it is refused here
		 *	the way no session is
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	bool										If an account is signed in
		 */
		private static function _requireSession( array &$appData, array &$request ): bool {

			self::_logLoginOnce( $appData );

			// The code is what tells a session that ended from a refusal of
			// somebody who is still signed in (see Nino.adminUi.api) - 401 alone
			// does not, the Users panel answers one for a wrong password
			if( \Nino\Auth::getCurrentUser( $appData ) === false ) {
				\Nino\Auth::deny( $request, \Nino\Auth::sessionRefusal() );
				return false;
			}

			return true;
		}

		/**
		 *	Require an authenticated admin user and a request not already
		 *	rejected by an earlier global callback (eg. Csrf). Shared by every
		 *	domain class (Elements, Text, ...) that fills a POST /_admin response.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	bool										If the request may proceed
		 */
		public static function guard( array &$appData, array &$request ): bool {

			if( $request['/nino/http/response']['statusCode'] !== 200 )
				return false;

			if( self::_requireSession( $appData, $request ) === false )
				return false;

			// Same as the activity log: the daily backup belongs to the
			// Backups module, and a workbench delivered without it simply
			// takes none (see record())
			if( class_exists( '\\Nino\\Modules\\Backups' ) === true )
				\Nino\Modules\Backups::maybeRun( $appData );

			self::_baseTexts( $appData );

			return true;
		}

		/**
		 *	The words of the base unit, for a site that exists: once for every kernel
		 *	version - '/nino/install/texts' in config.php holds the version it last
		 *	ran for, and is absent on a site that was set up before it, so the first
		 *	login after an update runs it - the unit's text/global.php and
		 *	text/<locale>.php are merged into the project's text files for every
		 *	language the site serves, add-only: a key the project has stays as it
		 *	is, and a language the unit has no words of gets its keys empty (see
		 *	\Nino\Features::applyUnitTexts()). Texts only, no template, no file and no
		 *	route of the unit, so that an update brings the words a new version of a
		 *	template reads without touching the templates a project has made its
		 *	own. The activity log says how many keys were new where any were, and the
		 *	page cache is dropped then (\Nino\Modules\Cache::_invalidate()). A site
		 *	that was just set up runs it too, and adds nothing. The wizard's library
		 *	is a directory a delivery may drop after the setup: without it there is
		 *	nothing to add, and a file that could not be written is tried again with
		 *	the next request
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	void
		 */
		private static function _baseTexts( array &$appData ): void {

			$unit = __DIR__. '/install/library/base';

			if( ( $appData['/nino/install/texts'] ?? '' ) === \Nino\VERSION || is_dir( $unit ) === false )
				return;

			$added = \Nino\Features::applyUnitTexts( $appData, $unit, \Nino\Locales::getAvailableLocales( $appData ), false );

			// The pages the cache holds were drawn with the words before the merge, and the cache drops itself only after a post
			// below /_admin that answered 200: this guard also runs for a feature's endpoint outside /_admin and for an action
			// that refuses after it. Dropped before the version is recorded, so that a request that ends between the two runs
			// the merge and the drop once more. A failed write (a path, not a count) may follow files that were written, and
			// drops as well; a merge that added no key wrote what the files held
			if( $added !== 0 )
				\Nino\Modules\Cache::_invalidate( $appData );

			if( is_int( $added ) === false )
				return;

			$appData['/nino/install/texts'] = \Nino\VERSION;
			\Nino\AppData::writeContentData( $appData, [ '/nino/install/texts' ] );

			$user = \Nino\Auth::getCurrentUser( $appData );

			if( $added > 0 && $user !== false )
				self::record( $appData, $user['mail'], 'Add Base Texts '. $added );
		}

		/**
		 *	Same as guard(), plus a specific permission - the check every
		 *	domain class (Elements, Text, ...) other than Users/Dashboard/
		 *	locale uses, now that access can be tailored per competency
		 *	instead of "any logged-in user may do anything". Users keeps its
		 *	own bespoke self-or-manage rule (see Users::authorize()) since
		 *	"edit your own account" never depends on a permission; Dashboard
		 *	and admin/locale stay guard()-only since they're not module-
		 *	specific actions.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *	@param		string		$perm					Required permission (eg. Elements::MANAGE_PERM)
		 *
		 *	@return 	bool										If the request may proceed
		 */
		public static function guardPerm( array &$appData, array &$request, string $perm ): bool {

			if( self::guard( $appData, $request ) === false )
				return false;

			if( self::permitted( $appData, $perm ) === false ) {
				\Nino\Http::fail( $request, 403, 'not allowed', 'not_allowed' );
				return false;
			}

			return true;
		}

		/**
		 *	Whether the current account may use a panel or a tab of the registry:
		 *	no perm() is everyone's and a perm() is checked with checkPermission().
		 *	A tab with a scope() has a second way in, the rule the Roles tab uses
		 *	for an area: the account holds the door - the perm() of the panel the
		 *	tab sits on - and nobody described it in detail for the scope's area
		 *	(see isScoped()). An account without the tab's right and without the
		 *	door gets nothing, and one that was described in the area keeps what
		 *	it was given. The one place the shell, the dashboard tiles and
		 *	guardPerm() ask a screen's right. The rule is mayUseWith()'s, asked of the
		 *	permissions of the account
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$panel				A registry entry, see Panels::collect()
		 *
		 *	@return 	bool
		 */
		public static function mayUse( array &$appData, array $panel ): bool {

			return self::mayUseWith( $appData, self::_held( $appData ), $panel );
		}

		/**
		 *	Whether a set of permissions may use a panel or a tab of the registry: the rule of mayUse(), asked
		 *	of a list - the permissions a role holds, say - and not of the signed-in account, so the two cannot
		 *	differ. A permission holds as \Nino\Auth::holds() says (a '/*' of any ancestor); the door of a tab
		 *	with a scope() opens it for a list that holds the door and does not describe the scope's area
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$perms				Permission strings
		 *	@param		array 		$panel				A registry entry, see Panels::collect()
		 *
		 *	@return 	bool
		 */
		public static function mayUseWith( array &$appData, array $perms, array $panel ): bool {

			if( $panel['perm'] === '' )
				return true;

			if( \Nino\Auth::holds( $perms, $panel['perm'] ) === true )
				return true;

			$scope = (string) ( $panel['scope'] ?? '' );
			$door	 = (string) ( $panel['door'] ?? '' );

			return $scope !== '' && $door !== ''
				&& \Nino\Auth::holds( $perms, $door ) === true
				&& self::isDescribed( $perms, $scope ) === false
				&& self::_soleScope( $appData, $panel ) === true;
		}

		/**
		 *	The permissions the signed-in account holds, its own and its role's (\Nino\Auth::permissions()); none
		 *	for a visitor who is not signed in
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array
		 */
		private static function _held( array &$appData ): array {

			$user = \Nino\Auth::getCurrentUser( $appData );

			return $user === false ? [] : \Nino\Auth::permissions( $appData, $user );
		}

		/**
		 *	Whether the scope() of a tab is the only claim on its perm(): every
		 *	screen of the registry that names the same permission is a tab of the
		 *	same panel with the same scope() (which a tab holds only where its
		 *	permission lies in it, see collect()). An
		 *	action asks for a permission, not for a tab, so a permission another
		 *	panel, another area or a screen without a scope() also names is
		 *	never loosened by one tab's scope()
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$panel				A registry entry with a scope
		 *
		 *	@return 	bool
		 */
		private static function _soleScope( array &$appData, array $panel ): bool {

			foreach( self::allPanels( $appData ) as $other )
				if( $other['perm'] === $panel['perm']
					&& ( (string) ( $other['scope'] ?? '' ) !== (string) $panel['scope'] || $other['parent'] !== $panel['parent'] ) )
					return false;

			return true;
		}

		/**
		 *	Whether the current account holds a permission as an action of the
		 *	registry's screens asks for it: the way guardPerm() checks it. The
		 *	screen that names it answers with its own rule (see mayUse()), so what
		 *	the rail shows and what the action allows are one answer; a
		 *	permission no screen names is a plain checkPermission(). So a string
		 *	that a tab with a scope() names as its perm() is checked with the rule of
		 *	that tab, the door without a description included: a fine right is
		 *	checked behind the door of its own, or with scoped(). The rule is
		 *	permittedWith()'s, asked of the permissions of the account
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$perm					The permission an action asks for
		 *
		 *	@return 	bool
		 */
		public static function permitted( array &$appData, string $perm ): bool {

			return self::permittedWith( $appData, self::_held( $appData ), $perm );
		}

		/**
		 *	Whether a set of permissions holds a permission as an action of the registry's screens asks for
		 *	it: the rule of permitted(), asked of a list - the permissions a role holds, say - and not of
		 *	the signed-in account. The screen that names the permission answers with its own rule
		 *	(mayUseWith()); a permission no screen names is a plain \Nino\Auth::holds()
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$perms				Permission strings
		 *	@param		string		$perm					The permission an action asks for
		 *
		 *	@return 	bool
		 */
		public static function permittedWith( array &$appData, array $perms, string $perm ): bool {

			foreach( $perm === '' ? [] : self::allPanels( $appData ) as $panel )
				if( $panel['perm'] === $perm )
					return self::mayUseWith( $appData, $perms, $panel );

			return \Nino\Auth::holds( $perms, $perm ) === true;
		}

		/**
		 *	Scoped permissions, the finer half of the permission model: \Nino\Auth::scoped(), where the
		 *	rule and its reasons are written
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$prefix				The panel's scope, with its slash (eg. '/_admin/elements/')
		 *	@param		string		$perm					The specific permission the action needs
		 *
		 *	@return 	bool										Whether this account may do it
		 */
		public static function scoped( array &$appData, string $prefix, string $perm ): bool {

			return \Nino\Auth::scoped( $appData, $prefix, $perm );
		}

		/**
		 *	Whether this account is described in detail for a panel: \Nino\Auth::isScoped()
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$prefix				The panel's scope, with its slash
		 *
		 *	@return 	bool
		 */
		public static function isScoped( array &$appData, string $prefix ): bool {

			return \Nino\Auth::isScoped( $appData, $prefix );
		}

		/**
		 *	Whether a list of permissions describes a panel in detail: \Nino\Auth::isDescribed()
		 *
		 *	@param		array 		$perms				Permission strings
		 *	@param		string		$prefix				The panel's scope, with its slash
		 *
		 *	@return 	bool
		 */
		public static function isDescribed( array $perms, string $prefix ): bool {

			return \Nino\Auth::isDescribed( $perms, $prefix );
		}

		/**
		 *	The language the workbench speaks in this session - the interface
		 *	language, which the rail's picker and the login page's choose
		 *	(?locale=xx) and nothing else does. What the text fills and the
		 *	chrome are rendered in, and what a panel names a page or a feature
		 *	in. Falls back to the site's native locale if nothing has been
		 *	chosen yet, or the stored one is no longer available (eg. removed
		 *	from config since). The language a panel edits is contentLocale().
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	string
		 */
		public static function sessionLocale( array &$appData ): string {

			$locale = \Nino\Runtime::getSessionValue( $appData, './admin/locale', '' );

			if( $locale === '' || \Nino\Locales::verifyLocale( $appData, $locale ) === false )
				return \Nino\Locales::getNativeLocale( $appData );

			return $locale;
		}

		/**
		 *	The working language of this session - the language content is edited
		 *	in: the translation Elements and Text (the Keys tab too) open on, and
		 *	the one Routes names its pages in where they have a name in it. It is
		 *	chosen once for the whole workbench, in the account area of the rail
		 *	(Nino.admin.workLocale, POST admin/locale), so opening the next form - in
		 *	this or another panel - starts on it instead of always resetting to
		 *	whichever locale happens to come first. Its own session value, apart from
		 *	the interface language (sessionLocale()) and from the visitor's
		 *	locale, which the workbench never writes. Falls back to the site's
		 *	native locale if nothing has been chosen yet, or the stored one is
		 *	neither a language of the site nor one that has a text file.
		 *
		 *	It may be a language that is switched off: the Text panel and the Keys
		 *	tab offer those, so that a language is translated before the website
		 *	serves it (see \Nino\Locales::getTextLocales()). A panel that offers
		 *	the languages of the site only - Elements, Routes - asks for $activeOnly,
		 *	and a working language that is switched off is none for it.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		bool			$activeOnly		Whether a language the site does not serve counts as none
		 *
		 *	@return 	string
		 */
		public static function contentLocale( array &$appData, bool $activeOnly = false ): string {

			$locale = \Nino\Runtime::getSessionValue( $appData, './admin/content-locale', '' );

			if( $locale === '' || ( \Nino\Locales::verifyLocale( $appData, $locale ) === false && ( $activeOnly === true || in_array( $locale, \Nino\Locales::getTextLocales( $appData ), true ) === false ) ) )
				return \Nino\Locales::getNativeLocale( $appData );

			return $locale;
		}

		/**
		 *	The languages content can be edited in, for the choice in the rail: the
		 *	ones textLocales() names, each with the name the project gives it - the
		 *	fill /_nino/locale/<code>/name, which the site's own picker shows - or,
		 *	where it has none, the language's own name (\Nino\Locales::ENDONYMS) or
		 *	the code. The form a name is written in is the script's
		 *	(Nino.adminUi.localeName())
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										[ { locale, name, active } ]
		 */
		public static function workLocales( array &$appData ): array {

			$locales = [];

			foreach( self::textLocales( $appData ) as $entry ) {

				$name = \Nino\Html::renderTextfill( $appData, '/_nino/locale/'. $entry['locale']. '/name' );

				$locales[] = [
					'locale'	=> $entry['locale'],
					'name'		=> $name !== '' ? $name : ( \Nino\Locales::ENDONYMS[$entry['locale']] ?? $entry['locale'] ),
					'active'	=> $entry['active'],
				];
			}

			return $locales;
		}

		/**
		 *	The languages the Text panel and the Text Keys tab offer to work in:
		 *	every one that has a text file, each with whether the website serves it.
		 *	A language that is switched off is translated here before it is
		 *	switched on
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										[ { locale, active } ], the languages of the site first in its order
		 */
		public static function textLocales( array &$appData ): array {

			$locales = [];

			foreach( \Nino\Locales::getTextLocales( $appData ) as $locale )
				$locales[] = [ 'locale' => $locale, 'active' => \Nino\Locales::verifyLocale( $appData, $locale ) ];

			return $locales;
		}

		/**
		 *	Build the [[/_admin/localepicker]] fill: a <select> (stays
		 *	compact regardless of how many locales are configured, unlike a
		 *	row of links) with one <option> per available locale (label via
		 *	the same [[/_nino/locale/xx/name]] fills the public site's
		 *	[localepicker] shortcode uses), the current one pre-selected.
		 *	Options carry a real ?locale=xx value - login.js/script.js just
		 *	navigate to it on change, no fetch/POST involved. init()'s query
		 *	handling picks that GET up identically on the login screen (no
		 *	session yet) and the dashboard. Locale codes/labels are
		 *	developer-controlled config, not user input - no escaping
		 *	needed, same as [localepicker] itself.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string 		$currentLocale
		 *
		 *	@return 	string
		 */
		private static function _localePickerHtml( array &$appData, string $currentLocale ): string {

			$options = '';

			foreach( \Nino\Locales::getAvailableLocales( $appData ) as $locale ) {

				// The name of a language is the project's to give, and the fill
				// that carries it is written by the setup wizard for each language
				// it installs and by the Language panel for one it adds later - in
				// the language's own tongue where \Nino\Locales::ENDONYMS knows it,
				// else as the code. A project that was put together by hand has
				// none. Without the fallback every such option renders empty,
				// which is a language switcher with nothing readable in it
				$label = \Nino\Html::renderTextfill( $appData, '/_nino/locale/'. $locale. '/name' );

				// The name is editor content - the Text panel writes that key -
				// and this markup is built before the fill and shortcode pass
				// runs over the shell, so a '[' in it would be read as syntax
				// afterwards. Escaped for the text it is, brackets included, the
				// same two steps Panels::label() takes for a nav label. Not
				// label() itself: that reads a leading '/' as a fill key, and a
				// language may well be named one
				$safeLabel = str_replace( [ '[', ']' ], [ '&#91;', '&#93;' ],
					htmlspecialchars( $label !== '' ? $label : $locale, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8' ) );

				$options .= str_replace(
					[ '[[locale]]', '[[selected]]', '[[label]]' ],
					[ $locale, ( $locale === $currentLocale ? ' selected' : '' ), $safeLabel ],
					self::$html['locale-option']
				);
			}

			return str_replace( '[[content]]', $options, self::$html['localepicker'] );
		}

		/**
		 *	The name the head of the rail gives the project: the name of the company
		 *	in the language the workbench speaks, the text the title of the page
		 *	takes as well. A project with no name - or with the word the setup wizard
		 *	writes for none (PLACEHOLDER_NAME) - is called by the product's name.
		 *
		 *	The text is kept without tags and with its quotes as entities (see
		 *	\Nino\Text::saveBatch()), so it is read as text first and escaped once,
		 *	for the place it stands in, as every other fill of the shell is
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	string										Escaped for text and for an attribute, with its '[' as an entity
		 */
		private static function _projectName( array &$appData ): string {

			$name = \Nino\Html::getFills( $appData )['[[/project/company/general/name]]'] ?? '';
			$name = is_string( $name ) === true ? trim( html_entity_decode( $name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) : '';

			if( $name === '' || $name === self::PLACEHOLDER_NAME )
				$name = self::PRODUCT_NAME;

			return str_replace( '[', '&#91;', htmlspecialchars( $name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) );
		}

		/**
		 *	The first character of the mail address of the account that is signed
		 *	in, in capitals: what the round of the account's button says
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	string										Escaped for text, with its '[' as an entity
		 */
		private static function _userInitial( array &$appData ): string {

			$user		= \Nino\Auth::getCurrentUser( $appData );
			$mail 	= $user !== false ? (string) ( $user['mail'] ?? '' ) : '';

			return str_replace( '[', '&#91;', htmlspecialchars( mb_strtoupper( mb_substr( $mail, 0, 1, 'UTF-8' ), 'UTF-8' ), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) );
		}

		/**
		 *	Remember the working language a panel's select names for this
		 *	session (see contentLocale()), one of the site's languages or one that
		 *	has a text file. The interface language is not touched, and neither is
		 *	the visitor's locale
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiSetLocale( array &$appData, array &$request ): void {

			if( self::guard( $appData, $request ) === false )
				return;

			$locale = self::postData()['locale'] ?? '';
			if( is_string( $locale ) === false )
				$locale = '';

			if( \Nino\Locales::verifyLocale( $appData, $locale ) === false && in_array( $locale, \Nino\Locales::getTextLocales( $appData ), true ) === false ) {
				\Nino\Http::fail( $request, 400, 'unknown locale' );
				return;
			}

			\Nino\Runtime::setSessionValue( $appData, './admin/content-locale', $locale );
		}

		/**
		 *	One pane's manual, for the "?" in its head to show in a dialog (see
		 *	manual()). Any account that may see the pane may read it: a manual is
		 *	what the pane is for, and the pane is already there. That is why it is
		 *	guard() and the registry of the panes the account sees, and not
		 *	guardPerm() with one permission: the action is the shell's and answers
		 *	for every pane, and an account that holds only one tab of a pane has the
		 *	pane. Asked for when the "?" is pressed and not sent with the page - a
		 *	feature's manual is as long as its author made it
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiManual( array &$appData, array &$request ): void {

			if( self::guard( $appData, $request ) === false )
				return;

			$uri		= self::postData()['panel'] ?? '';
			$panel	= is_string( $uri ) === true ? ( self::visiblePanels( $appData )[$uri] ?? null ) : null;

			if( $panel === null || Panels::hasManual( $panel ) === false ) {
				\Nino\Http::fail( $request, 404, 'no manual', 'no_manual' );
				return;
			}

			\Nino\Http::ok( $request, self::manual( $appData, $panel ) );
		}

		/**
		 *	A pane's manual in the interface language, in the one shape the "?"
		 *	draws (Nino.adminUi.manual()) whoever wrote it:
		 *
		 *	  - title      the panel's name as its nav() gave it - a fill key or text
		 *	  - sections   [ { heading, entries : [ { handle, text } ] } ]
		 *	  - text       the running text of a feature whose manifest has the
		 *	               older form, which has no sections; '' otherwise
		 *	  - none       what a section without entries says; '' for none
		 *	  - words      the handles are words of the vocabulary, for the person
		 *	               to read in the interface language, and not code
		 *
		 *	A panel with a manual() of its own has one section, with no heading:
		 *	an entry per handle, the line the fill /_admin/<uri>/manual/<handle>
		 *	says, and the handle 'intro' - what the panel is for - has no handle
		 *	to show, which is how a line about the whole section is told (see
		 *	Features::manualSections()). A feature's panel shows the manual of
		 *	the manifest as the Features panel does: the sections
		 *	\Nino\Features::MANUAL_SECTIONS names, each under the heading that
		 *	panel's fills give it, every one of them though it is empty
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$panel				A registry entry with a manual (see Panels::hasManual())
		 *
		 *	@return 	array
		 */
		public static function manual( array &$appData, array $panel ): array {

			$answer = [ 'title' => $panel['label'], 'sections' => [], 'text' => '', 'none' => '', 'words' => false ];

			if( $panel['manual'] !== [] ) {

				$entries = [];

				foreach( $panel['manual'] as $handle )
					$entries[] = [
						'handle'	=> $handle === 'intro' ? '' : $handle,
						'text'		=> \Nino\Html::renderTextfill( $appData, '/_admin/'. $panel['uri']. '/manual/'. $handle ),
					];

				$answer['sections']	= [ [ 'heading' => '', 'entries' => $entries ] ];
				$answer['words']		= true;

				return $answer;
			}

			$feature = \Nino\Features::get( $appData, $panel['manualFeature'] );

			if( $feature === null )
				return $answer;

			$locale		= self::sessionLocale( $appData );
			$sections	= \Nino\Features::manualSections( $feature['manual'] ?? '', $locale );

			if( $sections === null ) {
				$answer['text'] = \Nino\Features::localized( $feature['manual'] ?? '', $locale );
				return $answer;
			}

			foreach( $sections as $name => $entries )
				$answer['sections'][] = [ 'heading' => \Nino\Html::renderTextfill( $appData, '/_admin/features/manual/'. $name ), 'entries' => $entries ];

			$answer['none'] = \Nino\Html::renderTextfill( $appData, '/_admin/features/manual/none' );

			return $answer;
		}

		/**
		 *	What the panels find for a query, by the rights of the account: the one answer behind the search of the
		 *	command palette. Every screen of the registry, in the order of the rail with a panel's tabs behind it, whose
		 *	class has a find() (see Panels) and which the account may use - mayUse(), the question the rail, the tiles
		 *	and every action ask - is asked for at most FIND_MOST hits; a class that is the panel and a tab at once is
		 *	asked once, under the first screen the account may use. A panel checks beyond that what its own list checks.
		 *
		 *	Posted: q, what was typed, and locale, the working language of the browser - one of the languages of the
		 *	workbench, else the session's (see findLocale()). A query is cut to FIND_BYTES bytes and FIND_WORDS words and,
		 *	folded, shorter than FIND_MIN characters is answered with no group and no panel asked. A panel has
		 *	FIND_PANEL_MS milliseconds (findExpired()) and the whole request FIND_TOTAL_MS: after that no panel is asked.
		 *	A panel that throws, answers no list or gives a hit that does not have the shape, or whose tab the account may not use, is left out - the hit, or
		 *	the group - and takes none of the others along.
		 *
		 *	It writes nothing of its own: no line of the activity log (the shell has no log()), and a listener of
		 *	'/nino/admin/action' sees q blank (see _announce()). It holds no lock and waits for none. What every
		 *	answered action of the workbench does happens here too: guard() may make the daily backup, and the
		 *	cache of the site is dropped (\Nino\Modules\Cache::callbackOutput())
		 *
		 *	The answer is { groups : [ { screen, label, hits : [ { label, hint, tab, parts, locale } ], more } ] }:
		 *	the uri of the screen, its name as the rail says it (text), at most FIND_MOST hits and whether there are more
		 *	or the time of the panel ran out. A group with no hits and nothing more is not in it
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function apiFind( array &$appData, array &$request ): void {

			if( self::guard( $appData, $request ) === false )
				return;

			$data		= self::postData();
			$query	= self::_findQuery( self::postString( $data, 'q' ) );

			if( mb_strlen( implode( ' ', self::words( $query ) ), 'UTF-8' ) < self::FIND_MIN ) {
				\Nino\Http::ok( $request, [ 'groups' => [] ] );
				return;
			}

			// The language the browser works in, and not the one the session holds: another tab may have moved that one
			// since. Only a language of the workbench counts, as for admin/locale
			$locale = self::postString( $data, 'locale' );

			self::$_findLocale = $locale !== '' && ( \Nino\Locales::verifyLocale( $appData, $locale ) === true || in_array( $locale, \Nino\Locales::getTextLocales( $appData ), true ) === true ) ? $locale : null;

			try {
				$groups = self::_find( $appData, $query );
			}
			finally {
				self::$_findLocale	 = null;
				self::$_findDeadline = null;
			}

			\Nino\Http::ok( $request, [ 'groups' => $groups ] );
		}

		/**
		 *	Ask the panels, in the order of the rail, within the time they have
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$query				The query, as _findQuery() leaves it
		 *
		 *	@return 	array										[ { screen, label, hits, more } ]
		 */
		private static function _find( array &$appData, string $query ): array {

			$groups		= [];
			$asked		= [];
			$screens	= self::allPanels( $appData );
			$total		= hrtime( true ) + self::FIND_TOTAL_MS * 1000000;

			foreach( $screens as $uri => $panel ) {

				$class = $panel['class'];

				// A class is asked once, under the first screen of it the account may use: a panel and its tab can be
				// one class, and the same hits under both names would be the same list twice
				if( isset( $asked[$class] ) === true || method_exists( $class, 'find' ) === false || is_callable( [ $class, 'find' ] ) === false || self::mayUse( $appData, $panel ) === false )
					continue;

				// PHP does not interrupt a panel: after the time of the whole request none is asked, and the one asked has
				// until its own time or the end of the whole, whichever comes first (findExpired())
				if( hrtime( true ) >= $total )
					break;

				$asked[$class]			 = true;
				$until							 = min( hrtime( true ) + self::FIND_PANEL_MS * 1000000, $total );
				self::$_findDeadline = $until;

				// One more than is shown, which is how it is told that there are more
				try {
					$answer = $class::find( $appData, $query, self::FIND_MOST + 1 );
				}
				catch( \Throwable $error ) {
					trigger_error( 'Panel '. $class. ' find() failed: '. $error->getMessage(), E_USER_WARNING );
					continue;
				}
				finally {
					self::$_findDeadline = null;
				}

				if( is_array( $answer ) === false )
					continue;

				$hits = [];

				foreach( $answer as $hit ) {

					$hit = self::_findHit( $appData, $hit, $screens );

					if( $hit !== null )
						$hits[] = $hit;
				}

				$more = count( $answer ) > self::FIND_MOST || hrtime( true ) >= $until;
				$hits = array_slice( $hits, 0, self::FIND_MOST );

				if( $hits === [] && $more === false )
					continue;

				$groups[] = [ 'screen' => $uri, 'label' => self::_findName( $appData, $panel ), 'hits' => $hits, 'more' => $more ];
			}

			return $groups;
		}

		/**
		 *	A query as the panels are asked: trimmed, valid UTF-8, at most FIND_BYTES bytes (never half a character),
		 *	at most FIND_WORDS words, the words one space apart
		 *
		 *	@param		string		$query				What was typed
		 *
		 *	@return 	string
		 */
		private static function _findQuery( string $query ): string {

			$query = trim( mb_scrub( $query, 'UTF-8' ) );

			if( strlen( $query ) > self::FIND_BYTES )
				$query = mb_strcut( $query, 0, self::FIND_BYTES, 'UTF-8' );

			return implode( ' ', array_slice( preg_split( '/\s+/u', $query, -1, PREG_SPLIT_NO_EMPTY ) ?: [], 0, self::FIND_WORDS ) );
		}

		/**
		 *	One hit of a panel in the shape the search answers, or null for what is none: label, hint, tab and locale are
		 *	text (valid UTF-8, the label and the tab not empty), tab is a screen of the registry that the account may
		 *	use (a hit that leads where the account may not go is none, whatever the panel that gave it may do) and
		 *	parts a list of text. Nothing else a panel put into it is passed on
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		mixed			$hit					What a find() gave
		 *	@param		array			$screens			The registry, see allPanels()
		 *
		 *	@return 	array|null								{ label, hint, tab, parts, locale }
		 */
		private static function _findHit( array &$appData, mixed $hit, array $screens ): ?array {

			if( is_array( $hit ) === false || is_array( $hit['parts'] ?? null ) === false )
				return null;

			$texts = [];

			foreach( [ 'label', 'hint', 'tab', 'locale' ] as $field ) {

				if( is_string( $hit[$field] ?? null ) === false || mb_check_encoding( $hit[$field], 'UTF-8' ) === false )
					return null;

				$texts[$field] = $hit[$field];
			}

			if( $texts['label'] === '' || isset( $screens[$texts['tab']] ) === false || self::mayUse( $appData, $screens[$texts['tab']] ) === false )
				return null;

			foreach( $hit['parts'] as $part )
				if( is_string( $part ) === false || mb_check_encoding( $part, 'UTF-8' ) === false )
					return null;

			return [ 'label' => $texts['label'], 'hint' => $texts['hint'], 'tab' => $texts['tab'], 'parts' => array_values( $hit['parts'] ), 'locale' => $texts['locale'] ];
		}

		/**
		 *	The name of a screen as the rail says it, as text: a fill key is what the fill says, plain, and a name that
		 *	is none is the text itself
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$panel				A registry entry, see Panels::collect()
		 *
		 *	@return 	string
		 */
		private static function _findName( array &$appData, array $panel ): string {

			$label = (string) $panel['label'];

			if( str_starts_with( $label, '/' ) === true )
				$label = self::plain( \Nino\Html::renderTextfill( $appData, $label ) );

			return $label !== '' ? $label : (string) $panel['uri'];
		}

		/**
		 *	Whether the time of the panel being asked has run out - for the find() of a panel to ask in its loop and,
		 *	when it is true, give back what it has: PHP does not interrupt it, and the answer is marked as having more.
		 *	Always false outside a search
		 *
		 *	@return 	bool
		 */
		public static function findExpired(): bool {

			return self::$_findDeadline !== null && hrtime( true ) >= self::$_findDeadline;
		}

		/**
		 *	The language a find() reads content in: the working language the browser posted with the search, where it
		 *	is one of the languages of the workbench - and, for a panel that offers the languages the site serves only
		 *	($activeOnly), where the site serves it -, else contentLocale(), which is also the answer outside a search
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		bool			$activeOnly		Whether a language the site does not serve counts as none
		 *
		 *	@return 	string
		 */
		public static function findLocale( array &$appData, bool $activeOnly = false ): string {

			if( self::$_findLocale === null )
				return self::contentLocale( $appData, $activeOnly );

			if( $activeOnly === true && \Nino\Locales::verifyLocale( $appData, self::$_findLocale ) === false )
				return \Nino\Locales::getNativeLocale( $appData );

			return self::$_findLocale;
		}

		/**
		 *	A text as the search compares it, the same as Nino.admin.palette.fold() makes of it in the browser, so that
		 *	what the palette filters and what a panel finds are one: one character after the other taken apart (NFD),
		 *	without the marks that were put on (U+0300 to U+036F), in lower case - and the marks the lower case brought
		 *	taken off once more (I with a dot above) -, the sharp s as ss. Without the php extension intl the
		 *	characters are not taken apart, and an accent stays
		 *
		 *	@param		string		$text
		 *
		 *	@return 	string
		 */
		public static function fold( string $text ): string {

			$text = mb_scrub( $text, 'UTF-8' );

			if( preg_match( '/[^\x00-\x7f]/', $text ) !== 1 )
				return strtolower( $text );

			// Only the characters beyond ASCII are worked on one by one: the rest is lower case by byte
			return strtolower( (string) preg_replace_callback( '/[^\x00-\x7f]/u', static function( array $match ): string {

				$character = $match[0];

				if( class_exists( 'Normalizer' ) === true && is_string( $taken = \Normalizer::normalize( $character, \Normalizer::FORM_D ) ) === true )
					$character = $taken;

				$character = (string) preg_replace( self::FOLD_MARKS, '', mb_strtolower( (string) preg_replace( self::FOLD_MARKS, '', $character ), 'UTF-8' ) );

				return str_replace( "\u{df}", 'ss', $character );
			}, $text ) );
		}

		/**
		 *	The words of a query, folded: what white space separates, no more than FIND_WORDS of them - as
		 *	Nino.admin.palette.words() has them
		 *
		 *	@param		string		$query
		 *
		 *	@return 	array										[ string ]
		 */
		public static function words( string $query ): array {

			return array_slice( preg_split( '/\s+/u', self::fold( $query ), -1, PREG_SPLIT_NO_EMPTY ) ?: [], 0, self::FIND_WORDS );
		}

		/**
		 *	Whether every word is in the text - or, given several texts, in them together: each word in one of them, not
		 *	one word across two. Folded on both sides (fold())
		 *
		 *	@param		array 		$words				See words(); none is no match
		 *	@param		string		...$texts			What is looked in, as it is written
		 *
		 *	@return 	bool
		 */
		public static function containsWords( array $words, string ...$texts ): bool {

			if( $words === [] )
				return false;

			$folded = self::fold( implode( "\n", $texts ) );

			foreach( $words as $word )
				if( is_string( $word ) === false || $word === '' || str_contains( $folded, self::fold( $word ) ) === false )
					return false;

			return true;
		}

		/**
		 *	A value that may hold html as the plain text it reads as: the breaks become newlines, the tags go, the
		 *	entities are text, white space is one space and the ends are trimmed (the way \Nino\Text reads a fill).
		 *	Text, never markup: what a hit shows is set as text, and this is what it is made of
		 *
		 *	@param		string		$html
		 *
		 *	@return 	string
		 */
		public static function plain( string $html ): string {

			return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( strip_tags( \Nino\Html::breaksToNewlines( $html ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
		}

		/**
		 *	A piece of a text, at most $length characters long, around the first place a word is found (folded, as
		 *	containsWords() asks): a quarter of it before the find. A character is what a person reads as one - a letter
		 *	with its marks, an emoji with its joiners - so a cut is never in the middle of one (intl graphemes, else code
		 *	points). An end that was cut is marked with an ellipsis; a text that is short enough is itself
		 *
		 *	@param		string		$text					Plain text, see plain()
		 *	@param		array 		$words				See words(); none or none found: the beginning of the text
		 *	@param		int				$length				Characters of the piece, the ellipses not counted
		 *
		 *	@return 	string
		 */
		public static function excerpt( string $text, array $words, int $length ): string {

			$text = trim( mb_scrub( $text, 'UTF-8' ) );
			$grapheme = function_exists( 'grapheme_strlen' ) === true;
			$count = static fn( string $part ): int => $grapheme === true ? (int) grapheme_strlen( $part ) : mb_strlen( $part, 'UTF-8' );
			$total = $count( $text );

			if( $length < 1 || $text === '' )
				return '';

			if( $total <= $length )
				return $text;

			$start = max( 0, min( $count( substr( $text, 0, self::_found( $text, $words ) ) ) - intdiv( $length, 4 ), $total - $length ) );
			$piece = $grapheme === true ? grapheme_substr( $text, $start, $length ) : mb_substr( $text, $start, $length, 'UTF-8' );

			return ( $start > 0 ? '…' : '' ). trim( (string) $piece ). ( $start + $length < $total ? '…' : '' );
		}

		/**
		 *	Where the first of the words is in a text, as the byte of the text it starts at (what fold() takes apart
		 *	character by character is followed back to the character it came from)
		 *
		 *	@param		string		$text
		 *	@param		array 		$words				Folded words
		 *
		 *	@return 	int												0 where none is found
		 */
		private static function _found( string $text, array $words ): int {

			$folded		= '';
			$ends			= [];
			$starts		= [];
			$byte			= 0;

			foreach( preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY ) ?: [] as $character ) {
				$starts[]	= $byte;
				$byte			+= strlen( $character );
				$folded		.= self::fold( $character );
				$ends[]		= strlen( $folded );
			}

			$at = null;

			foreach( $words as $word )
				if( is_string( $word ) === true && $word !== '' && ( $found = strpos( $folded, self::fold( $word ) ) ) !== false && ( $at === null || $found < $at ) )
					$at = $found;

			if( $at === null )
				return 0;

			foreach( $ends as $index => $end )
				if( $end > $at )
					return $starts[$index];

			return 0;
		}

		/**
		 *	Read the "data" post field as a json object
		 *
		 *	@return 	array
		 */
		public static function postData(): array {
			// json_decode() takes a string, and 'data[]=x' posts an array:
			// unguarded that is a TypeError, ie. a 500 - and one reachable
			// before any authentication, since recovery.php reads its
			// password through here
			$data = json_decode( is_string( $_POST['data'] ?? null ) === true ? $_POST['data'] : '', true );
			return is_array( $data ) ? $data : [];
		}

		/**
		 *	The words of one text directory in the interface language - or in
		 *	English when there are none in that language. The interface
		 *	language is one of the site's (see sessionLocale()), and the
		 *	workbench speaks two; a site in a third would otherwise render
		 *	every label of every panel as its own fill key
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$dir					A text directory, virtual path (eg. '/_admin/text')
		 *	@param		string		$locale				The interface language
		 *
		 *	@return 	array										The fills of that file, or of en_US.php
		 */
		public static function textFills( array &$appData, string $dir, string $locale ): array {

			return (array) \Nino\Filesystem::getFileContent( $appData, $dir. '/'. self::textLocale( $appData, $dir, $locale ). '.php', [] );
		}

		/**
		 *	The language textFills() reads one text directory in: the interface
		 *	language where the directory has a file for it, else English. What
		 *	the shell says its own <html lang> is - the project's own key belongs to
		 *	the website, and the workbench is not drawn in its language where it
		 *	has no words of that
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$dir					A text directory, virtual path (eg. '/_admin/text')
		 *	@param		string		$locale				The interface language
		 *
		 *	@return 	string										$locale, or 'en_US' where $dir has no file for it
		 */
		public static function textLocale( array &$appData, string $dir, string $locale ): string {

			return is_array( \Nino\Filesystem::getFileContent( $appData, $dir. '/'. $locale. '.php', false ) ) === true ? $locale : 'en_US';
		}

		/**
		 *	One posted value as a string, never a cast: \Nino\Http::string(), which
		 *	a surface outside the workbench calls on the body it decoded itself
		 *
		 *	@param		array 		$data					The posted payload, see postData()
		 *	@param		string		$key
		 *	@param		string		$default			Answered for anything that is neither a string nor a number
		 *
		 *	@return 	string
		 */
		public static function postString( array $data, string $key, string $default = '' ): string {

			return \Nino\Http::string( $data, $key, $default );
		}

		/**
		 *	A whole number within a field's 'min'/'max', or null - shared by
		 *	the panels that write typed values into config.php (Config, the
		 *	Login protection tab), so a panel a delivery drops takes no
		 *	validation with it that another one relies on
		 *
		 *	@param		mixed			$value				As posted
		 *	@param		array			$field				Its FIELDS entry, for 'min'/'max'
		 *
		 *	@return 	int|null								Null if not an int or out of range
		 */
		public static function cleanInt( mixed $value, array $field ): ?int {

			// A float, a bool or "5 " are all rejected rather than cast: this
			// writes into config.php, where the value has to be an int and
			// nothing else
			if( is_int( $value ) === false && ( is_string( $value ) === false || preg_match( '/^-?\d+$/', $value ) !== 1 ) )
				return null;

			$int = (int) $value;

			if( $int < ( $field['min'] ?? PHP_INT_MIN ) || $int > ( $field['max'] ?? PHP_INT_MAX ) )
				return null;

			return $int;
		}

		/**
		 *	The message a rejected field answers with - specific enough to fix
		 *	the value from, which "invalid value" is not
		 *
		 *	@param		string		$key
		 *	@param		array			$field
		 *
		 *	@return 	string
		 */
		public static function typeError( string $key, array $field ): string {

			return match( $field['type'] ) {
				'int' 		=> $key. ': expected a whole number between '. ( $field['min'] ?? PHP_INT_MIN ). ' and '. ( $field['max'] ?? PHP_INT_MAX ),
				'bool' 		=> $key. ': expected true or false',
				'lines' 	=> $key. ': expected one entry per line'. ( ( $field['entry'] ?? '' ) === 'ip' ? ', each an ip address or a cidr range' : '' ),
				default 	=> $key. ': invalid value',
			};
		}

		/**
		 *	Fail a request for a value that does not fit its field's type, the
		 *	way typeError() words it - and with what a client needs to say it in
		 *	its own language: the code of the type, the limits that belong in
		 *	the sentence, and the field the value was posted for
		 *
		 *	@param		array 		&$request			(reference) Current server request
		 *	@param		string		$key					The field's key, as posted
		 *	@param		array			$field				The field's declaration (type, min, max, entry)
		 *
		 *	@return 	void
		 */
		public static function failType( array &$request, string $key, array $field ): void {

			[ $code, $params ] = match( $field['type'] ) {
				'int' 		=> [ 'int_range', [ $field['min'] ?? PHP_INT_MIN, $field['max'] ?? PHP_INT_MAX ] ],
				'bool' 		=> [ 'bool', [] ],
				'lines' 	=> [ ( $field['entry'] ?? '' ) === 'ip' ? 'lines_ip' : 'lines', [] ],
				default 	=> [ 'invalid_value', [] ],
			};

			\Nino\Http::fail( $request, 400, self::typeError( $key, $field ), $code, $params, $key );
		}

		/**
		 *	A size in bytes as the megabytes a sentence names: \Nino\Images::megabytes()
		 *
		 *	@param		int				$bytes
		 *
		 *	@return 	int|float
		 */
		public static function megabytes( int $bytes ): int|float {

			return \Nino\Images::megabytes( $bytes );
		}

		/**
		 *	Why an uploaded file did not arrive, as the failure to answer with
		 *	- or null when it did. The upload endpoints of the panels all ask
		 *	this before they open the file: php says what went wrong in the
		 *	error code of $_FILES, and answering one "no file uploaded" for all
		 *	of them told somebody whose photo was larger than upload_max_filesize
		 *	that nothing had been sent
		 *
		 *	@param		mixed			$file					$_FILES['file'], whatever is there
		 *
		 *	@return 	array|null								[ 'status', 'error', 'code', 'params' ] or null for a file that arrived
		 */
		public static function uploadError( mixed $file ): ?array {

			$error 	= is_array( $file ) === true && is_int( $file['error'] ?? null ) === true ? $file['error'] : UPLOAD_ERR_NO_FILE;
			$limits	= \Nino\Images::limits();

			return match( $error ) {
				UPLOAD_ERR_OK 			=> null,
				UPLOAD_ERR_INI_SIZE,
				UPLOAD_ERR_FORM_SIZE	=> [ 'status' => 413, 'error' => 'the file is larger than the server accepts (upload_max_filesize)', 'code' => 'upload_too_large', 'params' => [ self::megabytes( $limits['php'] > 0 ? $limits['php'] : $limits['bytes'] ) ] ],
				UPLOAD_ERR_PARTIAL		=> [ 'status' => 400, 'error' => 'the file was only partly uploaded', 'code' => 'upload_partial', 'params' => [] ],
				UPLOAD_ERR_NO_TMP_DIR,
				UPLOAD_ERR_CANT_WRITE,
				UPLOAD_ERR_EXTENSION	=> [ 'status' => 500, 'error' => 'the server could not store the upload', 'code' => 'upload_server', 'params' => [] ],
				default 						=> [ 'status' => 400, 'error' => 'no file uploaded', 'code' => 'upload_missing', 'params' => [] ],
			};
		}

		/**
		 *	Write a file's content atomically - the shell's name for
		 *	\Nino\Filesystem::writeAtomic(), which holds the writer and its
		 *	reasons: this one writes a php *stub* under the content directory, the
		 *	recovery hash and the activity log's day files among them
		 *
		 *	@param		string		$path
		 *	@param		string|iterable	$content		The bytes, or the pieces of them in order (see \Nino\Backup\Seal::pieces())
		 *
		 *	@return 	bool										False when the file could not be written
		 */
		public static function writeFileAtomic( string $path, string|iterable $content ): bool {

			return \Nino\Filesystem::writeAtomic( $path, $content );
		}

	}

	/**
	 *	Nino								A compact filesystembased php framework
	 *	Panels							The panel registry the shell is rendered from: reading a
	 *											panel class, ordering the panels, rendering the navigation
	 *											and the content panes from that list rather than from a
	 *											hand-written template. The PHP half of assets/Nino.admin.js
	 *											and style.css.
	 *
	 *	A panel							is a class with two required and a handful of optional static
	 *											methods - no interface, no base class, same as a runtime
	 *											module is a class with init():
	 *
	 *											  actions(): array          'panel/action' => [ class, method ]
	 *											  nav(): array              [ uri, label, weight = 50, group = 'content' ]
	 *											  perm(): string            permission gating nav and api, '' = none
	 *											  scope(): string           a tab's area ('/_admin/builder/'): with one, the
	 *											                            tab is also open to an account that holds the door
	 *											                            - the perm() of the panel it sits on - when nobody
	 *											                            described that account in the area; one that was
	 *											                            described keeps only what it holds, and one with
	 *											                            neither the right nor the door gets nothing, in
	 *											                            the rail, the actions and the tiles. The door and
	 *											                            the tab's perm() must lie in the area, else it is
	 *											                            a warning and a plain perm()
	 *											  panes(): array            mount ids inside the pane, default [ '<uri>-list' ]
	 *											  template(): string        a .tpl (project-relative, without the
	 *											                            extension) included into the pane instead
	 *											                            of mount points - for a screen with a lot
	 *											                            of static markup
	 *											  layout(): string          'page' (default: a column of content) or
	 *											                            'workspace' (the whole pane, edge to
	 *											                            edge, the rail folded away)
	 *											  head(): bool              false opens the pane on its screen alone,
	 *											                            without the row that names the panel (a work
	 *											                            surface, which names itself in its context
	 *											                            bar); true, the default, keeps it
	 *											  manual(): array           the handles of the panel's manual, in the
	 *											                            order its "?" shows them: one for what the
	 *											                            panel is for ('intro') and one for each
	 *											                            thing a person does in it. The line of a
	 *											                            handle is the fill /_admin/<uri>/manual/<handle>
	 *											                            of the panel's own text/ files. A feature's
	 *											                            panel with none shows the manual of the
	 *											                            feature's manifest
	 *											  tabs(): array             further panel classes shown as tabs of this
	 *											                            panel's pane, each with its own perm(), script
	 *											                            and hash prefix; tab(): string names the tab
	 *											                            when the nav label will not do
	 *											  icon(): string            an inline <svg> for the folded rail;
	 *											                            without one the label's initial stands in
	 *											  assets(): array           its own .js/.css files, project-relative
	 *											  text(): string            directory of its <locale>.php fills
	 *											  summary( &$appData ): ?array   a dashboard tile { value, label }, or
	 *											                            { tiles: [ rich tile, ... ] } (see below)
	 *											  log( $action, $data ): string  the activity-log line, '' for none
	 *											  scopes( &$appData ): array  the scoped permissions the roles tab offers,
	 *											                            [ { scope, door, label, areas } ]
	 *											  find( &$appData, string $query, int $most ): array
	 *											                            what the panel finds for a query of the search
	 *											                            (Admin::apiFind()), at most $most hits: a list
	 *											                            of { label, hint, tab, parts, locale } - see
	 *											                            below
	 *
	 *											A rich tile of summary() is { key, label, count, kind, action, more,
	 *											figures, rows, series, options, perm }, and an answer may offer
	 *											several, each with a key of its own (a lower-case slug): with the
	 *											panel it names the tile, '<panel>:<key>'. The answer { value, label }
	 *											is the tile { key: 'summary', label, count: value }. Only the label of
	 *											a tile, of its action, of its more and of a figure may be a fill key
	 *											(a string starting with '/'); every value, count and field of a row
	 *											is literal text, whatever it starts with. An address is one that
	 *											\Nino\AdminAddress::of() builds. The limits and the shape the
	 *											Dashboard keeps are those of \Nino\Modules\Dashboard\Admin::tile()
	 *
	 *											A find() answers a hit as { label, hint, tab, parts, locale }, every
	 *											one of them text and never markup: label the name or the piece of text
	 *											found, hint the quiet second line (a key, an address, a type), tab the
	 *											uri of the screen the hit opens - a panel or a tab of the registry, as
	 *											Nino.admin.router.open( screen, parts ) takes it -, parts the parts of the
	 *											address in it (a key is one part, never split at a slash) and locale ''
	 *											for a hit in the working language or in none, else the code of the other
	 *											language it was found in. The shell asks a panel the account may use
	 *											(Admin::mayUse(), the question of the rail), once for a class, in the
	 *											order of the rail, for $most + 1 hits at most FIND_MOST of which it shows
	 *											(more says that there were more); the panel checks what its own list checks
	 *											beyond that. It has FIND_PANEL_MS milliseconds, the whole search FIND_TOTAL_MS,
	 *											and PHP does not interrupt it: its loop asks Admin::findExpired()
	 *											and gives back what it has. What it needs of a query it takes from
	 *											Admin::words(), Admin::containsWords(), Admin::plain() and Admin::excerpt(), the
	 *											language it works in from Admin::findLocale(). It reads and writes nothing;
	 *											one that throws, or answers what is no list, is left out alone, and
	 *											a hit whose tab the account may not use is left out
	 *
	 *											The navigation has four groups, in this order: 'content'
	 *											(what editors work in), 'structure' (the shape of the
	 *											project), 'features' (what an installed feature brings)
	 *											and 'system'. Weight orders within a group. A label
	 *											starting with '/' is a fill key, resolved by the normal
	 *											fill pass; anything else is literal text.
	 *
	 *											A panel whose class file lies below \Nino\Features::dir()
	 *											always lands in 'features', whatever its own nav() names:
	 *											the group is read for the kernel's own panels and those of
	 *											app/ modules only - see the comment in _entry(). Naming
	 *											'features' from anywhere else is refused the same way an
	 *											unknown group is.
	 *
	 *	Where a panel			lives is what kind of panel it is. The workbench's own
	 *											screens are modules under _admin/Nino/Modules/<Name>/, one
	 *											directory each: Admin/Admin.php is the panel, <Tab>/<Tab>.php
	 *											a tab of it, assets/ its scripts and stylesheet, text/ its
	 *											words - the same shape _nino/Nino/Modules and features/<Name>
	 *											have, and the same namespace, so \Nino\Modules\Elements is
	 *											the runtime module and \Nino\Modules\Elements\Admin the
	 *											screen for it. A runtime module contributes a panel of its own
	 *											by answering adminPanels() with the class name - see
	 *											\Nino\Modules::collect(). Paths a panel answers are
	 *											project-relative; relative() turns the directory its class
	 *											file sits in into one.
	 *
	 *	@package						Dape/Nino
	 *	@author							David Perchermeier <mail@dape.io>
	 *	@link								https://github.com/dapeio/nino
	 */

	class Panels {

		// The navigation's groups, in the order they are rendered
		public const array GROUPS = [ 'content', 'structure', 'features', 'system' ];

		/*	Every fragment the shell is assembled from, declared once instead
			of concatenated inside navHtml() and panesHtml(). Being properties
			is the point: the rail, the pane wrapper and the tab strip are then
			one place to read, and a project that wants a different class or an
			extra attribute on them replaces the entry rather than the method -
			see AGENTS.md, "Markup belongs in a template", and
			\Nino\Modules\Navigation::$html for the shape.

			The ids are the convention the tool has always had (admin-nav-<uri>,
			admin-content-<uri>, admin-tab-<uri>) and data-panel/data-tab are
			what script.js reads, so an entry that drops one drops the shell's
			own wiring with it.

			A tab and the pane it opens name each other: the strip is a
			`role="tablist"` and its buttons are tabs, so a screen reader is
			told a tab controls something - and without aria-controls it has
			nothing to say what, and the pane itself was an anonymous div
			rather than the tabpanel the pattern promises. The button's own id
			(admin-tabbutton-<uri>) exists for the pane to point back at.

			Every pane but one opens with its head: one row across the
			workbench, the panel's name as the h2 of the screen, the tab strip
			beside it where the registry has tabs, a slot for the buttons a
			panel keeps over its screen (see panesHtml() and
			Nino.adminUi.panelHead(), through which a panel's script puts a
			strip or a button of its own there) and, last, the "?" of the
			panel's manual where it has one. A panel answering head() false -
			a work surface - opens on its screen alone, with the "?" in a row
			of its own	*/
		public static
			$html = [
				'nav-group'		=> '<button type="button" class="nino-admin-nav-group" data-group="[[group]]" aria-expanded="true">[[label]]</button>',
				'nav-link'		=> '<a href="#[[uri]]" id="admin-nav-[[uri]]" data-panel="[[uri]]" data-layout="[[layout]]" title="[[label]]"><span class="nino-admin-nav-icon" aria-hidden="true">[[icon]]</span><span class="nino-admin-nav-label">[[label]]</span></a>',
				// The letter that stands in for a panel with no icon of its own
				'nav-initial'	=> '<b>[[initial]]</b>',
				'pane'				=> '<div id="admin-content-[[uri]]" data-panel="[[uri]]" data-layout="[[layout]]" hidden>[[head]][[content]]</div>',
				'head'				=> '<div class="admin-panel-head">[[title]][[tabs]]<div class="admin-panel-actions"></div>[[manual]]</div>',
				'head-title'	=> '<h2 class="admin-panel-title">[[label]]</h2>',
				// The "?" at the end of the head, which opens the panel's manual
				// (see Nino.admin.manual in script.js): drawn for a panel that
				// has one, and in a row of its own where there is no head to
				// put it in - the Dashboard
				'head-manual'	=> '<button type="button" class="admin-panel-manual" data-manual="[[uri]]" aria-haspopup="dialog" aria-label="[[/_admin/common/label/manual]]" title="[[/_admin/common/label/manual]]">?</button>',
				'head-bare'		=> '<div class="admin-panel-manualrow">[[manual]]</div>',
				'tab-bar'			=> '<div class="nino-admin-tabs nino-admin-tabs--bar nino-admin-tabs--panel admin-panel-tabs" role="tablist">[[content]]</div>',
				'tab-button'	=> '<button type="button" role="tab" id="admin-tabbutton-[[uri]]" class="nino-admin-tab" data-tab="[[uri]]" aria-controls="admin-tab-[[uri]]" aria-selected="false">[[label]]</button>',
				'tab-pane'		=> '<div id="admin-tab-[[uri]]" role="tabpanel" aria-labelledby="admin-tabbutton-[[uri]]" data-tab="[[uri]]" data-address-tab="[[addressTab]]" hidden>[[content]]</div>',
				// The same pane where there is no strip above it: one tab is no
				// strip (see panesHtml()), so there is no tab to be the panel of
				// and no button for aria-labelledby to point at
				'tab-pane-lone'	=> '<div id="admin-tab-[[uri]]" data-tab="[[uri]]" data-address-tab="[[addressTab]]" hidden>[[content]]</div>',
				// A panel without a template of its own renders mount points
				// its script fills - see panes() in the panel contract
				'mount'				=> '<div id="[[id]]"></div>',
			];

		/**
		 *	Build the workbench's registry: its own panels first, then every
		 *	panel the active modules contribute, the whole list stable-sorted
		 *	by nav() weight - which is what lets a module panel sit between
		 *	two core ones.
		 *
		 *	A second panel claiming an already taken uri is dropped with a
		 *	warning rather than allowed to shadow the first: a module must
		 *	not be able to replace a core screen by picking its name. The
		 *	first claim stands, and the claims come in an order of their own,
		 *	not the order of the rail: the workbench's panels with their tabs,
		 *	then the panels of the kernel's own modules (Navigations,
		 *	Submissions, Maintenance - wherever the module list has them), then
		 *	the panels of any other module in the order of the module list. The
		 *	same goes for a class missing actions() or nav() - the workbench keeps
		 *	working without it, and the warning names it.
		 *
		 *	An entry says whose it is: core is true for the workbench's own
		 *	panels and their tabs, false for the panels a module brought and
		 *	theirs. The rail does not care, Admin::actions() does - the first
		 *	claim of an action name stands, and the workbench's own panels
		 *	claim first.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		$core					The workbench's own panel classes (see Admin::modules())
		 *	@param		string		$method				What every active module is asked for its panels - 'adminPanels'
		 *
		 *	@return 	array										[ uri => { class, uri, label, tab, weight, group, perm, scope, door, panes, template, layout, head, icon, assets, text, manual, manualFeature, tabs, parent, own, core, feature? } ] - feature only on a Settings tab, the key it belongs to
		 */
		public static function collect( array &$appData, array $core, string $method ): array {

			/*	One registry per request. Building it costs a glob over the
				module directories, a ReflectionClass per panel to tell a
				feature's from the tool's own, and a nav()/actions() call each -
				and a single GET of the workbench asked for it four times over:
				once for the asset bundles, once for the text fills, once for
				the rail and once for the panes. Every panel action asked once
				more.

				Keyed by what it is built from rather than simply stored: a
				feature switched on through the Features panel adds a module,
				and its panel, inside the very request that switched it on -
				which is why that panel rebuilds the workbench before answering.
				A changed module list is a different key and therefore a fresh
				registry; only the newest is kept, so this never grows	*/
			$cacheKey = md5( $method. "\0". implode( "\0", $core ). "\0". implode( "\0", array_map( 'strval', (array) ( $appData['/nino/modules'] ?? [] ) ) ) );

			if( isset( $appData['./_admin/panels'][$cacheKey] ) === true )
				return $appData['./_admin/panels'][$cacheKey];

			$panels = [];
			$taken	= [];

			// The first claim of a uri stands, so the order of the claims is the
			// guard: the workbench's own panels, then those of the kernel's own
			// modules, then the rest as the module list has them. Left to that
			// list alone, a module standing before Navigation in it would hold
			// the uri of the Navigations panel
			$brought	= \Nino\Modules::collect( $appData, $method );
			$kernel		= array_filter( $brought, [ self::class, '_isKernelPanel' ] );

			foreach( array_merge( $core, $kernel, array_diff_key( $brought, $kernel ) ) as $class ) {

				$entry = self::_entry( $class, $taken );

				if( $entry === null )
					continue;

				// A scope() is a tab's: a panel is the door of its area itself
				if( $entry['scope'] !== '' ) {
					trigger_error( 'Panel '. $class. ' names a scope(), which only a tab may', E_USER_WARNING );
					$entry['scope'] = '';
				}

				// Whether the workbench brought the panel itself or a module
				// did, which Admin::actions() reads
				$entry['core'] = in_array( $class, $core, true );
				$taken[$entry['uri']] = $class;

				// A panel may bring further panels along as tabs of its own
				// pane - each a complete panel with its own permission,
				// script and hash prefix, placed here rather than in the rail.
				// A uri is taken across panels and tabs alike, a tab has no
				// tabs of its own, and it is the workbench's or a module's
				// as the panel it sits on is
				if( method_exists( $class, 'tabs' ) === true )
					foreach( (array) $class::tabs() as $tabClass ) {

						$tab = self::_entry( $tabClass, $taken );

						if( $tab === null )
							continue;

						$tab['parent'] = $entry['uri'];
						$tab['door']	 = '';
						$tab['addressTab'] = \Nino\AdminAddress::tab( $entry['uri'], $tab['uri'] );

						// A name in an address names one screen of the panel: a tab
						// whose name another screen of it has is refused, like a uri
						if( $tab['addressTab'] === $entry['addressTab'] || in_array( $tab['addressTab'], array_column( $entry['tabs'], 'addressTab' ), true ) === true ) {
							trigger_error( 'Panel '. $tabClass. ' as a tab of \''. $entry['uri']. '\' has the name \''. $tab['addressTab']. '\' in an address, which another screen of the panel has', E_USER_WARNING );
							continue;
						}

						// A scope() holds only where the tab belongs to the area: the door
						// of its panel and its own perm() lie in it. Anything else is a
						// tab with a plain permission
						if( $tab['scope'] !== '' ) {
							if( $entry['perm'] !== '' && str_starts_with( $entry['perm'], $tab['scope'] ) === true && str_starts_with( $tab['perm'], $tab['scope'] ) === true )
								$tab['door'] = $entry['perm'];
							else {
								trigger_error( 'Panel '. $tabClass. ' names a scope() \''. $tab['scope']. '\' that its panel\'s permission and its own permission do not lie in', E_USER_WARNING );
								$tab['scope'] = '';
							}
						}

						$tab['core'] = $entry['core'];
						$taken[$tab['uri']] = $tabClass;
						$entry['tabs'][$tab['uri']] = $tab;
					}

				uasort( $entry['tabs'], static fn( array $a, array $b ): int => $a['weight'] <=> $b['weight'] );

				$panels[$entry['uri']] = $entry;
			}

			// The shell must work with the Features module's directory
			// deleted, so the tab it brings is only attached while its class
			// is there
			if( class_exists( '\\Nino\\Modules\\Features\\Settings' ) === true )
				self::_attachSettings( $appData, $panels, $taken );

			self::_attachManuals( $appData, $panels );

			// Group first, weight within the group - stable, so two panels
			// of equal weight keep their registration order
			$order = array_flip( self::GROUPS );
			uasort( $panels, static fn( array $a, array $b ): int => [ $order[$a['group']], $a['weight'] ] <=> [ $order[$b['group']], $b['weight'] ] );

			$appData['./_admin/panels'] = [ $cacheKey => $panels ];

			return $panels;
		}

		/**
		 *	Give every active feature that has a panel and declares settings a
		 *	Settings tab in that panel - the form the Features panel would
		 *	otherwise show (see \Nino\Modules\Features\Settings). The entries
		 *	are built here rather than by _entry(): the class is one for all
		 *	of them, and a static nav() cannot answer a uri per feature. So
		 *	the uri is checked against $taken by hand, and the entry carries
		 *	what the Features panel brings - its words and its permission,
		 *	its group and label ('system', so the Roles list keeps offering
		 *	that permission where it always was) - while its script is
		 *	bundled through \Nino\Modules\Features\Admin::assets()
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$panels			(reference) The registry under construction, uri => entry
		 *	@param		array 		$taken				uri => class, everything registered so far
		 *
		 *	@return 	void
		 */
		private static function _attachSettings( array &$appData, array &$panels, array $taken ): void {

			// Reading the features reads every manifest below features/, which
			// a registry without a feature's panel has no reason to do
			$featurePanels = array_filter( $panels, static fn( array $panel ): bool => self::_isFeaturePanel( $panel['class'] ) === true );

			if( $featurePanels === [] )
				return;

			foreach( \Nino\Features::all( $appData ) as $feature ) {

				if( $feature['active'] !== true || $feature['settings'] === [] )
					continue;

				$dir = realpath( $feature['dir'] );

				if( $dir === false )
					continue;

				foreach( $featurePanels as $uri => $panel ) {

					$file = self::_classFile( $panel['class'] );

					// The feature's first panel, by the same test that tells a
					// feature's panel apart (see _isFeaturePanel())
					if( $file === false || str_starts_with( $file, $dir. DIRECTORY_SEPARATOR ) === false )
						continue;

					$tabUri = $uri. '-settings';

					if( isset( $taken[$tabUri] ) === true ) {
						trigger_error( 'Settings tab of feature \''. $feature['key']. '\' wants uri \''. $tabUri. '\', already taken by '. $taken[$tabUri], E_USER_WARNING );
						break;
					}

					// The name the tab has in an address is one screen of the panel's only
					$name = \Nino\AdminAddress::tab( $uri, $tabUri );

					if( $name === $uri || in_array( $name, array_column( $panels[$uri]['tabs'], 'addressTab' ), true ) === true ) {
						trigger_error( 'Settings tab of feature \''. $feature['key']. '\' has the name \''. $name. '\' in an address, which another screen of the panel has', E_USER_WARNING );
						break;
					}

					$tab = [
						'class'		=> \Nino\Modules\Features\Settings::class,
						'uri'			=> $tabUri,
						'label'		=> '/_admin/nav/features',
						'tab'			=> '/_admin/features/tab/settings',
						'weight'	=> 1000,
						'group'		=> 'system',
						'perm'		=> \Nino\Modules\Features\Settings::perm(),
						'scope'		=> '',
						'door'		=> '',
						'panes'		=> [ \Nino\Modules\Features\Settings::MOUNT_PREFIX. $feature['key'] ],
						'template'=> '',
						'layout'	=> $panel['layout'],
						'head'		=> true,
						'icon'		=> '',
						'assets'	=> [],
						'text'		=> \Nino\Modules\Features\Settings::text(),
						'manual'	=> [],
						'manualFeature'	=> '',
						'tabs'		=> [],
						'parent'	=> $uri,
						'own'			=> true,
						'addressTab'	=> $name,
						'core'		=> $panel['core'],
						'feature'	=> $feature['key'],
					];

					$panels[$uri]['tabs'][$tabUri] = $tab;
					uasort( $panels[$uri]['tabs'], static fn( array $a, array $b ): int => $a['weight'] <=> $b['weight'] );

					break;
				}
			}
		}

		/**
		 *	Give a panel a feature brought the manual of its feature, where it
		 *	has none of its own: the one the feature's manifest carries, which
		 *	the Features panel shows to the people who develop with the feature
		 *	and the panel's "?" shows to the people who work with it. Which
		 *	feature a panel belongs to is told the way a feature's panel is told
		 *	apart (see _isFeaturePanel()) - its class file lies below the
		 *	feature's directory - and a feature whose manifest says nothing
		 *	about its use gives its panel no "?"
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$panels			(reference) The registry under construction, uri => entry
		 *
		 *	@return 	void
		 */
		private static function _attachManuals( array &$appData, array &$panels ): void {

			// Reading the features reads every manifest below features/, which a
			// registry without a feature's panel has no reason to do
			$featurePanels = array_filter( $panels, static fn( array $panel ): bool => $panel['manual'] === [] && self::_isFeaturePanel( $panel['class'] ) === true );

			if( $featurePanels === [] )
				return;

			foreach( \Nino\Features::all( $appData ) as $feature ) {

				if( $feature['active'] !== true || \Nino\Features::hasManual( $feature['manual'] ?? '' ) === false )
					continue;

				$dir = realpath( $feature['dir'] );

				if( $dir === false )
					continue;

				foreach( $featurePanels as $uri => $panel ) {

					$file = self::_classFile( $panel['class'] );

					if( $file !== false && str_starts_with( $file, $dir. DIRECTORY_SEPARATOR ) === true )
						$panels[$uri]['manualFeature'] = $feature['key'];
				}
			}
		}

		/**
		 *	The file a panel class was loaded from, as realpath() has it
		 *
		 *	@param		string		$class				A validated panel class name
		 *
		 *	@return 	string|false								false for a class that is not there, or not in a file
		 */
		private static function _classFile( string $class ): string|false {

			try {
				$file = ( new \ReflectionClass( $class ) )->getFileName();
			} catch( \ReflectionException ) {
				return false;
			}

			return is_string( $file ) === true ? realpath( $file ) : false;
		}

		/**
		 *	Whether a pane has a manual to open: handles of its own, or the
		 *	manual of its feature (see _attachManuals())
		 *
		 *	@param		array 		$panel				A registry entry
		 *
		 *	@return 	bool
		 */
		public static function hasManual( array $panel ): bool {

			return $panel['manual'] !== [] || $panel['manualFeature'] !== '';
		}

		/**
		 *	One panel class read into its registry entry, or null with a
		 *	warning naming what is wrong with it - a module must never be
		 *	able to replace a core screen by picking its name, and a class
		 *	missing actions() or nav() must not take the tool down
		 *
		 *	@param		mixed 		$class				What a module answered - a class name, hopefully
		 *	@param		array 		$taken				uri => class, everything registered so far
		 *
		 *	@return 	array|null
		 */
		private static function _entry( mixed $class, array $taken ): ?array {

			if( is_string( $class ) === false || method_exists( $class, 'actions' ) === false || method_exists( $class, 'nav' ) === false ) {
				trigger_error( 'Panel '. ( is_string( $class ) === true ? $class : gettype( $class ) ). ' needs actions() and nav()', E_USER_WARNING );
				return null;
			}

			$nav = (array) $class::nav();
			$uri = (string) ( $nav[0] ?? '' );

			if( preg_match( '/^[a-z][a-z0-9-]*$/', $uri ) !== 1 ) {
				trigger_error( 'Panel '. $class. ' has no usable nav uri', E_USER_WARNING );
				return null;
			}

			if( isset( $taken[$uri] ) === true ) {
				trigger_error( 'Panel '. $class. ' wants uri \''. $uri. '\', already taken by '. $taken[$uri], E_USER_WARNING );
				return null;
			}

			// An asset path reaches a <script src> or a bundle list:
			// project-relative, no traversal, only the two kinds of file
			// a panel can bring. A file that is not there is kept in the
			// list (the bundler skips it) but named: a panel whose script
			// silently never loads is a pane that stays empty, and the
			// warning is the only thing that says why
			$assets = [];
			if( method_exists( $class, 'assets' ) === true )
				foreach( (array) $class::assets() as $asset ) {

					// Named rather than dropped in silence: a panel whose
					// asset path does not take the documented shape - the ''
					// Panels::relative() answers for a path it cannot place,
					// above all - used to disappear here without a word, and
					// an empty pane with no line in the log is the hardest
					// kind of nothing to chase
					if( is_string( $asset ) === false || preg_match( '#^/[A-Za-z0-9_./-]+\.(js|css)$#', $asset ) !== 1 || str_contains( $asset, '..' ) === true ) {
						trigger_error( 'Panel '. $class. ' names an asset that is not a project path: \''. ( is_string( $asset ) === true ? $asset : gettype( $asset ) ). '\'', E_USER_WARNING );
						continue;
					}

					// The features directory may sit outside the project (see
					// Panels::relative()), so an asset below it is checked
					// where Filesystem resolves it rather than under the
					// project root
					$onDisk = str_starts_with( $asset, \Nino\Filesystem::FEATURES_DIR. '/' ) === true
						? \Nino\Features::dir(). substr( $asset, strlen( \Nino\Filesystem::FEATURES_DIR ) )
						: Admin::ROOT. $asset;

					if( is_file( $onDisk ) === false )
						trigger_error( 'Panel '. $class. ' names an asset that does not exist: '. $asset, E_USER_WARNING );

					$assets[] = $asset;
				}

			$panes = [ $uri. '-list' ];
			if( method_exists( $class, 'panes' ) === true )
				$panes = array_values( array_filter( (array) $class::panes(), static fn( mixed $pane ): bool => is_string( $pane ) === true && preg_match( '/^[a-z][a-z0-9-]*$/', $pane ) === 1 ) );

			// A template reaches the [template] shortcode: project-relative,
			// no traversal, and only ever a path - the shortcode adds .tpl
			$template = method_exists( $class, 'template' ) === true ? (string) $class::template() : '';
			if( $template !== '' && ( preg_match( '#^/[A-Za-z0-9_./-]+$#', $template ) !== 1 || str_contains( $template, '..' ) === true ) ) {
				trigger_error( 'Panel '. $class. ' names an unusable template path', E_USER_WARNING );
				$template = '';
			}

			$layout = method_exists( $class, 'layout' ) === true ? (string) $class::layout() : 'page';
			if( in_array( $layout, [ 'page', 'workspace' ], true ) === false )
				$layout = 'page';

			// Whether the pane opens with the head that names it (see
			// panesHtml()). Every panel unless it says otherwise: a work
			// surface, which names itself in its context bar, is one that does
			$head = method_exists( $class, 'head' ) === true ? (bool) $class::head() : true;

			// The handles of the panel's manual, in the order its "?" shows them
			// (see Admin::manual()): slugs, each once. One that is none is named
			// rather than dropped in silence, like an asset path that is not
			// one - a manual with an entry missing is the hardest kind of
			// nothing to chase
			$manual = [];
			if( method_exists( $class, 'manual' ) === true )
				foreach( (array) $class::manual() as $handle ) {

					if( is_string( $handle ) === false || preg_match( '/^[a-z][a-z0-9-]*$/', $handle ) !== 1 || in_array( $handle, $manual, true ) === true ) {
						trigger_error( 'Panel '. $class. ' names a manual entry that is no handle, or names it twice: \''. ( is_string( $handle ) === true ? $handle : gettype( $handle ) ). '\'', E_USER_WARNING );
						continue;
					}

					$manual[] = $handle;
				}

			// An icon is markup a panel class ships - trusted code, but
			// held to one shape: an inline svg and nothing that runs
			$icon = method_exists( $class, 'icon' ) === true ? trim( (string) $class::icon() ) : '';
			if( $icon !== '' && ( str_starts_with( $icon, '<svg' ) === false || stripos( $icon, '<script' ) !== false || stripos( $icon, 'on' ) !== false && preg_match( '/\son[a-z]+\s*=/i', $icon ) === 1 ) )
				$icon = '';

			// A panel a feature brought sits in 'features', always - see
			// self::_isFeaturePanel(). The group its nav() names is not read
			// for it, so there is no warning whether it names a group, none
			// or a word that is no group, and a feature written against
			// another kernel keeps working. The rail stays readable with a
			// dozen features in it, an editor granted that one group finds
			// every feature's panel there, and no feature can pick its way
			// between the kernel's own screens. Any other panel naming
			// 'features' is refused exactly like an unknown group: the value
			// a panel names is never trusted to place itself in a group only
			// a feature may sit in. The entry is not even cast for a feature's
			// panel: whatever stands there is left alone
			if( self::_isFeaturePanel( $class ) === true ) {
				$group = 'features';
			} else {
				$group = (string) ( $nav[3] ?? 'content' );
				if( in_array( $group, self::GROUPS, true ) === false || $group === 'features' ) {
					trigger_error( 'Panel '. $class. ' names an unknown nav group \''. $group. '\'', E_USER_WARNING );
					$group = 'content';
				}
			}

			$label = (string) ( $nav[1] ?? $uri );

			return [
				'class'		=> $class,
				'uri'			=> $uri,
				'label'		=> $label,
				// What the tab strip calls it when the panel is one of
				// several in a pane - the nav label unless tab() says otherwise
				'tab'			=> method_exists( $class, 'tab' ) === true ? (string) $class::tab() : $label,
				'weight'	=> (int) ( $nav[2] ?? 50 ),
				'group'		=> $group,
				'perm'		=> method_exists( $class, 'perm' ) === true ? (string) $class::perm() : '',
				'scope'		=> self::_scope( $class ),
				'door'		=> '',
				'panes'		=> $panes,
				'template'=> $template,
				'layout'	=> $layout,
				'head'		=> $head,
				'icon'		=> $icon,
				'assets'	=> $assets,
				'text'		=> method_exists( $class, 'text' ) === true ? (string) $class::text() : '',
				'manual'	=> $manual,
				// The feature whose manifest manual the panel shows where it has
				// none of its own - set once the features are known (see
				// _attachManuals())
				'manualFeature'	=> '',
				'tabs'		=> [],
				'parent'	=> '',
				// Whether the panel's own screen is on offer - false once
				// visiblePanels() found the account lacks its permission but
				// holds one of its tabs'
				'own'			=> true,
				// The name the screen has in an address (see address()): a
				// panel's own screen is named like the panel, a tab's name is
				// set by collect() from the panel it sits on
				'addressTab'	=> $uri,
			];
		}

		/**
		 *	The scope() a panel or tab names, read as a fixed string like its
		 *	perm(): the prefix of an area ('/_admin/builder/'), beginning and
		 *	ending with a slash and lying under '/_admin/'. A value of another
		 *	shape is a warning and the tab is treated as having no scope
		 *
		 *	@param		string		$class				The panel class
		 *
		 *	@return 	string										The scope, '' for none
		 */
		private static function _scope( string $class ): string {

			if( method_exists( $class, 'scope' ) === false )
				return '';

			$scope = $class::scope();

			if( $scope === '' )
				return '';

			if( is_string( $scope ) === false || preg_match( '#^/_admin/[A-Za-z0-9_./-]*/$#', $scope ) !== 1 || str_contains( $scope, '..' ) === true || str_contains( $scope, '//' ) === true ) {
				trigger_error( 'Panel '. $class. ' names a scope() that is no area below /_admin/: \''. ( is_string( $scope ) === true ? $scope : gettype( $scope ) ). '\'', E_USER_WARNING );
				return '';
			}

			return $scope;
		}

		/**
		 *	Whether $class is a panel one of the kernel's own modules brings -
		 *	its class file lies below the directory of the kernel's modules
		 *	(\Nino\Modules), the way a feature's lies below the features
		 *	directory (see _isFeaturePanel()). Whatever a module answered that
		 *	is no class at all is no kernel panel; _entry() says what is wrong
		 *	with it
		 *
		 *	@param		mixed 		$class				What a module answered - a class name, hopefully
		 *
		 *	@return 	bool
		 */
		private static function _isKernelPanel( mixed $class ): bool {

			if( is_string( $class ) === false || class_exists( $class ) === false )
				return false;

			$file = realpath( (string) ( new \ReflectionClass( $class ) )->getFileName() );
			$dir 	= realpath( dirname( (string) ( new \ReflectionClass( \Nino\Modules::class ) )->getFileName() ) );

			return $file !== false && $dir !== false && str_starts_with( $file, $dir. DIRECTORY_SEPARATOR );
		}

		/**
		 *	Whether $class is a panel a feature brought - its class file
		 *	lies below \Nino\Features::dir(), the same test that tells a
		 *	feature's own class apart from a kernel or app/ one, since both
		 *	shapes are otherwise the same class-with-static-methods.
		 *	realpath() on both sides so a symlinked checkout still compares
		 *	correctly, and a directory that does not (yet) exist - a
		 *	checkout ships none - simply never matches.
		 *
		 *	@param		string		$class				A validated panel class name
		 *
		 *	@return 	bool
		 */
		private static function _isFeaturePanel( string $class ): bool {

			try {
				$file = ( new \ReflectionClass( $class ) )->getFileName();
			} catch( \ReflectionException ) {
				return false;
			}

			if( is_string( $file ) === false )
				return false;

			$file = realpath( $file );
			$dir 	= realpath( \Nino\Features::dir() );

			if( $file === false || $dir === false )
				return false;

			return str_starts_with( $file, $dir. DIRECTORY_SEPARATOR );
		}

		/**
		 *	The navigation, one link per panel under its group's heading -
		 *	rendered here rather than written into the shell template, which
		 *	is what lets a module's panel appear without touching the shell.
		 *	The link ids follow the convention the tool always had
		 *	(admin-nav-<uri>); data-panel is what the shell script reads, and
		 *	the link is a real one (href="#<uri>"): the script answers a plain
		 *	click, a new tab or a copied link opens the panel on its own. A
		 *	heading is a button that folds the links under it (see
		 *	Nino.admin.navGroups) and is only rendered when more than one group
		 *	is on screen: an account that sees content alone gets a plain list
		 *
		 *	@param		array 		$panels				A registry, see collect() - already filtered to what the account may see
		 *
		 *	@return 	string
		 */
		public static function navHtml( array $panels ): string {

			$groups = array_unique( array_column( $panels, 'group' ) );
			$html 	= '';
			$open 	= '';

			foreach( $panels as $panel ) {

				if( count( $groups ) > 1 && $panel['group'] !== $open ) {
					$open = $panel['group'];
					$html .= str_replace(
						[ '[[group]]', '[[label]]' ],
						[ $open, '[[/_admin/nav/group/'. $open. ']]' ],
						self::$html['nav-group']
					);
				}

				$icon = ( $panel['icon'] !== '' )
					? $panel['icon']
					: str_replace( '[[initial]]', self::initial( $panel['label'] ), self::$html['nav-initial'] );

				$html .= str_replace(
					[ '[[uri]]', '[[layout]]', '[[icon]]', '[[label]]' ],
					[ $panel['uri'], $panel['layout'], $icon, self::label( $panel['label'] ) ],
					self::$html['nav-link']
				);
			}

			return $html;
		}

		/**
		 *	The letter that stands in for a panel without an icon on the
		 *	folded rail - a fill key's last segment, else the label's first
		 *	character
		 *
		 *	@param		string		$label				Fill key or literal text
		 *
		 *	@return 	string
		 */
		public static function initial( string $label ): string {

			$word = str_starts_with( $label, '/' ) === true ? (string) substr( $label, strrpos( $label, '/' ) + 1 ) : $label;

			return htmlspecialchars( mb_strtoupper( mb_substr( trim( $word ), 0, 1 ) ), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8' );
		}

		/**
		 *	A file's project-relative path, the form every path a panel
		 *	answers takes - so a panel says where its files are from where
		 *	its class is, and moves with its module:
		 *
		 *	  Panels::relative( dirname( __DIR__ ). '/assets/admin.js' )
		 *
		 *	The features directory is the second root this answers for. A
		 *	project may point NINO_FEATURES_DIR outside the project root -
		 *	index.php documents that, and Filesystem addresses everything
		 *	under it by the virtual '/features' prefix either way. A feature
		 *	panel writing the exact line the manuals tell it to write got ''
		 *	back there, and '' is dropped: its assets never reached the page
		 *	and its text() was never read, so the pane was a blank mount point
		 *	and every label a raw fill key, with nothing in the log saying why.
		 *
		 *	@param		string		$absolute			An absolute path inside the project, or below the features directory
		 *
		 *	@return 	string										'' when the path is inside neither
		 */
		public static function relative( string $absolute ): string {

			$features = realpath( \Nino\Features::dir() );

			if( $features !== false && str_starts_with( $absolute, $features. '/' ) === true )
				return \Nino\Filesystem::FEATURES_DIR. str_replace( '\\', '/', substr( $absolute, strlen( $features ) ) );

			$root = dirname( __DIR__ );

			if( str_starts_with( $absolute, $root. '/' ) === false )
				return '';

			return str_replace( '\\', '/', substr( $absolute, strlen( $root ) ) );
		}

		/**
		 *	The content panes, one per panel - the other half of navHtml().
		 *	A pane opens with its head - the panel's name, and beside it the
		 *	strip of tab buttons where the panel has tabs (see collect()) -
		 *	and holds the mount points the panel's own script renders into,
		 *	or its template included whole; a panel with tabs holds one tab
		 *	pane per tab, its own screen first. The strip is only rendered
		 *	when there is more than one tab to choose from, the head's title
		 *	only for a panel that has not answered head() false - and a
		 *	panel that has, but has tabs, keeps the head for its strip.
		 *	Every pane and tab pane starts hidden; the shell script shows the
		 *	selected ones. The pane carries the panel's layout as data-layout
		 *	for a stylesheet; the script reads it off the nav link (see navHtml())
		 *
		 *	@param		array 		$panels				A registry, see collect() - already filtered to what the account may see
		 *
		 *	@return 	string
		 */
		public static function panesHtml( array $panels ): string {

			$html = '';

			foreach( $panels as $panel ) {

				$content	= '';
				$strip		= '';

				if( $panel['tabs'] === [] )
					$content = self::_paneContent( $panel );
				else {

					$tabs = ( $panel['own'] === true ? [ $panel['uri'] => $panel ] : [] ) + $panel['tabs'];

					// One tab is no strip: an account holding a single tab's
					// permission gets that pane and nothing to switch with
					if( count( $tabs ) > 1 ) {
						$buttons = '';
						foreach( $tabs as $tab )
							$buttons .= str_replace(
								[ '[[uri]]', '[[label]]' ],
								[ $tab['uri'], self::label( $tab['tab'] ) ],
								self::$html['tab-button']
							);
						$strip = str_replace( '[[content]]', $buttons, self::$html['tab-bar'] );
					}

					$paneHtml = count( $tabs ) > 1 ? self::$html['tab-pane'] : self::$html['tab-pane-lone'];

					foreach( $tabs as $tab )
						$content .= str_replace(
							[ '[[uri]]', '[[addressTab]]', '[[content]]' ],
							[ $tab['uri'], $tab['addressTab'], self::_paneContent( $tab ) ],
							$paneHtml
						);
				}

				// The head: the name, the strip beside it, the actions slot and
				// the "?" of the panel's manual at its end. A panel without a
				// name of its own still gets the row when there is a strip to
				// hold - the shell script looks for a strip in the head and
				// nowhere else - and one with a manual and nothing else to put
				// in a head, the Dashboard, a row for the "?" alone
				$title	= $panel['head'] === true ? str_replace( '[[label]]', self::label( $panel['label'] ), self::$html['head-title'] ) : '';
				$manual	= self::hasManual( $panel ) === true ? str_replace( '[[uri]]', $panel['uri'], self::$html['head-manual'] ) : '';
				$head		= $title === '' && $strip === ''
					? ( $manual === '' ? '' : str_replace( '[[manual]]', $manual, self::$html['head-bare'] ) )
					: str_replace( [ '[[title]]', '[[tabs]]', '[[manual]]' ], [ $title, $strip, $manual ], self::$html['head'] );

				$html .= str_replace(
					[ '[[uri]]', '[[layout]]', '[[head]]', '[[content]]' ],
					[ $panel['uri'], $panel['layout'], $head, $content ],
					self::$html['pane']
				);
			}

			return $html;
		}

		/**
		 *	What one panel renders into: its template, or its mount points
		 *
		 *	@param		array 		$panel				A registry entry
		 *
		 *	@return 	string
		 */
		private static function _paneContent( array $panel ): string {

			if( $panel['template'] !== '' )
				return '[template '. $panel['template']. ']';

			$html = '';
			foreach( $panel['panes'] as $pane )
				$html .= str_replace( '[[id]]', $pane, self::$html['mount'] );

			return $html;
		}

		/**
		 *	A nav label as it goes into the shell markup: a fill key wrapped
		 *	for the fill pass, literal text escaped for html and against the
		 *	bracket syntax that same pass would otherwise read
		 *
		 *	@param		string		$label				Fill key ('/_admin/nav/x') or literal text
		 *
		 *	@return 	string
		 */
		public static function label( string $label ): string {

			if( str_starts_with( $label, '/' ) === true )
				return '[['. $label. ']]';

			return str_replace( [ '[', ']' ], [ '&#91;', '&#93;' ], htmlspecialchars( $label, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8' ) );
		}
	}

	/**
	 *	Nino							A compact filesystembased php framework
	 *	Recovery					The way back in when the accounts are what is broken: a
	 *											second secret, set by the wizard's last step and kept under
	 *											private/.auth/ - outside config.php, so a Restore cannot roll
	 *											it back, and outside every tool folder, so an update cannot
	 *											take it along. _admin/recovery.php verifies it (rate-limited,
	 *											one shared counter) and offers three things: restoring a
	 *											backup - from the list or from a file; the one place that takes
	 *											the key of an archive of another project, typed for that restore
	 *											alone -, setting the password of an account that exists, and
	 *											creating an account with full access. The workbench asks
	 *											for it in one place only: the Recovery password tab of the
	 *											Users pane changes it, with the old one (see change()), on
	 *											the same counter.
	 *
	 *	@package					Dape/Nino
	 *	@author						David Perchermeier <mail@dape.io>
	 *	@link							https://github.com/dapeio/nino
	 */
	class Recovery {

		// Where the secret's hash lives, relative to the content directory
		// (see \Nino\Filesystem::getContentPath()). The wizard's last step
		// writes it; hash() reads it
		public const string PASSWORD_PATH = '/.auth/pw.php';

		/*	The hash nothing ever verifies against, for an installation that has
			none of its own, is \Nino\Auth::decoyHash(): the hash of 32 random bytes nobody
			kept, made with PASSWORD_DEFAULT by the php that runs, so that its cost is the
			cost of the hash set() writes now.

			password_verify() is where the time goes - bcrypt at this php's
			default cost is around 220 ms here - and '$hash !== null &&
			password_verify(...)' short-circuits, so an installation without a
			recovery password answered instantly while one with it took a fifth
			of a second. That difference is readable over any network by an
			unauthenticated caller, and the docblock on verify() has claimed
			since it was written that it is not there.

			It is no constant: the cost password_hash() takes moved with php 8.4,
			and a constant made for one php is dearer or cheaper than the hashes
			another stores. It is kept in a file, made once for the installation and
			again where the php would make it differently, and no password_hash() runs in
			a rejection that finds it - tests/admin-system-smoke.php holds all of that	*/

		// The attempt counter, next to the credential it guards. A virtual
		// path (see \Nino\Filesystem::CONTENT_DIR), so it goes through
		// mutate() and keeps its lock - two concurrent wrong attempts must
		// not both read the same "tries" and each write back the same +1
		private const string LOCKOUT_PATH = \Nino\Filesystem::CONTENT_DIR. '/.auth/lockout.json';

		// The stub that file is wrapped in - a php file that 403s and exits
		// before it ever returns the hash, so it stays useless even where a
		// webserver happily serves it. The one definition is the kernel's
		// (\Nino\Backup\Seal): the backup archives and their key copy
		// (\Nino\Modules\Backups and its panel) and the activity log
		// (\Nino\Modules\Logs\Admin) are wrapped in it too
		public const string STUB_PREFIX = \Nino\Backup\Seal::STUB_PREFIX;
		public const string STUB_SUFFIX = \Nino\Backup\Seal::STUB_SUFFIX;

		private const int MAX_TRIES = 5;
		private const int COOLDOWN = 3600;

		// The session flag recovery.php sets once the secret was verified
		public const string SESSION_KEY = './nino/admin/recovery';

		// Who the activity log names for what this door does: nobody is signed in
		// here, the secret is what opened it
		private const string LOG_ACTOR = 'recovery.php';

		// The shortest password the workbench accepts, for every account and for
		// this secret - the wizard and the Users panel read it from here
		public const int MIN_PW_LENGTH = \Nino\Auth::PASSWORD_MIN_UNITS;

		/**
		 *	Register recovery.php's own route pair - the file is its own
		 *	entry point, so nothing the workbench registers applies here
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	void
		 */
		public static function init( array &$appData ): void {

			$appData['/nino/http/routes']['GET://_admin/recovery.php'] = [
				'uri' 				=> '/_admin/recovery.php',
				'body'				=> '[template /_admin/templates/page-recovery]',
				'statusCode'	=> 200
			];
			$appData['/nino/http/routes']['POST://_admin/recovery.php'] = [ 'uri' => '/_admin/recovery.php' ];

			\Nino\Callbacks::registerCallback( $appData, '/nino/http/response/GET://_admin/recovery.php', 	[ self::class, 'handleGet' ] );
			\Nino\Callbacks::registerCallback( $appData, '/nino/http/response/POST://_admin/recovery.php', [ self::class, 'handlePost' ] );
		}

		/**
		 *	Tell the page whether the gate is open - the one thing it renders
		 *	differently - and the length a password has to have. The tools'
		 *	markup is in the page either way; what they do is guarded
		 *	server-side by handlePost()
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function handleGet( array &$appData, array &$request ): void {

			// The length a password must have and the most bytes it may have, for the forms that name them: the page cannot ask a text file, which may be what is broken
			\Nino\Html::addFills( $appData, [
				'[[/_admin/recovery/open]]'					=> self::isOpen( $appData ) === true ? '1' : '0',
				'[[/_admin/recovery/min-password]]'	=> (string) self::MIN_PW_LENGTH,
				'[[/_admin/recovery/max-password]]'	=> (string) \Nino\Auth::PASSWORD_MAX_BYTES,
			], '*' );
		}

		/**
		 *	Dispatch recovery.php's seven actions: login opens the gate, the
		 *	other six need it open. Same one-route/$_POST['action'] shape as
		 *	Admin::handlePost(), deliberately without the panel registry -
		 *	this runs when config.php may be the very thing that is broken
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		public static function handlePost( array &$appData, array &$request ): void {

			if( $request['/nino/http/response']['statusCode'] !== 200 )
				return;

			// A non-string action is no action, as in Admin::handlePost(): cast,
			// 'action[]=x' is an "Array to string conversion" - fatal here, ie. a
			// 500 for anybody who has fetched this page and its token
			$action = is_string( $_POST['action'] ?? null ) === true ? $_POST['action'] : '';
			$data 	= Admin::postData();

			if( $action === 'recovery/login' ) {

				$status = self::verify( $appData, Admin::postString( $data, 'password' ) );

				if( $status !== 200 ) {
					\Nino\Http::fail( $request, $status, $status === 429 ? 'too many attempts' : 'wrong password', $status === 429 ? 'recovery_tries' : 'recovery_wrong' );
					return;
				}

				// Same fixation defence as a login through Auth, and the same
				// reason for going through startSession() first: the session
				// this rotates may not have been started yet
				if( \Nino\Runtime::startSession( $appData ) === true )
					session_regenerate_id( true );
				\Nino\Csrf::rotateToken( $appData );
				\Nino\Runtime::setSessionValue( $appData, self::SESSION_KEY, true );
				\Nino\Http::ok( $request );
				return;
			}

			if( self::isOpen( $appData ) === false ) {
				\Nino\Http::fail( $request, 401, 'not logged in', 'recovery_closed' );
				return;
			}

			switch( $action ) {

				case 'recovery/logout':
					\Nino\Runtime::unsetSessionValue( $appData, self::SESSION_KEY );
					\Nino\Csrf::rotateToken( $appData );
					\Nino\Http::ok( $request );
					return;

				case 'recovery/list':
					// No Backups module, no backups to offer - the page then
					// has the two account forms alone, which are the half that
					// need nothing but this file (see \Nino\Admin\Admin::record())
					\Nino\Http::ok( $request, [
						'dates' => class_exists( '\\Nino\\Modules\\Backups\\Admin' ) === true ? \Nino\Modules\Backups\Admin::dates( $appData ) : [],
						'users' => array_keys( $appData['/nino/auth/user'] ?? [] ),
						// The largest file the server takes in an upload, 0 where php names none
						'uploadLimit' => \Nino\Images::limits()['php']
					] );
					return;

				case 'recovery/restore':
					$date = Admin::postString( $data, 'date' );
					// Asked first: the date check below reads a constant of the
					// module, and a delivery without it has to be told 501 here
					// rather than fall over that read
					if( class_exists( '\\Nino\\Modules\\Backups\\Admin' ) === false ) {
						\Nino\Http::fail( $request, 501, 'no backups module', 'recovery_no_backups' );
						return;
					}
					// The same shapes the panel offers, snapshots included (see
					// \Nino\Modules\Backups\Admin::ID_PATTERN): recovery.php is
					// the door that is open when nothing else is, so the way
					// back out of a wrong restore has to fit through it too
					if( preg_match( \Nino\Modules\Backups\Admin::ID_PATTERN, $date ) !== 1 ) {
						\Nino\Http::fail( $request, 400, 'invalid date', 'recovery_date' );
						return;
					}
					// An archive of another project is opened with the key it was made with, which is typed
					// here and nowhere else: the key of this project opens the rest
					$typed = self::_typedKey( $appData, $request, $data );
					if( $typed === false )
						return;
					$notice = null;
					$result = \Nino\Modules\Backups\Admin::restore( $appData, $date, $notice, $typed );
					self::_restored( $appData, $request, $date, $typed, $result, $notice );
					return;

				case 'recovery/restore-file':
					// The archive itself and its key, in one request: nothing of either is kept after it. The
					// way for a project that has no archive of its own to restore - the one that was installed
					// to take the place of a lost one - without a way to put a file where the list can see it
					if( class_exists( '\\Nino\\Modules\\Backups\\Admin' ) === false ) {
						\Nino\Http::fail( $request, 501, 'no backups module', 'recovery_no_backups' );
						return;
					}
					$failure = Admin::uploadError( $_FILES['file'] ?? null );
					if( $failure !== null ) {
						\Nino\Http::fail( $request, $failure['status'], $failure['error'], $failure['code'], $failure['params'] );
						return;
					}
					$typed = self::_typedKey( $appData, $request, $data );
					if( $typed === false )
						return;
					if( $typed === null ) {
						\Nino\Http::fail( $request, 400, 'the recovery key is missing', 'backups_key_missing' );
						return;
					}
					$notice = null;
					$result = \Nino\Modules\Backups\Admin::restoreFile( $appData, (string) $_FILES['file']['tmp_name'], $typed, $notice );
					self::_restored( $appData, $request, 'uploaded archive', $typed, $result, $notice );
					return;

				case 'recovery/reset':
					self::_reset( $appData, $request, $data );
					return;

				case 'recovery/create':
					self::_create( $appData, $request, $data );
					return;
			}

			\Nino\Http::fail( $request, 404, 'unknown action', 'recovery_action' );
		}

		// The key attempts: the one counter of a typed archive key, for every client together. A key is
		// 256 bits and is not guessed; what the counter holds back is the work of a wrong one, which is
		// reading an archive whole, and a door that has been opened to somebody who is not the owner
		private const string KEY_COUNTER = 'recovery-key';
		private const int KEY_TRIES = 10;
		private const int KEY_WINDOW = 3600;

		/**
		 *	The key somebody typed for an archive, as the 32 bytes it is, or nothing where none was posted.
		 *	Spaces and line breaks are ignored - it is copied from a file or from a screen - and what is left
		 *	must be what the key is made of: 44 characters of base64, ending in '='. A key that is none is
		 *	refused with 400 and costs no attempt; a key that is one is counted (KEY_COUNTER) before it is
		 *	tried, and the answer for too many is 429. The typed key is never kept, never written to the
		 *	activity log and never answered
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *	@param		array 		$data					The posted payload
		 *
		 *	@return 	string|null|false						The raw key; null where none was posted; false where it answered (400 or 429)
		 */
		private static function _typedKey( array &$appData, array &$request, array $data ): string|null|false {

			$typed = (string) preg_replace( '/\s+/', '', Admin::postString( $data, 'key' ) );

			if( $typed === '' )
				return null;

			$raw = preg_match( '~^[A-Za-z0-9+/]{43}=$~D', $typed ) === 1 ? base64_decode( $typed, true ) : false;

			if( $raw === false || strlen( $raw ) !== 32 ) {
				\Nino\Http::fail( $request, 400, 'this is no recovery key: it is 44 characters long and ends in =', 'backups_key_format' );
				return false;
			}

			if( \Nino\Feature::count( $appData, self::KEY_COUNTER, 'recovery', self::KEY_TRIES, self::KEY_WINDOW ) === false ) {
				\Nino\Http::fail( $request, 429, 'too many attempts with a recovery key - try again later', 'backups_key_tries' );
				return false;
			}

			return $raw;
		}

		/**
		 *	What a restore answers, for the one that was made from the list and for the one from a file: the
		 *	line of the activity log (the archive's name, never the key), then the failure or the success. A
		 *	key that opened the archive and restored it lets the counter go
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *	@param		string		$name					What the line says was restored
		 *	@param		string|null	$typed				The key that was typed, or null
		 *	@param		true|array	$result				What restore() answered
		 *	@param		array|null	$notice				The notice of an archive of another version of Nino
		 *
		 *	@return 	void
		 */
		private static function _restored( array &$appData, array &$request, string $name, ?string $typed, true|array $result, ?array $notice ): void {

			\Nino\Modules\Backups\Admin::recordRestore( $appData, self::LOG_ACTOR, $name, $result );

			// A restore that stopped halfway or was refused ends here; one that went through and left something out ends as one that succeeded does
			if( $result !== true && \Nino\Modules\Backups\Admin::wentThrough( $result ) === false ) {
				\Nino\Modules\Backups\Admin::fail( $request, $result );
				return;
			}

			if( $typed !== null )
				\Nino\Feature::forget( $appData, self::KEY_COUNTER, 'recovery' );

			// The files the restore removed that were made after the archive: their number has a line of its own, as it has when the panel restores
			if( ( $notice['removed'] ?? 0 ) > 0 )
				Admin::record( $appData, self::LOG_ACTOR, 'Restore Backup '. $name. ' removed '. $notice['removed']. ( $notice['removed'] === 1 ? ' file' : ' files' ). ' that '. ( $notice['removed'] === 1 ? 'was' : 'were' ). ' made after the archive (backups_restore_removed)' );

			if( $result !== true ) {
				\Nino\Modules\Backups\Admin::fail( $request, $result );
				$request['/nino/http/response']['body'] += ( $notice !== null ? [ 'notice' => $notice ] : [] );
				return;
			}

			// A backup of another version of Nino comes with the notice the
			// panel's answer has (see \Nino\Modules\Backups\Admin::apiRestore())
			\Nino\Http::ok( $request, [ 'restoredDate' => $name ] + ( $notice !== null ? [ 'notice' => $notice ] : [] ) );
		}

		/**
		 *	Whether this session has passed the secret
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	bool
		 */
		public static function isOpen( array &$appData ): bool {
			return \Nino\Runtime::getSessionValue( $appData, self::SESSION_KEY, false ) === true;
		}

		/**
		 *	Give an account that exists a new password. An address nobody
		 *	holds answers 404 and creates nothing - a typo must not become
		 *	an account with full access; _create() is the way to one. Logs
		 *	every session of the account out on the way, the same as changing
		 *	a password through the Users panel would not - a reset from here
		 *	is a takeover by whoever holds the secret - and lifts the lock
		 *	and the deactivation the account may be in: a recovered password
		 *	for a locked or deactivated developer that still does not get
		 *	anyone in would be no recovery. The account is the one config.php
		 *	holds at each step (see _asStored()): one that was deleted meanwhile is
		 *	404, and what another request changed on it stays
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *	@param		array 		$data					The posted payload
		 *
		 *	@return 	void
		 */
		private static function _reset( array &$appData, array &$request, array $data ): void {

			$mail = trim( Admin::postString( $data, 'mail' ) );
			$pw 	= Admin::postString( $data, 'pw' );

			if( self::_validateMailPw( $request, $mail, $pw ) === false )
				return;

			// Each write lets the lock of config.php go (see \Nino\Filesystem::mutate()), so every step - the new password, the
			// end of the sessions, the lift of the lock with the activation - asks for the account of the accounts the file holds,
			// under the lock, and writes before the lock is let go: what another request did to the account meanwhile stays.
			// The steps after the first go on only where the account at the address still holds the password the first one
			// set: an account that was deleted and made anew, another one renamed into the address, or a password that
			// somebody else set meanwhile is not the account that was reset, and nothing more is done to it
			$updated = null;

			if( self::_asStored( $appData, $mail, null, static fn( array &$appData ): array|false => \Nino\Auth::updateUser( $appData, $mail, $mail, $pw ), $updated ) === false ) {
				\Nino\Http::fail( $request, 404, 'unknown account', 'recovery_unknown_account' );
				return;
			}

			if( $updated === false ) {
				\Nino\Http::fail( $request, 500, 'could not update the account', 'recovery_update' );
				return;
			}

			// Written once the password is set, whatever the later steps find: the password is set from here on, and so is the line
			Admin::record( $appData, self::LOG_ACTOR, 'Reset Password '. $mail );

			$hash = (string) ( $updated['pw'] ?? '' );

			if( self::_asStored( $appData, $mail, $hash, static fn( array &$appData ): bool => \Nino\Auth::logoutAllSessions( $appData, $mail ) ) === false ) {
				self::_refuseChanged( $request );
				return;
			}

			// Lifting the lock of the account and activating it are one step, so that the activation is made on the accounts the
			// file holds when the lock is lifted
			$lifted = static function( array &$appData ) use ( $mail ): bool {

				if( \Nino\Auth::unlock( $appData, $mail ) === false )
					return false;

				if( \Nino\Auth::getUser( $appData, $mail )['status'] !== \Nino\Auth::STATUS_ACTIVE )
					\Nino\Auth::setStatus( $appData, $mail, true );

				return true;
			};
			$unlocked = null;

			if( self::_asStored( $appData, $mail, $hash, $lifted, $unlocked ) === false ) {
				self::_refuseChanged( $request );
				return;
			}

			if( $unlocked === false ) {
				\Nino\Http::fail( $request, 500, 'the password was set and every session ended, but the lock of the account could not be lifted', 'recovery_unlock' );
				return;
			}

			\Nino\Http::ok( $request, [ 'mail' => $mail, 'created' => false ] );
		}

		/**
		 *	The answer of a reset that stopped after it set the password: the account at the address is not the one it set it on
		 *	any more - deleted, made anew, or given a password by somebody else - and nothing more is done to it
		 *
		 *	@param		array 		&$request			(reference) Current server request
		 *
		 *	@return 	void
		 */
		private static function _refuseChanged( array &$request ): void {
			\Nino\Http::fail( $request, 409, 'the account was changed while its password was being set - repeat the reset', 'recovery_changed' );
		}

		/**
		 *	Run a step on an account under the lock of config.php, with the accounts the file holds as the accounts of this request
		 *	(see \Nino\Auth::lockAccounts()). An account the file does not hold - or, where a hash is named, one that does not
		 *	hold that password hash - is not touched and the step does not run. The lock is let go when the step is done,
		 *	whether it wrote (a write does that itself) or not
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$mail					The account
		 *	@param		string|null	$hash				The password hash the account has to hold, null for any
		 *	@param		callable	$step					function( array &$appData ): mixed - what it answers is put into $result
		 *	@param		mixed			&$result			(reference) What the step answered
		 *
		 *	@return 	bool										False when the file holds no such account
		 */
		private static function _asStored( array &$appData, string $mail, ?string $hash, callable $step, mixed &$result = null ): bool {

			if( \Nino\Auth::lockAccounts( $appData ) === false )
				\Nino\Runtime::fail( 'Recovery: could not lock config.php for writing.' );

			try {

				$stored = \Nino\Auth::getUser( $appData, $mail );

				if( $stored === false || ( $hash !== null && ( $stored['pw'] ?? '' ) !== $hash ) )
					return false;

				$result = $step( $appData );

				return true;
			}
			finally {
				\Nino\Filesystem::unlockFile( $appData, '/config.php' );
			}
		}

		/**
		 *	Create an account with full access: the case where every
		 *	developer account was deleted and there is nothing left to log
		 *	in with. Only on an explicit confirmation - the page asks before
		 *	it sends one - and never for an address that has an account
		 *	already, which _reset() is for: asked of the accounts config.php holds, under its lock
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array 		&$request			(reference) Current server request
		 *	@param		array 		$data					The posted payload
		 *
		 *	@return 	void
		 */
		private static function _create( array &$appData, array &$request, array $data ): void {

			$mail = trim( Admin::postString( $data, 'mail' ) );
			$pw 	= Admin::postString( $data, 'pw' );

			if( ( $data['confirm'] ?? false ) !== true ) {
				\Nino\Http::fail( $request, 400, 'confirmation required', 'recovery_confirm' );
				return;
			}

			if( self::_validateMailPw( $request, $mail, $pw ) === false )
				return;

			// Whether the address has an account is asked of the accounts config.php holds, under its lock,
			// and the account is written before the lock is let go: of two requests for one address one makes it
			if( \Nino\Auth::lockAccounts( $appData ) === false )
				\Nino\Runtime::fail( 'Recovery::_create(): could not lock config.php for writing.' );

			try {

				if( \Nino\Auth::getUser( $appData, $mail ) !== false ) {
					\Nino\Http::fail( $request, 409, 'account exists - use reset', 'recovery_exists' );
					return;
				}

				// Full access of its own, whatever the roles say - this is the
				// emergency path - and the Developer role beside it where config.php
				// holds one, so the account reads as what it is
				$roles = \Nino\AppData::stored( $appData, '/nino/auth/roles', [] );
				$appData['/nino/auth/roles'] = is_array( $roles ) === true ? $roles : [];
				$role = isset( $appData['/nino/auth/roles']['developer'] ) === true ? 'developer' : '';

				if( \Nino\Auth::insertUser( $appData, $mail, $pw, [ '/*' ], $role ) === false ) {
					\Nino\Http::fail( $request, 500, 'could not create the account', 'recovery_create' );
					return;
				}
			}
			finally {
				\Nino\Filesystem::unlockFile( $appData, '/config.php' );
			}

			Admin::record( $appData, self::LOG_ACTOR, 'Create User '. $mail. ' with full access' );

			\Nino\Http::ok( $request, [ 'mail' => $mail, 'created' => true ] );
		}

		/**
		 *	The checks reset and create share: a valid address and a password
		 *	that may be set (see \Nino\Auth::passwordRefusal()). Answers 400 itself
		 *
		 *	@param		array 		&$request			(reference) Current server request
		 *	@param		string		$mail
		 *	@param		string		$pw
		 *
		 *	@return 	bool										False when it answered
		 */
		private static function _validateMailPw( array &$request, string $mail, string $pw ): bool {

			if( $mail === '' || filter_var( $mail, FILTER_VALIDATE_EMAIL ) === false ) {
				\Nino\Http::fail( $request, 400, 'invalid mail', 'recovery_mail' );
				return false;
			}

			if( ( $refusal = \Nino\Auth::passwordRefusal( $pw ) ) !== null ) {
				self::_refusePassword( $request, $refusal );
				return false;
			}

			return true;
		}

		/**
		 *	Say why a password is refused - see \Nino\Auth::passwordRefusal(). The page knows the minimum, so that code
		 *	carries no number; the maximum is the server's to tell
		 *
		 *	@param		array 		&$request			(reference) Current server request
		 *	@param		string		$reason				'invalid', 'short' or 'long'
		 *
		 *	@return 	void
		 */
		private static function _refusePassword( array &$request, string $reason ): void {

			if( $reason === 'invalid' )
				\Nino\Http::fail( $request, 400, 'a password is text without a null byte', 'recovery_password_invalid' );
			elseif( $reason === 'long' )
				\Nino\Http::fail( $request, 400, 'password must be at most '. \Nino\Auth::PASSWORD_MAX_BYTES. ' bytes', 'recovery_password_long', [ \Nino\Auth::PASSWORD_MAX_BYTES ] );
			else
				\Nino\Http::fail( $request, 400, 'password must be at least '. self::MIN_PW_LENGTH. ' characters', 'recovery_password_short' );
		}

		/**
		 *	Check a posted secret against the stored hash, under the shared
		 *	attempt counter, and answer with the http status recovery.php
		 *	should send: 200, 401 (wrong), or 429 (locked out).
		 *
		 *	The cooldown check, the verify and the tries update all happen
		 *	inside one lock: as three separate steps, two concurrent wrong
		 *	attempts could both read the same "tries" and both write back the
		 *	same +1, losing an increment - the exact way to dodge the lockout
		 *	with two requests instead of one. A project without a hash at all
		 *	(one whose file went missing) still runs the counter: answering
		 *	instantly would tell an unauthenticated caller which of the two
		 *	states this installation is in
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$password
		 *
		 *	@return 	int											200 | 401 | 429
		 */
		public static function verify( array &$appData, string $password ): int {

			$hash 			= self::hash( $appData );
			$lockedOut 	= false;
			$verified 	= false;

			// Asked on every attempt, before the lock and whatever the file holds: no way is cheaper than the other by a read or a hash
			$decoy 			= \Nino\Auth::decoyHash( $appData );

			$ran				= false;
			$decide 		= function( mixed $state ) use ( $password, $hash, $decoy, &$lockedOut, &$verified, &$ran ): ?array {

				$ran = true;

				// mutate() hands over what the file holds, and $default only covers
				// a file that is not there: an empty, truncated or unreadable
				// lockout.json decodes to null, and a file that is an array without
				// the counter in it reads a key that is not there. Under `array
				// $state` the first was a TypeError and the second a warning, both
				// fatal - a 500 on the one door a locked-out administrator has left,
				// until somebody repairs the file by hand. This line is what
				// AGENTS.md asks of a mutate() callback, and what the kernel's own
				// do; the counter starts over, which is what $default means
				$state = ( is_array( $state ) === true ? $state : [] ) + [ 'tries' => 0, 'until' => 0 ];

				if( (int) $state['until'] > time() ) {
					$lockedOut = true;
					return null;
				}

				// Always a verify, with or without a hash of its own to verify
				// against - see the decoy above. The null check comes after it and so
				// cannot be skipped: nothing authenticates against the decoy
				$verified = password_verify( $password, $hash ?? $decoy ) === true && $hash !== null;

				if( $verified === true )
					return [ 'tries' => 0, 'until' => 0 ];

				$state['tries'] = (int) $state['tries'] + 1;
				if( $state['tries'] >= self::MAX_TRIES ) {
					$state['tries'] = 0;
					$state['until'] = time() + self::COOLDOWN;
				}

				return $state;
			};

			$fresh = [ 'tries' => 0, 'until' => 0 ];

			// This counter is the exception to the refusal of mutate() to write over a file that is there and cannot be read: it is the kernel's own
			// file, losing it costs nothing, and a recovery door that stays shut for a broken file costs the site its one way back in. The same decision
			// is made on the counter starting over, and its result is written by the ordinary write, which replaces the file
			if( \Nino\Filesystem::mutate( $appData, self::LOCKOUT_PATH, $decide, $fresh ) === false && $ran === false ) {

				$real = \Nino\Filesystem::path( $appData, self::LOCKOUT_PATH );

				if( is_file( $real ) === true && is_readable( $real ) === false ) {

					$new = $decide( $fresh );

					if( $new !== null )
						\Nino\Filesystem::putFileContent( $appData, self::LOCKOUT_PATH, $new );
				}
			}

			if( $lockedOut === true )
				return 429;

			// A secret that was stored with another cost than this php hashes with - the installation moved to a newer php - is stored again at the current
			// one, after it was proven and outside the counter's lock, written atomically as every write of the file is, and only where the file still holds the hash that was checked (a secret that was changed meanwhile stays): what a rejection costs does not
			// change, and the next successful attempt costs what the decoy costs
			if( $verified === true && $hash !== null && password_needs_rehash( $hash, PASSWORD_DEFAULT ) === true )
				self::_rehash( $appData, $hash, password_hash( $password, PASSWORD_DEFAULT ) );

			return $verified === true ? 200 : 401;
		}

		/**
		 *	Change the secret: the old one is verified first, under the same
		 *	counter recovery.php uses, so a wrong guess typed in the
		 *	workbench is one of the five that lock recovery.php. The new one
		 *	is checked before that - a malformed request must not use up an
		 *	attempt. An installation without a hash has nothing to compare
		 *	the old password with and is refused (409): the one-liner in
		 *	docs/_admin.md sets the first one
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$current			The secret in effect
		 *	@param		string		$new					The plaintext new secret
		 *
		 *	@return 	int											200 | 400 | 401 | 409 | 429 | 500
		 */
		public static function change( array &$appData, string $current, string $new ): int {

			if( \Nino\Auth::passwordRefusal( $new ) !== null )
				return 400;

			if( self::hash( $appData ) === null )
				return 409;

			$status = self::verify( $appData, $current );

			if( $status !== 200 )
				return $status;

			return self::set( $appData, $new ) === true ? 200 : 500;
		}

		/**
		 *	Hash a new secret and store it - the wizard's last step
		 *	(\Nino\Install\Finish::apiComplete()) and the Recovery
		 *	password tab of the Users pane (see change(), which checks the old
		 *	one first). recovery.php offers no way to change it; a forgotten
		 *	secret is the file written by hand (see docs/_admin.md)
		 *
		 *	Earlier versions wrote the hash into _admin/Admin.php itself. A tool
		 *	folder that carries project state cannot be replaced on an update, and
		 *	replacing it anyway restored the shipped placeholder - which logged the
		 *	operator out and handed the wizard back to whoever asked. Hence
		 *	PASSWORD_PATH, and not config.php either: a Restore must not roll back
		 *	the credential that authorises restoring
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$password			The plaintext secret
		 *
		 *	@return 	bool										Whether the hash was stored
		 */
		public static function set( array &$appData, string $password ): bool {

			return self::writeHash( $appData, password_hash( $password, PASSWORD_DEFAULT ) );
		}

		/**
		 *	The password hash currently in effect, or null when this project
		 *	has none yet.
		 *
		 *	Canonically PASSWORD_PATH, under the private directory - never
		 *	config.php: a Restore rewrites config.php, and a credential that
		 *	authorises restoring must not be part of what gets restored (the
		 *	same reasoning the Backups module already applies to the
		 *	encryption key, see \Nino\Modules\Backups\Admin::_key()). It is
		 *	also outside every tool folder, so replacing _admin/ on an update
		 *	no longer takes the password with it.
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	string|null							Null when no password has been set at all
		 */
		public static function hash( array &$appData ): ?string {

			$raw = @file_get_contents( self::path( $appData ) );

			if( is_string( $raw ) === false )
				return null;

			if( str_starts_with( $raw, self::STUB_PREFIX ) === false || str_ends_with( $raw, self::STUB_SUFFIX ) === false )
				return null;

			$hash = substr( $raw, strlen( self::STUB_PREFIX ), -strlen( self::STUB_SUFFIX ) );

			// A truncated or half-written file must read as "no secret" and
			// therefore fail every attempt, never as a hash password_verify()
			// would happily reject in a way that looks like a wrong password
			return $hash !== '' ? $hash : null;
		}

		/**
		 *	Write a hash to PASSWORD_PATH, creating the private directory if
		 *	it isn't there yet - see set()
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$hash					An already-hashed password, never a plaintext one
		 *
		 *	@return 	bool										False when the file could not be written
		 */
		public static function writeHash( array &$appData, string $hash ): bool {

			if( $hash === '' )
				return false;

			$path = self::_prepare( $appData );

			if( $path === null )
				return false;

			$lock = self::_lock( $path );

			try {
				return self::_store( $path, $hash );
			}
			finally {
				self::_unlock( $lock );
			}
		}

		/**
		 *	Store the secret again at the cost this php hashes with - after the right one was given, and only where the file still holds the hash
		 *	that was checked: the check and the write are one step under the lock that writeHash() takes, so that a secret that was changed in between
		 *	(the Users panel, another request) is not put back. Where the file holds another hash nothing is written
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$checked			The hash the password was verified against
		 *	@param		string		$new					The hash to store: of the same password, made by the php that runs
		 *
		 *	@return 	bool										Whether it was stored
		 */
		private static function _rehash( array &$appData, string $checked, string $new ): bool {

			$path = self::_prepare( $appData );

			if( $path === null || $new === '' )
				return false;

			$lock = self::_lock( $path );

			try {
				return self::hash( $appData ) === $checked && self::_store( $path, $new );
			}
			finally {
				self::_unlock( $lock );
			}
		}

		/**
		 *	The path of the file of the hash, with its directory there and shut to the web
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	string|null							Null where the directory cannot be made
		 */
		private static function _prepare( array &$appData ): ?string {

			$path = self::path( $appData );
			$dir 	= dirname( $path );

			// @ throughout, same reasoning Filesystem::forceDir() documents:
			// a concurrent request may have created the directory between the
			// is_dir() and the mkdir()
			if( is_dir( $dir ) === false && @mkdir( $dir, 0777, true ) === false && is_dir( $dir ) === false )
				return null;

			self::_denyDirectory( dirname( $dir ) );

			return $path;
		}

		/**
		 *	The lock every write of the hash is made under, a file beside it: setting and storing again do not overtake one another
		 *
		 *	@param		string		$path
		 *
		 *	@return 	resource|null						Null where it cannot be had: the write goes on without it, as the file is written whole in any case
		 */
		private static function _lock( string $path ) {

			$lock = @fopen( $path. '.lock', 'c' );

			if( $lock === false )
				return null;

			@flock( $lock, LOCK_EX );

			return $lock;
		}

		/**
		 *	@param		resource|null	$lock
		 *
		 *	@return 	void
		 */
		private static function _unlock( $lock ): void {

			if( is_resource( $lock ) === false )
				return;

			@flock( $lock, LOCK_UN );
			fclose( $lock );
		}

		/**
		 *	@param		string		$path
		 *	@param		string		$hash
		 *
		 *	@return 	bool
		 */
		private static function _store( string $path, string $hash ): bool {
			return \Nino\Admin\Admin::writeFileAtomic( $path, self::STUB_PREFIX. $hash. self::STUB_SUFFIX );
		}

		/**
		 *	Drop an Apache deny rule into the private directory if it has
		 *	none. Belt and braces next to the stub inside the file itself:
		 *	the stub is what protects the hash on any webserver, this is what
		 *	keeps the directory from being browsable on the common one. Never
		 *	overwrites an existing file - a deployment may have its own rules
		 *
		 *	@param		string		$dir					Absolute path of the private directory
		 *
		 *	@return 	void
		 */
		private static function _denyDirectory( string $dir ): void {

			$path = $dir. '/.htaccess';

			if( is_dir( $dir ) === false || file_exists( $path ) === true )
				return;

			@file_put_contents( $path, "# Nino private directory - never served, only read by php.\n". "Require all denied\n" );
		}

		/**
		 *	The absolute path of the file hash() reads
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	string
		 */
		public static function path( array &$appData ): string {
			return \Nino\Filesystem::getContentPath( $appData ). self::PASSWORD_PATH;
		}
	}
}
