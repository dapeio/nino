<?php
declare(strict_types=1);

/**
 *	Nino								A compact filesystembased php framework
 *	markup-pages-smoke.php	Test of what a page is drawn as, in two parts.
 *
 *											A. The pages of the suite's own, byte for byte: a page with its scaffold and its
 *											   frame in both languages, with an address for each language, and the loops over
 *											   the elements with components in them - each compared with the file under
 *											   tests/fixtures/markup/site/drawn/. The templates of these pages are the suite's
 *											   (tests/fixtures/markup/site/templates/), their words are written here, and every
 *											   word a module of the kernel says in them is put in as its key: a recording holds
 *											   what the kernel draws and nothing that is delivered - no starter page, no frame
 *											   and no word of a text file - so it changes when the drawing changes and stays as
 *											   it is when a delivered page, a stylesheet or a wording changes.
 *											B. What is delivered - the starter pages with their frame, the mails of the form,
 *											   the maintenance page and the workbench shell - held by structure and by nothing
 *											   it says: a request that finds the trees of the templates draws the same bytes as
 *											   one that finds none, a page is one document in the language of its visitor, both
 *											   languages are drawn, no call and no fill is left over, and every file of the
 *											   site a page links is there.
 *
 *											The setup wizard is run for real (Setup::apiApply) in a sandbox whose file times
 *											are fixed, so that the sizes a page draws from chance - the token of the form and
 *											the nonce of the script block - are set at their source and nothing is replaced in
 *											an output. The version of a bundle is made of the path of the bundle's files, which
 *											is a directory of the run's own: a page and its fixture are compared with the
 *											versions told apart by name (pagesVersionless()), the same bundle under the same
 *											name in both. The year of the footer is fixed through a callback of the response.
 *											What a template or a value can do to the page is checked by
 *											tests/markup-safety-smoke.php.
 *
 *	Usage: php tests/markup-pages-smoke.php
 *				 php tests/markup-pages-smoke.php --record=DIR	writes the outputs of the suite's own pages as fixtures into DIR, with the versions of the bundles told apart by name
 */

// Everything this run builds - the features directory and the site the pages are drawn from - stands in one directory of its own below the temporary directory, named by chance:
// two runs of this suite, in two copies or by two users, share no file, so none waits for another and none takes a site from under another. The directory is taken away when the
// process ends, however it ends. Its path goes into the version of a bundle, which is why the version is compared by name (pagesVersionless())
$GLOBALS['pagesRun'] = sys_get_temp_dir(). '/nino-markup-pages-'. bin2hex( random_bytes( 6 ) );
defined( 'NINO_FEATURES_DIR' ) === true || define( 'NINO_FEATURES_DIR', $GLOBALS['pagesRun']. '/features' );

require __DIR__. '/harness.php';
require __DIR__. '/../_admin/install/Install.php';

if( mkdir( $GLOBALS['pagesRun'], 0755, true ) === false ) {
	fwrite( STDERR, "markup-pages-smoke: the directory of the run could not be made\n" );
	exit( 1 );
}

register_shutdown_function( static function(): void {
	\Nino\Filesystem::removeDir( $GLOBALS['pagesRun'] );
} );

// The one feature of the run is the test feature of the kernel, in a features directory made again for the run: the cases use its components as their material
\Nino\Filesystem::removeDir( NINO_FEATURES_DIR );
mkdir( NINO_FEATURES_DIR, 0755, true );
\Nino\Filesystem::copyDir( __DIR__. '/fixtures/kit/Kit', NINO_FEATURES_DIR. '/Kit' );

// One time for every file, as for the site: the version of a bundle is made of file times
foreach( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( NINO_FEATURES_DIR. '/Kit', \FilesystemIterator::SKIP_DOTS ) ) as $file )
	touch( $file->getPathname(), 1767225600 );

/**
 *	The directory the site of the pages is built in: one in the directory of the run, so that the run's end takes it away
 *
 *	@return 	string
 */
function pagesSiteDir(): string {
	return $GLOBALS['pagesRun']. '/site';
}

/**
 *	A page with the versions of its bundles told apart by name: the version a bundle is linked with is a hash over the path, the size and the time of its files, and the path is
 *	the run's own. The first version a page names becomes 000000000001, the second 000000000002, and so on, so that a page that links two bundles by one version, or one bundle by two,
 *	differs from a page that does not. The hash of nothing (a bundle none of whose files is there) is the same in every run and stays as it is. A text without such a version is
 *	returned as it is
 *
 *	@param		string		$page
 *
 *	@return 	string
 */
function pagesVersionless( string $page ): string {

	$names = [];

	return (string) preg_replace_callback( '#(/\.cache/[A-Za-z0-9._-]+\?v=)(?!da39a3ee5e6b)([0-9a-f]{12})#', static function( array $found ) use ( &$names ): string {
		$names[$found[2]] ??= sprintf( '%012x', count( $names ) + 1 );
		return $found[1]. $names[$found[2]];
	}, $page );
}

/**
 *	The site the wizard builds with every unit and the four starter pages, a page 'blank' at /new-webpage, the
 *	collection '/probe' with three elements and a few templates of the cases below. Every file has the same time,
 *	so the version of a bundle and the stamp of the favicons are the same in every run
 *
 *	@param		bool			$tools				Copy _admin and _nino into it, for the pages of the workbench
 *	@param		bool			$own					Make it the site of the suite's own pages (pagesOwn()): the scaffold, the frame, the page of an address that is not there and the
 *																	words of the modules are the suite's then, not the ones the wizard made
 *
 *	@return 	string										The directory
 */
function pagesSite( bool $tools, bool $own = false ): string {

	$appData = ninoSandbox( 'markup-pages' );
	$sandbox = ninoSandboxDir( $appData );

	$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

	$appData['/nino/html/navs'] = \Nino\AppData::DEFAULTS['/nino/html/navs'];
	$appData['/nino/modules'] = [ '\\Nino\\Modules\\Assets', '\\Nino\\Modules\\Elements', '\\Nino\\Modules\\Template', '\\Nino\\Modules\\Jstext', '\\Nino\\Modules\\Csrf' ];

	foreach( [ '/private/templates', '/public/images', '/private/text', '/private/assets' ] as $dir )
		mkdir( $sandbox. $dir, 0777, true );

	\Nino\Filesystem::putFileContent( $appData, '/config.php', [
		'/nino/error/log'					=> false,
		'/nino/error/display'			=> true,
		'/nino/locales/native'		=> 'de_DE',
		'/nino/locales/available'	=> [ 'de_DE', 'en_US' ],
		'/nino/modules'						=> $appData['/nino/modules'],
		'/nino/html/assets'				=> [],
		'/nino/http/routes'				=> [],
	] );

	[ $status, $body ] = ninoCall( $appData, [ \Nino\Install\Setup::class, 'apiApply' ], [ 'locales' => [ 'de_DE', 'en_US' ], 'modules' => array_keys( \Nino\Install\Setup::units() ), 'native' => 'de_DE' ] );

	if( $status !== 200 )
		throw new \RuntimeException( 'Setup::apiApply: '. $status. ' '. json_encode( $body ) );

	$applied = \Nino\Install\StarterPages::apply( $appData );

	if( $applied !== true )
		throw new \RuntimeException( 'StarterPages::apply: '. $applied );

	// The page 'blank' as its unit proposes it
	$routes = \Nino\AppData::stored( $appData, '/nino/http/routes', [] );
	$routes['GET://new-webpage'] = [ 'uri' => '/blank', 'body' => '[template /templates/page-blank]', 'navs' => [ 'main' => 4, 'footer' => 4 ] ];
	$appData['/nino/http/routes'] = $routes;
	\Nino\AppData::writeContentData( $appData, [ '/nino/http/routes' ] );
	\Nino\Features::mergeText( $appData, '/text/global.php', [ '[[/_nino/webpage/blank/uri]]' => '/new-webpage' ] );

	$manifest = include __DIR__. '/../_admin/install/library/pages/blank/manifest.php';

	foreach( [ 'de_DE', 'en_US' ] as $locale ) {

		$meta = [];

		foreach( [ 'name', 'title', 'description' ] as $field )
			$meta['[[/_nino/webpage/blank/'. $field. ']]'] = \Nino\Text::sanitizeValue( \Nino\Features::localized( $manifest['suggest'][$field] ?? '', $locale ), 'plain' );

		\Nino\Features::mergeText( $appData, '/text/'. $locale. '.php', $meta );
	}

	// What the step "personal data" of the wizard writes: fixed values, stored as the Text panel stores a text
	$company = [
		'[[/project/company/general/name]]'					=> 'Muster & Söhne GmbH',
		'[[/project/company/general/description]]'	=> 'Probe-Beschreibung für N107.',
		'[[/project/company/contact/email]]'				=> 'kontakt@example.com',
		'[[/project/company/contact/phone]]'				=> '+49 30 000000',
		'[[/project/company/contact/address]]'			=> "Musterstraße 1\n10115 Berlin",
		'[[/project/company/contact/country]]'			=> 'DE',
		'[[/project/website/general/url]]'					=> 'example.com',
		'[[/project/website/general/author]]'				=> 'N107',
	];

	foreach( $company as $key => $value )
		$company[$key] = \Nino\Text::sanitizeValue( $value, 'plain' );

	\Nino\Features::mergeText( $appData, '/text/global.php', $company, true );

	// A collection to loop over: a note with a call and a fill in it is the point of the first
	\Nino\Elements::insertElementType( $appData, '/probe', [
		'title'		=> [ 'type' => 'string' ],
		'body'		=> [ 'type' => 'string', 'html' => true, 'blocks' => true ],
		'category'	=> [ 'type' => 'string' ],
		'price'		=> [ 'type' => 'double' ],
		'photo'		=> [ 'type' => 'image', 'width' => 40, 'height' => 30 ],
		'note'		=> [ 'type' => 'string' ],
	] );
	\Nino\Elements::insertElement( $appData, '/probe/eins', [ 'title' => 'Eins', 'body' => '<p>Text <strong>eins</strong> [csrf]</p>', 'category' => 'A', 'price' => 9.5, 'note' => 'A [title /x] and [csrf] and [[/project/company/general/name]] in a text' ], '*' );
	\Nino\Elements::insertElement( $appData, '/probe/zwei', [ 'title' => 'Zwei', 'body' => '<p>Text zwei</p>', 'category' => 'B', 'price' => 12.0 ], '*' );
	\Nino\Elements::insertElement( $appData, '/probe/drei', [ 'title' => 'Drei "quoted" & more', 'body' => '<p>Text drei</p>', 'category' => 'A', 'price' => 3.0 ], '*' );

	foreach( [
		'probe-empty'				=> '<p class="empty">[[/project/company/general/name]] has [prose text="nothing"]</p>',
		'probe-row'					=> '<li>[[/project/company/general/name]]</li>',
		'page-x.de_DE'			=> '<main>[prose text="Deutsch"]</main>',
		'page-x.en_US'			=> '<main>[prose text="English"]</main>',
	] as $name => $template )
		\Nino\Filesystem::putFileContent( $appData, '/templates/'. $name. '.tpl', $template );

	if( $own === true )
		pagesOwn( $appData );

	// The tools of the workbench live in their own folders; the sandbox finds them below its own root
	if( $tools === true )
		foreach( [ '_admin', '_nino' ] as $dir )
			exec( 'cp -a '. escapeshellarg( dirname( __DIR__ ). '/'. $dir ). ' '. escapeshellarg( $sandbox. '/'. $dir ) );

	// One time for every file: the version of a bundle and the stamp of the favicons are made of file times
	foreach( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $sandbox, \FilesystemIterator::SKIP_DOTS ) ) as $file )
		touch( $file->getPathname(), 1767225600 );

	// The site stands where the run's end takes it away
	if( is_dir( pagesSiteDir() ) === true )
		\Nino\Filesystem::removeDir( pagesSiteDir() );

	rename( $sandbox, pagesSiteDir() );

	return pagesSiteDir();
}

/**
 *	The pages of the suite's own, put into a site the wizard made: the templates of tests/fixtures/markup/site/templates - a scaffold, a frame and a page, which take the
 *	place of the delivered ones of the same name -, a page at /probe, a page with an address for each language, the page of an address that is not there
 *	(page-gone, as the route GET://404 draws it), the menus probe and probe-foot, the words these
 *	templates read, a stylesheet and a script as the bundles of the site, and for every word a module of the kernel or the name of a language brings its key in place of
 *	the word. What such a site draws for its own pages is made of nothing that is delivered
 *
 *	@param		array 		&$appData
 *
 *	@return 	void
 */
function pagesOwn( array &$appData ): void {

	foreach( glob( __DIR__. '/fixtures/markup/site/templates/*.tpl' ) ?: [] as $template )
		\Nino\Filesystem::putFileContent( $appData, '/templates/'. basename( $template ), (string) file_get_contents( $template ) );

	$routes = \Nino\AppData::stored( $appData, '/nino/http/routes', [] );
	$routes['GET://probe'] = [ 'uri' => '/probe', 'body' => '[template /templates/page-probe]', 'navs' => [ 'probe' => 1, 'probe-foot' => 2 ] ];
	$routes['GET://probe/zwei'] = [ 'uri' => '/probe-two', 'locale' => 'de_DE', 'body' => '[template /templates/page-probe]', 'navs' => [ 'probe' => 2, 'probe-foot' => 1 ] ];
	$routes['GET://probe/two'] = [ 'uri' => '/probe-two', 'locale' => 'en_US', 'body' => '[template /templates/page-probe]', 'navs' => [ 'probe' => 2, 'probe-foot' => 1 ] ];
	// The page the kernel answers an address with that no route has: the route GET://404, with a template of the suite's own
	$routes['GET://404'] = [ 'uri' => '/404', 'body' => '[template /templates/page-gone]', 'statusCode' => 404 ];
	$appData['/nino/http/routes'] = $routes;

	// The bundles of the site are made of a stylesheet and a script of the suite's own: the version a page links them with is made of their files, not of a delivered one
	\Nino\Filesystem::putFileContent( $appData, '/assets/probe.css', "main { display: block; }\n" );
	\Nino\Filesystem::putFileContent( $appData, '/assets/probe.js', "void 0;\n" );
	$appData['/nino/html/assets'] = [ '/.cache/style.css' => [ '/assets/probe.css' ], '/.cache/script.js' => [ '/assets/probe.js' ] ];
	\Nino\AppData::writeContentData( $appData, [ '/nino/http/routes', '/nino/html/assets' ] );

	$words = [
		'/text/global.php' => [
			'[[/_nino/webpage/probe/uri]]'									=> '/probe',
		],
		'/text/de_DE.php' => [
			'[[/_nino/webpage/probe/name]]'									=> 'Probe',
			'[[/_nino/webpage/probe/title]]'								=> 'Probe "eins" & mehr',
			'[[/_nino/webpage/probe/description]]'					=> 'Eine Seite der Probe.',
			'[[/_nino/webpage/probe-two/uri]]'							=> '/probe/zwei',
			'[[/_nino/webpage/probe-two/name]]'							=> 'Zweite',
			'[[/_nino/webpage/probe-two/title]]'						=> 'Zweite Seite',
			'[[/_nino/webpage/probe-two/description]]'			=> 'Die zweite Seite der Probe.',
			'[[/template/page-probe/intro/title]]'					=> 'Überschrift der Probe',
			'[[/template/page-probe/intro/text]]'						=> 'Ein Satz der Probe.',
			'[[/template/page-probe/form/send]]'						=> 'Senden',
			'[[/template/frame-header/navigation/label]]'		=> 'Menü der Probe',
			'[[/_nino/webpage/404/name]]'										=> 'Fehlt',
			'[[/_nino/webpage/404/title]]'									=> 'Fehlt "hier" & dort',
			'[[/_nino/webpage/404/description]]'						=> 'Eine Adresse ohne Seite.',
			'[[/template/page-gone/main/title]]'						=> 'Keine Seite der Probe',
		],
		'/text/en_US.php' => [
			'[[/_nino/webpage/probe/name]]'									=> 'Probe',
			'[[/_nino/webpage/probe/title]]'								=> 'Probe "one" & more',
			'[[/_nino/webpage/probe/description]]'					=> 'A page of the probe.',
			'[[/_nino/webpage/probe-two/uri]]'							=> '/probe/two',
			'[[/_nino/webpage/probe-two/name]]'							=> 'Second',
			'[[/_nino/webpage/probe-two/title]]'						=> 'Second page',
			'[[/_nino/webpage/probe-two/description]]'			=> 'The second page of the probe.',
			'[[/template/page-probe/intro/title]]'					=> 'Heading of the probe',
			'[[/template/page-probe/intro/text]]'						=> 'A sentence of the probe.',
			'[[/template/page-probe/form/send]]'						=> 'Send',
			'[[/template/frame-header/navigation/label]]'		=> 'Menu of the probe',
			'[[/_nino/webpage/404/name]]'										=> 'Missing',
			'[[/_nino/webpage/404/title]]'									=> 'Missing "here" & there',
			'[[/_nino/webpage/404/description]]'						=> 'An address with no page.',
			'[[/template/page-gone/main/title]]'						=> 'No page of the probe',
		],
	];

	foreach( $words as $file => $own ) {

		foreach( $own as $key => $value )
			$own[$key] = str_ends_with( $key, '/uri]]' ) === true ? $value : \Nino\Text::sanitizeValue( $value, 'plain' );

		// What a module of the kernel says, and what a language is called: the key, so that no delivered word is in a recording. Every phrase the wizard put into
		// the file - the texts of the project are this suite's (pagesSite()) - is kept for the check that no output holds one
		foreach( (array) \Nino\Filesystem::getFileContent( $appData, $file, [] ) as $key => $value ) {

			if( is_string( $key ) === false || is_string( $value ) === false )
				continue;

			if( str_starts_with( $key, '[[/project/' ) === false && mb_strlen( $value ) >= 12 && str_contains( trim( $value ), ' ' ) === true )
				$GLOBALS['pagesDelivered'][$value] = $value;

			if( preg_match( '#^\[\[(/(?:module|_nino/locale)/[^\]]+)\]\]$#', $key, $found ) === 1 )
				$own[$key] = $found[1];
		}

		\Nino\Features::mergeText( $appData, $file, $own, true );
	}
}

/**
 *	A request's own app data on the site, booted as \Nino\init() boots it
 *
 *	@param		string		$sandbox
 *	@param		string		$locale
 *	@param		bool			$kit					Whether the test feature is on, as a feature is in a project that switched it on in the Features panel: the starter site is plain html and has none
 *
 *	@return 	array
 */
function pagesBoot( string $sandbox, string $locale, bool $kit = false ): array {

	$_SESSION = [];

	// A cold request finds no tree kept of any template
	if( ( $GLOBALS['pagesCold'] ?? false ) === true )
		\Nino\Filesystem::removeDir( $sandbox. '/private/data/cache/trees' );

	$appData = [ './nino/uid' => $sandbox ];
	\Nino\AppData::prepare( $appData );

	$appData['./nino/filesystem/path']				= $sandbox;
	$appData['./nino/filesystem/configpath']	= $sandbox. '/private';
	$appData['./nino/filesystem/contentpath']	= $sandbox. '/private';
	$appData['./nino/filesystem/publicpath']	= $sandbox. '/public';
	$appData['./nino/test/sandbox']						= $sandbox;

	\Nino\Filesystem::init( $appData );
	\Nino\AppData::init( $appData );
	$appData['/nino/dir'] = '';
	\Nino\Locales::init( $appData );
	\Nino\Csrf::init( $appData );
	\Nino\Html::init( $appData );
	\Nino\Auth::init( $appData );

	if( $kit === true )
		$appData['/nino/modules'][] = '\\Nino\\Modules\\Kit';

	\Nino\Features::registerAssets( $appData );
	\Nino\Features::registerComponents( $appData );
	\Nino\Modules::callModules( $appData, 'init' );
	\Nino\Features::registerParts( $appData );

	$appData['./nino/locales/current'] = $locale;

	// The year of the footer is the clock's, set at the start of the request: the response round that follows sets it again
	\Nino\Callbacks::registerCallback( $appData, '/nino/http/response', static function( array &$appData, array &$request ): void {
		\Nino\Html::addFills( $appData, [ '/nino/date/year' => '2026' ], '*' );
	} );

	// The token of the form and the nonce of the script block are drawn from chance: fixed here, at their source
	\Nino\Runtime::setSessionValue( $appData, './nino/csrf/token', str_repeat( 'c', 64 ) );
	$appData['./nino/jstext/nonce'] = str_repeat( 'a', 32 );

	return $appData;
}

/**
 *	The counters of one request: the names a menu, a set of tabs and an accordion make up for themselves
 *
 *	@param		array 		&$appData
 *
 *	@return 	void
 */
function pagesReset( array &$appData ): void {
	unset( $appData['./nino/components/count'], $appData['./nino/navigation/count'] );
}

/**
 *	One page through the whole way of a request
 *
 *	@param		string		$sandbox
 *	@param		string		$locale
 *	@param		string		$uri
 *
 *	@return 	string
 */
function pagesPage( string $sandbox, string $locale, string $uri ): string {

	$appData = pagesBoot( $sandbox, $locale );
	$request = \Nino\request( $appData, [ 'REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $uri, 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => 'example.com', 'HTTPS' => 'on' ] );

	return (string) ( $request['/nino/http/response']['body'] ?? '' );
}

/**
 *	One page of the starter site as a visitor gets it: the status code and the body of a request
 *
 *	@param		string		$sandbox
 *	@param		string		$locale
 *	@param		string		$uri
 *
 *	@return 	array										[ status, body ]
 */
function pagesVisit( string $sandbox, string $locale, string $uri ): array {

	$appData = pagesBoot( $sandbox, $locale );
	$request = \Nino\request( $appData, [ 'REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $uri, 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => 'example.com', 'HTTPS' => 'on' ] );

	return [ (int) ( $request['/nino/http/response']['statusCode'] ?? 0 ), (string) ( $request['/nino/http/response']['body'] ?? '' ) ];
}

/**
 *	Source after source drawn the way a route body is, each one as the first thing of a request
 *
 *	@param		string		$sandbox
 *	@param		array			$cases				label => html+
 *	@param		string		$locale
 *
 *	@return 	string										'### label' and the output, one after the other
 */
function pagesCases( string $sandbox, array $cases, string $locale = 'de_DE' ): string {

	// The cases are about the machine - loops, includes, fills - and use the components of the test feature as their material, so it is on
	$appData = pagesBoot( $sandbox, $locale, true );
	$out = '';

	// A call that hands on what it was given as it is - a loop has escaped the values of its element - to read what a loop puts into the attributes of a call
	\Nino\Html::addShortcode( $appData, 'pages-echo', static fn( array &$appData, array $args ): string => '<a href="'. (string) ( $args['href'] ?? '' ). '">'. (string) ( $args['text'] ?? '' ). '</a>', false );

	\Nino\Html::addFills( $appData, [ '/nino/date/year' => '2026' ], '*' );

	// The fills of the response: a template that is named by one is a case of its own
	\Nino\Html::addFills( $appData, \Nino\Html::requestFills( [ '/nino/http/response' => [ 'uri' => '/', 'locale' => $locale ], '/nino/http/request' => [ 'uri' => '/' ] ], '' ), '*' );

	foreach( $cases as $label => $source ) {

		pagesReset( $appData );
		$out .= '### '. $label. "\n". \Nino\Html::renderHtml( $appData, $source ). "\n\n";
	}

	return $out;
}

/**
 *	The cases of a loop over the elements, and of the templates that are included
 *
 *	@return 	array
 */
function pagesLoopCases(): array {

	return [
		'elements, a call in the content'	=> '[elements /probe sort="title"]<h3>[[title]]</h3><span data-n="[[.id]]" data-s="[[.slug]]" data-u="[[.uri]]"[[.lang]]>[[price]]</span><i>[[note]]</i>[prose .body][prose .title tag="h4"][/elements]',
		'elements, a field in an attribute'	=> '[elements /probe sort="title" limit="2"][pages-echo text="Read [[title]]" href="/blog/[[.slug]]"][/elements]',
		'elements, empty with a template'		=> '[elements /probe query="category=Z" empty="probe-empty"]<b>[[title]]</b>[/elements]',
		'elements, empty with no template'	=> '[elements /probe query="category=Z"]<b>[[title]]</b>[/elements]',
		'elements, empty="" a path that is none'	=> '[elements /probe query="category=Z" empty="../x"]<b>[[title]]</b>[/elements]',
		'elements, a loop in a loop'				=> '[elements /probe sort="title"]<h4>[[title]]</h4>[elements /probe query="category=[[category]]" sort="title"]<i>[[title]]</i>[/elements][/elements]',
		'elements, a template in a loop'	=> '[elements /probe sort="title"][template /templates/probe-row][/elements]',
		'element'													=> '[element /probe/eins]<b>[[title]]</b> [[.id]] [[.slug]] [[category]] [[note]][prose .title][/element]',
		'element, a name that is none'		=> '[element /probe/nobody]<b>[[title]]</b>[/element]',
		'elementvalues'										=> '[elementvalues /probe key="category"]<b>[[.id]]:[[.value]]([[.count]])</b>[prose text="-"][/elementvalues]',
		'elementvalues, a loop in a value'	=> '[elementvalues /probe key="category"]<h5>[[.value]]</h5>[elements /probe query="category=[[.value]]" sort="title"]<i>[[title]]</i>[/elements][/elementvalues]',
		'template with a fill in the path'	=> '[template /templates/page-x.[[/nino/http/response/locale]]]',
		'template, a name that is none'		=> '[template /templates/nobody]after',
		'a fill in the text and in a call'	=> '<p>[[/project/company/general/name]]</p>[prose text="[[/project/company/general/name]] / [[/_nino/webpage/probe/title]]"]',
		'a fill that is none stays'				=> '<p>[[/project/nobody/nothing/here]] [[loose]]</p>',
		'a fill with a fill in its name'		=> '<p>[[/_nino/webpage[[/nino/http/response/uri]]/title]]</p>',
		'csrf'														=> '<form>[csrf]</form>',
		'json'														=> '<script>[json /project/company/contact/address] [json /project/company/general/name]</script>',
		'navigation, lines of a menu'			=> '[navigation nav="probe" id="m" class="c"][/navigation]',
		'navigation, lines by hand'				=> '[navigation id="hand"]/about:About us:class="x"'. "\n". 'https://example.com:Elsewhere'. "\n  \n". '<span>[prose text="A line"]</span>'. "\n". '[/navigation]',
		'navigation, a burger with a counter'	=> '[navigation nav="probe-foot" burger][/navigation][navigation nav="probe" burger][/navigation]',
		'navigation, a menu that is none'	=> '[navigation nav="nobody"][/navigation]',
		'localepicker'										=> '[localepicker]',
		'assets and jstext'								=> '[assets /.cache/style.css][jstext]',
	];
}

/**
 *	The delivered pages of the site as the wizard made it: name => output. No fixture holds them
 *
 *	@param		string		$sandbox			The site, without the tools
 *
 *	@return 	array
 */
function pagesStarter( string $sandbox ): array {

	$files = [];

	foreach( [ 'home' => '/', 'contact' => '/contact', '404' => '/404', 'blank' => '/new-webpage' ] as $page => $uri )
		foreach( [ 'de_DE', 'en_US' ] as $locale )
			$files[$page. '.'. $locale. '.html'] = pagesPage( $sandbox, $locale, $uri );

	return $files;
}

/**
 *	The pages of the suite's own the way a fixture holds them: file name => output
 *
 *	@param		string		$sandbox			The site of the suite's own pages (pagesSite( false, true ))
 *
 *	@return 	array
 */
function pagesOwnFiles( string $sandbox ): array {

	return [
		'page.de_DE.html'				=> pagesPage( $sandbox, 'de_DE', '/probe' ),
		'page.en_US.html'				=> pagesPage( $sandbox, 'en_US', '/probe' ),
		'second.de_DE.html'			=> pagesPage( $sandbox, 'de_DE', '/probe/zwei' ),
		'second.en_US.html'			=> pagesPage( $sandbox, 'en_US', '/probe/two' ),
		'gone.de_DE.html'				=> pagesPage( $sandbox, 'de_DE', pagesGone( 'de_DE' ) ),
		'gone.en_US.html'				=> pagesPage( $sandbox, 'en_US', pagesGone( 'en_US' ) ),
	] + pagesCaseFiles( $sandbox );
}

/**
 *	The address of a visit that no route answers, in a language: a path the site has in no language, with a query that holds a quote and an ampersand
 *
 *	@param		string		$locale
 *
 *	@return 	string
 */
function pagesGone( string $locale ): string {
	return ( $locale === 'de_DE' ? '/gibt-es-nicht' : '/not-there' ). '?a=1&b="2"';
}

/**
 *	The loops and the other cases: file name => output
 *
 *	@param		string		$sandbox			The site of the suite's own pages
 *
 *	@return 	array
 */
function pagesCaseFiles( string $sandbox ): array {

	return [
		'loop.de_DE.html'				=> pagesCases( $sandbox, pagesLoopCases(), 'de_DE' ),
		'loop.en_US.html'				=> pagesCases( $sandbox, pagesLoopCases(), 'en_US' ),
	];
}

/**
 *	A mail as the form draws it: the owner, both subjects, the label of a field and the template of both mails
 *	before the placeholders are put in - which the form does after the drawing, with the time of the day in them
 *
 *	@param		string		$sandbox
 *
 *	@return 	string
 */
function pagesMail( string $sandbox ): string {

	$appData = pagesBoot( $sandbox, 'de_DE' );
	$form = \Nino\Form::form( $appData );
	$out = '';

	if( $form === null )
		return "no form\n";

	$fills = \Nino\Html::requestFills( [ '/nino/http/response' => [ 'uri' => '/contact', 'locale' => 'de_DE' ], '/nino/http/request' => [ 'uri' => '/contact' ] ], '' );
	\Nino\Html::addFills( $appData, $fills, '*' );

	$out .= "owner: ". \Nino\Html::renderHtml( $appData, '[[/project/mail/address/owner]]' ). "\n";
	$out .= "subject: ". ( $form['subject'] !== '' ? \Nino\Html::renderHtml( $appData, $form['subject'] ) : \Nino\Html::renderHtml( $appData, '[[/module/form/subject/owner]]' ) ). "\n";
	$out .= "subject user: ". \Nino\Html::renderHtml( $appData, '[[/module/form/subject/user]]' ). "\n";

	foreach( $form['fields'] as $field )
		$out .= "label ". $field['name']. ": ". \Nino\Html::renderHtml( $appData, $field['label'] ). "\n";

	foreach( [ 'ownerTemplate', 'userTemplate' ] as $role ) {

		pagesReset( $appData );
		$out .= "### ". $role. "\n". \Nino\Html::renderHtml( $appData, '[template '. $form[$role]. ']' ). "\n\n";
	}

	return $out;
}

/**
 *	The maintenance page, drawn by its own template, and the page of a signed-in account with the banner
 *
 *	@param		string		$sandbox
 *
 *	@return 	string
 */
function pagesMaintenance( string $sandbox ): string {

	$out = '';

	foreach( [ 'de_DE', 'en_US' ] as $locale ) {

		$appData = pagesBoot( $sandbox, $locale );
		$appData['/nino/maintenance/status'] = true;
		$request = [ '/nino/http/request' => [ 'uri' => '/', 'method' => 'GET' ], '/nino/http/response' => [ 'statusCode' => 200, 'uri' => '/', 'locale' => $locale ] ];

		$applied = \Nino\Modules\Maintenance::_prepare( $appData, $request );
		$out .= '### '. $locale. ' '. ( $applied === true ? 'drawn' : 'not drawn' ). ' '. $request['/nino/http/response']['statusCode']. "\n". (string) ( $request['/nino/http/response']['body'] ?? '' ). "\n\n";
	}

	// The banner a signed-in account sees on a page
	$appData = pagesBoot( $sandbox, 'de_DE' );
	$appData['/nino/maintenance/status'] = true;
	ninoUser( $appData, 'dev@example.com' );
	$request = \Nino\request( $appData, [ 'REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/', 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => 'example.com', 'HTTPS' => 'on' ] );
	$out .= "### banner\n". (string) ( $request['/nino/http/response']['body'] ?? '' ). "\n";

	return $out;
}

/**
 *	The workbench with one panel open, signed in
 *
 *	@param		string		$sandbox			The site with the tools
 *
 *	@return 	string
 */
function pagesWorkbench( string $sandbox ): string {

	$appData = pagesBoot( $sandbox, 'de_DE' );
	$appData['/nino/install/completed'] = true;
	ninoUser( $appData, 'dev@example.com' );
	\Nino\Admin\Admin::init( $appData );

	// The token of the workbench is the one of the session, and the version of its bundles is made of file times
	\Nino\Runtime::setSessionValue( $appData, './nino/csrf/token', str_repeat( 'c', 64 ) );
	$appData['./nino/jstext/nonce'] = str_repeat( 'a', 32 );
	unset( $_GET['session'], $_GET['follow'] );

	$request = \Nino\request( $appData, [ 'REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/_admin', 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => 'example.com', 'HTTPS' => 'on' ] );

	return (string) ( $request['/nino/http/response']['body'] ?? '' );
}

$record = getopt( '', [ 'record:' ] )['record'] ?? null;
$dir = __DIR__. '/fixtures/markup/site/drawn';

/**
 *	The trees kept of the templates of a site: how many files the folder holds
 *
 *	@param		string		$sandbox
 *
 *	@return 	int
 */
function pagesTrees( string $sandbox ): int {
	return count( glob( $sandbox. '/private/data/cache/trees/*.php' ) ?: [] );
}

/**
 *	The files of the site that a page links and that are not there: every href and src below the public directory and below the workbench, without its version
 *
 *	@param		string		$sandbox
 *	@param		string		$page
 *
 *	@return 	array
 */
function pagesMissing( string $sandbox, string $page ): array {

	preg_match_all( '#\s(?:href|src)="(/(?:public|_admin)/[^"?\#]+)#', $page, $found );

	return array_values( array_unique( array_filter( $found[1], static fn( string $path ): bool => is_file( $sandbox. $path ) === false ) ) );
}

/**
 *	Whether a text is one html document: one html element with a language, one head with one title that says something, and one body
 *
 *	@param		string		$page
 *	@param		string		$lang					The language the html element names, '' for any
 *
 *	@return 	bool
 */
function pagesDocument( string $page, string $lang = '' ): bool {

	return preg_match_all( '#<html lang="([a-z]{2})(?:-[A-Z]{2})?"#', $page, $found ) === 1 && ( $lang === '' || $found[1][0] === $lang ) && substr_count( $page, '</html>' ) === 1
		&& preg_match_all( '#<head[\s>]#', $page ) === 1 && preg_match_all( '#<body[\s>]#', $page ) === 1 && preg_match_all( '#<title>\s*[^<\s][^<]*</title>#', $page ) === 1;
}

/**
 *	The title and the main part of a page without the attributes that name a language (lang, hreflang): what the words of the page are - a page may have
 *	none in its main part, its title it has
 *
 *	@param		string		$page
 *
 *	@return 	string
 */
function pagesWords( string $page ): string {

	preg_match( '#<title>.*?</title>#s', $page, $title );
	preg_match( '#<main[\s>].*?</main>#s', $page, $main );

	return (string) preg_replace( '#\s(?:lang|hreflang)="[^"]*"#', '', ( $title[0] ?? '' ). ( $main[0] ?? '' ) );
}

// --- A. The pages of the suite's own, byte for byte ---------------------------------------------------------------

// Drawn by a request that finds no tree kept of a template (cold) and by one that finds them all (warm)
$site = pagesSite( false, true );
$GLOBALS['pagesCold'] = true;
$outputs = pagesOwnFiles( $site );
$kept = pagesTrees( $site );
$GLOBALS['pagesCold'] = false;
$warm = pagesOwnFiles( $site );
$keptAgain = pagesTrees( $site );
$goneStatus = [ pagesVisit( $site, 'de_DE', pagesGone( 'de_DE' ) )[0], pagesVisit( $site, 'en_US', pagesGone( 'en_US' ) )[0] ];
\Nino\Filesystem::removeDir( $site );

if( is_string( $record ) === true ) {

	is_dir( $record ) === true || mkdir( $record, 0755, true );

	foreach( $outputs as $file => $output )
		file_put_contents( $record. '/'. $file, pagesVersionless( $output ) );

	echo 'recorded '. count( $outputs ). " files\n";
	exit( 0 );
}

echo "The pages of the suite's own, byte for byte\n";

$names = array_keys( $outputs );
sort( $names );

check( 'the fixtures are the files of the outputs, no more and no fewer', array_values( array_map( 'basename', glob( $dir. '/*' ) ?: [] ) ) === $names );

foreach( $names as $name ) {

	$expected = (string) @file_get_contents( $dir. '/'. $name );
	$same = pagesVersionless( $expected ) === pagesVersionless( $outputs[$name] );

	check( $name. ' ('. strlen( $outputs[$name] ). ' bytes) is as the fixture has it', $same );

	if( $same === false ) {
		// The one thing a run leaves in the temporary directory: the outputs that differ, in a directory of the run's own
		is_dir( $GLOBALS['pagesRun']. '-actual' ) === true || mkdir( $GLOBALS['pagesRun']. '-actual', 0755 );
		$actual = $GLOBALS['pagesRun']. '-actual/'. $name;
		file_put_contents( $actual, $outputs[$name] );
		echo "      differs, the output is in $actual\n";
	}
}

check( 'every request that found no tree kept a tree of the templates it drew', $kept > 0 );
check( 'the requests that found the trees drew the same pages, byte for byte, and the same trees stand', $warm === $outputs && $keptAgain >= $kept );
check( 'an address no route answers is answered 404 in both languages, with the page of the route GET://404 (gone.*.html)', $goneStatus === [ 404, 404 ] );

// What the wizard delivered in words - every text of its text files that is a phrase - is in none of the outputs: a recording that held one would be red for a change of wording
$worded = [];

foreach( $GLOBALS['pagesDelivered'] ?? [] as $phrase )
	foreach( $outputs as $name => $output )
		if( str_contains( $output, $phrase ) === true || str_contains( $output, htmlspecialchars( $phrase, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) ) === true )
			$worded[$name. ': '. $phrase] = true;

check( 'no page of the suite\'s own holds a phrase the wizard delivered in a text file ('. count( $GLOBALS['pagesDelivered'] ?? [] ). ' of them): the fixtures stay as they are when a wording changes'. ( $worded === [] ? '' : ' - '. substr( implode( ' | ', array_keys( $worded ) ), 0, 300 ) ),
	$worded === [] && count( $GLOBALS['pagesDelivered'] ?? [] ) > 20 );

// --- B. What is delivered: the starter pages, the mails, the maintenance page and the workbench, by their structure -----

echo "The delivered pages - what a request draws, by structure\n";

// The pages of the site as the wizard made it, without the tools of the workbench, cold and warm
$site = pagesSite( false );
$GLOBALS['pagesCold'] = true;
$delivered = pagesStarter( $site ) + [ 'mail.txt' => pagesMail( $site ), 'maintenance.html' => pagesMaintenance( $site ) ];
$keptDelivered = pagesTrees( $site );
$GLOBALS['pagesCold'] = false;
$deliveredWarm = pagesStarter( $site ) + [ 'mail.txt' => pagesMail( $site ), 'maintenance.html' => pagesMaintenance( $site ) ];
$keptDeliveredWarm = pagesTrees( $site );
$missing = [];

foreach( $delivered as $name => $output )
	foreach( pagesMissing( $site, $output ) as $path )
		$missing[] = $name. ' '. $path;

\Nino\Filesystem::removeDir( $site );

// The workbench, with the tools of the kernel next to the project
$site = pagesSite( true );
$GLOBALS['pagesCold'] = true;
$workbench = pagesWorkbench( $site );
$GLOBALS['pagesCold'] = false;
$keptWorkbench = pagesTrees( $site );
$workbenchWarm = pagesWorkbench( $site );

foreach( pagesMissing( $site, $workbench ) as $path )
	$missing[] = 'workbench '. $path;

\Nino\Filesystem::removeDir( $site );

check( 'every request that found no tree kept a tree of the templates it drew', $keptDelivered > 0 && $keptWorkbench > 0 );
check( 'the requests that found the trees drew the same pages, byte for byte, and the same trees stand', $deliveredWarm === $delivered && $workbenchWarm === $workbench && $keptDeliveredWarm >= $keptDelivered );

$starter = array_filter( $delivered, static fn( string $name ): bool => preg_match( '/\.[a-z]{2}_[A-Z]{2}\.html$/', $name ) === 1, ARRAY_FILTER_USE_KEY );
$undrawn = [];
$sameWords = [];

foreach( $starter as $name => $output ) {

	if( pagesDocument( $output, substr( explode( '.', $name )[1], 0, 2 ) ) === false || preg_match_all( '#<main[\s>]#', $output ) !== 1 || preg_match_all( '#<h1[\s>]#', $output ) > 1 )
		$undrawn[] = $name;

	// The page in the other language says other words: its title and its main part, without the attributes that name a language, which differ in any case
	if( str_ends_with( $name, '.de_DE.html' ) === true && pagesWords( $output ) === pagesWords( $starter[str_replace( '.de_DE.', '.en_US.', $name )] ?? $output ) )
		$sameWords[] = $name;
}

check( 'each of the '. count( $starter ). ' starter pages is one document in the language of its visitor, with one title that says something, one main part and no more than one h1'. ( $undrawn === [] ? '' : ' - not '. implode( ', ', $undrawn ) ),
	count( $starter ) === 8 && $undrawn === [] );
check( '...and each is drawn in both languages, with other words in the title and the main part of each'. ( $sameWords === [] ? '' : ' - not '. implode( ', ', $sameWords ) ), $sameWords === [] );

foreach( $delivered as $name => $output )
	if( str_ends_with( $name, '.html' ) === true )
		check( $name. ' has no call and no fill left over', preg_match( '/\[\[|\[(?:template|title|navigation|logo|image|localepicker|jstext|assets|json|csrf)[ \]]/', (string) preg_replace( '/<!--.*?-->/s', '', $output ) ) !== 1 );

check( 'every file of the site that a delivered page or the workbench links - a stylesheet, a script, a picture, an icon - is there'. ( $missing === [] ? '' : ' - not '. implode( ', ', array_slice( $missing, 0, 6 ) ) ), $missing === [] );

// The mails of the form: who gets them, what they are called, what the fields are called, and the two templates drawn - the places the form fills afterwards, with the
// time of the day in them, are the only fills that stand
$mail = explode( '### ', $delivered['mail.txt'] );
$said = preg_match_all( '/^(?:subject|subject user|label [a-z0-9-]+): \S/m', $mail[0] );
$asked = preg_match_all( '/^(?:subject|subject user|label [a-z0-9-]+):/m', $mail[0] );
$unfilled = [];

foreach( array_slice( $mail, 1 ) as $drawn ) {

	preg_match_all( '/\[\[([^\]]*)\]\]/', $drawn, $found );
	$unfilled = array_merge( $unfilled, array_filter( $found[1], static fn( string $fill ): bool => preg_match( '/^[a-z]+$/', $fill ) !== 1 ) );

	if( preg_match_all( '#<html lang="de"#', $drawn ) !== 1 || substr_count( $drawn, '</html>' ) !== 1 || preg_match( '/\[(?:template|navigation|image|json|csrf)[ \]]/', $drawn ) === 1 )
		$unfilled[] = 'no document: '. substr( $drawn, 0, 20 );
}

check( 'the mails of the form have an owner with an address, a subject each and a name for each field, and both are drawn as a document in the language of the request, with no fill left but the places the form fills'. ( $unfilled === [] ? '' : ' - '. implode( ', ', $unfilled ) ),
	preg_match( '/^owner: \S+@\S+$/m', $mail[0] ) === 1 && $asked >= 3 && $said === $asked && count( $mail ) === 3 && $unfilled === [] );

// The maintenance page for a visitor, in both languages, and the page a signed-in account gets while it is on
$maintenance = [];

foreach( explode( '### ', $delivered['maintenance.html'] ) as $part )
	if( $part !== '' )
		$maintenance[strtok( $part, "\n" )] = substr( $part, strlen( strtok( $part, "\n" ) ) + 1 );

$heading = static fn( string $page ): string => preg_match( '#<h1[^>]*>(.*?)</h1>#s', $page, $found ) === 1 ? trim( $found[1] ) : '';

check( 'a visitor of either language is answered 503 with the maintenance page, one document with one h1 and no call or fill left over',
	array_keys( $maintenance ) === [ 'de_DE drawn 503', 'en_US drawn 503', 'banner' ] && pagesDocument( $maintenance['de_DE drawn 503'] ) === true && pagesDocument( $maintenance['en_US drawn 503'] ) === true
	&& preg_match_all( '#<h1[\s>]#', $maintenance['de_DE drawn 503'] ) === 1 && str_contains( $maintenance['de_DE drawn 503']. $maintenance['en_US drawn 503'], '[[' ) === false );
check( '...and a signed-in account is answered the page itself: the start page with its own h1, not the maintenance page',
	pagesDocument( $maintenance['banner'] ?? '', 'de' ) === true && $heading( $maintenance['banner'] ?? '' ) !== '' && $heading( $maintenance['banner'] ?? '' ) === $heading( $delivered['home.de_DE.html'] )
	&& $heading( $maintenance['banner'] ?? '' ) !== $heading( $maintenance['de_DE drawn 503'] ?? '' ) );

// The workbench with a panel open: one document, the token of the session for its requests, what its script reads on its root, and no script that the policy of the page would refuse
$outside = (string) preg_replace( '#<script\b.*?</script>|<!--.*?-->#s', '', $workbench );
preg_match_all( '#<script\b([^>]*)>#', $workbench, $scripts );
preg_match( '#\sdata-locales="([^"]*)"#', $workbench, $locales );
$locales = json_decode( html_entity_decode( $locales[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8' ), true );

check( 'the workbench is one document in the language of the account, carries the token of the session once and has no call and no fill left over outside its scripts',
	pagesDocument( $workbench, 'de' ) === true && substr_count( $workbench, 'name="_csrf" value="'. str_repeat( 'c', 64 ). '"' ) === 1 && str_contains( $outside, '[[' ) === false
	&& preg_match( '/\[(?:template|navigation|image|jstext|assets|json|csrf)[ \]]/', $outside ) !== 1 );
check( '...every script of it is a file or carries the nonce of the request, and its root names the languages of the site for the script',
	$scripts[1] !== [] && array_filter( $scripts[1], static fn( string $attributes ): bool => str_contains( $attributes, ' src="' ) === false && str_contains( $attributes, ' nonce="'. str_repeat( 'a', 32 ). '"' ) === false ) === []
	&& is_array( $locales ) === true && array_column( $locales, 'locale' ) === [ 'de_DE', 'en_US' ] );


// --- A fresh installation, as a visitor meets it: the structure of the pages, not their markup -------------------

echo "The starter site as a visitor meets it - the structure of its pages\n";

// With the tools next to the project, so that the files of the kernel are files of the site as they are of an installation
$site = pagesSite( true );
$ignored = ninoWarnings();
$visits = [];

// The pages by what they are, at the address the site itself names for each in the language of the visit; 'nowhere' is an address no page has
foreach( [ 'de_DE', 'en_US' ] as $locale ) {

	$appData = pagesBoot( $site, $locale );

	foreach( [ 'home' => '/', 'contact' => '[[/_nino/webpage/contact/uri]]', 'imprint' => '[[/_nino/webpage/legal/imprint/uri]]', 'nowhere' => '/there-is-no-such-page', 'privacy' => '[[/_nino/webpage/legal/privacy/uri]]' ] as $page => $address )
		$visits[$locale. ' '. $page] = pagesVisit( $site, $locale, \Nino\Html::renderHtml( $appData, $address ) ) + [ 2 => \Nino\Html::renderHtml( $appData, $address ) ];
}

$noticed = ninoWarnings();

// The same pages as a preview that asked for the trace: comments where the nodes are drawn, and none where a comment would be text
$traced = [];

foreach( [ '/', $visits['de_DE contact'][2] ] as $uri ) {

	$appData = pagesBoot( $site, 'de_DE' );
	ninoUser( $appData, 'trace@example.com', [ '/_admin/builder/manage' ] );
	$token = \Nino\Preview::issue( $appData, 'builder', '/_admin/builder/manage', [] );
	\Nino\Callbacks::registerCallback( $appData, '/nino/http/request', static function( array &$appData, array &$request ): void {
		\Nino\Preview::held( $appData, $request, 'builder', '/_admin/builder/manage' ) !== null && \Nino\Preview::trace( $appData );
	} );
	$request = \Nino\request( $appData, [ 'REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $uri. '?nino-preview='. $token, 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => 'example.com', 'HTTPS' => 'on' ] );
	$traced[$uri] = (string) ( $request['/nino/http/response']['body'] ?? '' );
}

// A page of the components of the test feature - a band with a title and a button, a band of three cards and one more, and a block of JSON-LD with calls in it - put in place
// of the page of the site, with the feature on, drawn with the trace as a preview asks for it
file_put_contents( $site. '/private/templates/page-home.tpl', implode( "\n", [
	'<script type="application/ld+json">{ "name": [json /project/company/general/name], "address": [json /project/company/contact/address] }</script>',
	'[band-wrap id="hero"][band-row][band-col]',
	'	[band-title tag="h1" text="One"]',
	'	[band-subtitle text="Two"]',
	'	[lever text="Three" href="/contact"]',
	'[/band-col][/band-row][/band-wrap]',
	'[band-wrap id="cards"][band-row]',
	'	[band-col look="card"][band-title text="Card one"][prose text="Text one"][/band-col]',
	'	[band-col look="card"][band-title text="Card two"][prose text="Text two"][/band-col]',
	'	[band-col look="card"][band-title text="Card three"][prose text="Text three"][/band-col]',
	'[/band-row][/band-wrap]',
	'[band-wrap id="more"][band-row][band-col][band-title text="Four"][prose text="Five"][lever text="Six" href="/"][/band-col][/band-row][/band-wrap]',
] ) );
$appData = pagesBoot( $site, 'de_DE', true );
ninoUser( $appData, 'trace@example.com', [ '/_admin/builder/manage' ] );
$token = \Nino\Preview::issue( $appData, 'builder', '/_admin/builder/manage', [] );
\Nino\Callbacks::registerCallback( $appData, '/nino/http/request', static function( array &$appData, array &$request ): void {
	\Nino\Preview::held( $appData, $request, 'builder', '/_admin/builder/manage' ) !== null && \Nino\Preview::trace( $appData );
} );
$request = \Nino\request( $appData, [ 'REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/?nino-preview='. $token, 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => 'example.com', 'HTTPS' => 'on' ] );
$tracedKit = (string) ( $request['/nino/http/response']['body'] ?? '' );

$ignored = ninoWarnings();
\Nino\Filesystem::removeDir( $site );
\Nino\Filesystem::removeDir( NINO_FEATURES_DIR );

$misplaced = 0;
$invalid = 0;

// the pages of the html site carry no trace; the page of the test feature carries it everywhere a component is drawn
foreach( $traced + [ 'kit' => $tracedKit ] as $body ) {

	// The comments the templates carry of their own are text of the template, which names a textarea in one
	$body = (string) preg_replace( '/<!--(?!\/?nino:).*?-->/s', '', $body );
	$misplaced += preg_match_all( '#<(script|style|title|textarea)\b[^>]*>(?:(?!</\1>).)*?<!--/?nino:#is', $body ) + preg_match_all( '#<[a-z][^<>]*<!--/?nino:#i', $body );

	if( preg_match_all( '#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', $body, $found ) > 0 )
		foreach( $found[1] as $json )
			$invalid += json_decode( $json, true ) === null ? 1 : 0;
}

check( 'the titles and the buttons of a page of components, drawn by their renderers, carry the mark of their source as the content of their element',
	preg_match_all( '#<h[1-3] class="band-title[^>]*><!--nino:s [^>]*-->#', $tracedKit ) >= 3 && preg_match_all( '#<a class="lever[^>]*><!--nino:s [^>]*-->#', $tracedKit ) >= 1 && substr_count( $tracedKit, '<!--nino:n' ) > 20 );
check( 'the pages of a preview that asked for the trace carry it where a component is drawn - the html starter site has none, and its pages hold no comment of the trace - and no comment stands in a script, a style, a title, a textarea or a tag, and what a page holds as JSON-LD is JSON',
	$misplaced === 0 && $invalid === 0 && substr_count( implode( '', $traced ), '<!--nino:n' ) === 0 && substr_count( $tracedKit, 'application/ld+json' ) === 1 );

check( 'the start page, the contact page, the imprint and the privacy policy answer 200 at the address the site names for them, and an address that is not there 404, in both languages',
	array_column( $visits, 0 ) === [ 200, 200, 200, 404, 200, 200, 200, 200, 404, 200 ] && array_filter( array_column( $visits, 2 ), static fn( string $address ): bool => str_starts_with( $address, '/' ) === false ) === [] );

$structure = [];
$leftOver = [];
$emptyNames = [];
$order = [];

foreach( $visits as $label => [ , $body ] ) {

	$structure[$label] = [ preg_match_all( '#<header[\s>]#', $body ), preg_match_all( '#<footer[\s>]#', $body ), preg_match_all( '#<h1[\s>]#', $body ) ];

	// What the page says in its comments is the template's own explanation
	if( preg_match( '/\[\[|\[(?:template|section-[a-z]+|header-[a-z]+|footer-[a-z]+|button|text|image|spacer|html|csrf|navigation|legal|localepicker)[ \]]/', (string) preg_replace( '/<!--.*?-->/s', '', $body ) ) === 1 )
		$leftOver[] = $label;

	if( str_contains( $body, 'aria-label=""' ) === true )
		$emptyNames[] = $label;

	// The parts of a page in their order: the header, the main part with the h1 in it, the footer
	$at = array_map( static fn( string $mark ): int|false => strpos( $body, $mark ), [ '<header', '<main', '<h1', '</main>', '<footer' ] );

	if( in_array( false, $at, true ) === true || $at !== array_values( array_unique( $at ) ) || max( $at ) !== $at[4] || $at[0] > $at[1] || $at[1] > $at[2] || $at[2] > $at[3] )
		$order[] = $label;
}

check( 'every page has the frame once - one header and one footer - and one h1',
	array_filter( $structure, static fn( array $counts ): bool => $counts !== [ 1, 1, 1 ] ) === [] );
check( '...in this order: the header, the main part with the h1 in it, the footer - and no link of a page is a telephone address the visitor\'s own spelling would break: no tel: link'. ( $order === [] ? '' : ' - not '. implode( ', ', $order ) ),
	$order === [] && preg_match( '/href="tel:/', implode( '', array_column( $visits, 1 ) ) ) !== 1 );
// The fresh site, page by page: its language, its one main part, and the entries of the menus that are the page shown - links with the mark in the header and in the footer
$menuMarks = [];
$mains = [];
$languages = [];

foreach( $visits as $label => [ , $body ] ) {

	preg_match_all( '#<(header|footer)[\s>].*?</\1>#s', $body, $frames );
	preg_match_all( '#<nav[\s>].*?</nav>#s', implode( '', $frames[0] ), $navs );
	preg_match_all( '#<a href="([^"]*)" aria-current="page"#', implode( '', $navs[0] ), $marked );
	$menuMarks[$label] = array_values( array_unique( $marked[1] ) );
	$mains[$label] = substr_count( $body, '<main' );
	$languages[$label] = preg_match( '#<html lang="([a-z]+)">#', $body, $lang ) === 1 ? $lang[1] : '';
}

check( 'every page of the fresh site has one main part and says its language: de on the pages of the German visit, en on those of the English one', array_values( array_unique( $mains ) ) === [ 1 ]
	&& array_values( array_unique( array_map( static fn( string $label ): string => $languages[$label], array_filter( array_keys( $visits ), static fn( string $label ): bool => str_starts_with( $label, 'de_DE' ) ) ) ) ) === [ 'de' ]
	&& array_values( array_unique( array_map( static fn( string $label ): string => $languages[$label], array_filter( array_keys( $visits ), static fn( string $label ): bool => str_starts_with( $label, 'en_US' ) ) ) ) ) === [ 'en' ] );
check( '...the menus mark the start page on the start page and the contact page on the contact page, each by its own address and no other entry, and no entry on the pages that are in no menu',
	$menuMarks['de_DE home'] === [ '/' ] && $menuMarks['en_US home'] === [ '/' ] && $menuMarks['de_DE contact'] === [ $visits['de_DE contact'][2] ] && $menuMarks['en_US contact'] === [ $visits['en_US contact'][2] ]
	&& $menuMarks['de_DE imprint'] === [] && $menuMarks['de_DE privacy'] === [] && $menuMarks['de_DE nowhere'] === [] && $menuMarks['en_US nowhere'] === [] );
check( '...the imprint holds the sections of the imprint and the privacy policy those of the privacy policy, in both languages, under one h1 and h2s',
	array_filter( [ 'de_DE imprint' => 'legal', 'en_US imprint' => 'legal', 'de_DE privacy' => 'privacy', 'en_US privacy' => 'privacy' ], static function( string $type, string $label ) use ( $visits ): bool {
		$body = $visits[$label][1];
		$other = $type === 'legal' ? 'privacy' : 'legal';
		return substr_count( $body, 'id="'. $type. '-' ) < 1 || str_contains( $body, 'id="'. $other. '-' ) === true || substr_count( $body, '<h1' ) !== 1 || str_contains( $body, '<h2>' ) === false;
	}, ARRAY_FILTER_USE_BOTH ) === [] );
check( '...no page has a call or a fill left over, and no page has a menu or a button with no name'. ( $leftOver === [] ? '' : ' - '. implode( ', ', $leftOver ) ), $leftOver === [] && $emptyNames === [] );
check( '...and the log has no notice and no warning from drawing any of them'. ( $noticed === [] ? '' : ' - '. substr( implode( ' | ', array_unique( $noticed ) ), 0, 300 ) ), $noticed === [] );

$ignored = ninoWarnings();

$empty = [];
ninoDone( $empty );
