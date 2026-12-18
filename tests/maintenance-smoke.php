<?php
declare(strict_types=1);

/**
 *	Nino								A compact filesystembased php framework
 *	maintenance-smoke.php	Dependency-free smoke test for \Nino\Modules\Maintenance: the one
 *											switch that answers every page with a 503, what stays reachable, the
 *											page in the visitor's language or the project's own, and the banner
 *											a signed-in account sees. Runs against an isolated sandbox
 *											directory, never touches the real project data.
 *
 *	Usage: php tests/maintenance-smoke.php
 */

require __DIR__. '/harness.php';

// The words of the module, as its text files have them: what a page says is compared with them, and no wording is spelled out here
$pageWords = [];
$bannerWords = [];
foreach( [ 'de_DE', 'en_US' ] as $wordsLocale ) {
	$pageWords[$wordsLocale] = include __DIR__. '/../_nino/Nino/Modules/Maintenance/install/text/'. $wordsLocale. '.php';
	$bannerWords[$wordsLocale] = include __DIR__. '/../_nino/Nino/Modules/Maintenance/text/'. $wordsLocale. '.php';
}
// Each as the page shows it: escaped, the line breaks of the text as <br />
$pageTitle = static fn( string $locale ): string => htmlspecialchars( (string) ( $pageWords[$locale]['[[/module/maintenance/page/title]]'] ?? '' ), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
$pageText = static fn( string $locale ): string => nl2br( htmlspecialchars( (string) ( $pageWords[$locale]['[[/module/maintenance/page/text]]'] ?? '' ), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) );
$bannerWord = static fn( string $locale, string $name ): string => htmlspecialchars( (string) ( $bannerWords[$locale]['[[/_admin/maintenance/banner/'. $name. ']]'] ?? '' ), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
check( 'the module has words for its page and its banner in German and English, none of them empty, each language in words of its own',
	array_filter( [ $pageTitle( 'de_DE' ), $pageTitle( 'en_US' ), $pageText( 'de_DE' ), $pageText( 'en_US' ), $bannerWord( 'de_DE', 'text' ), $bannerWord( 'en_US', 'text' ), $bannerWord( 'de_DE', 'link' ) ], static fn( string $word ): bool => trim( $word ) === '' ) === []
	&& $pageTitle( 'de_DE' ) !== $pageTitle( 'en_US' ) && $pageText( 'de_DE' ) !== $pageText( 'en_US' ) && $bannerWord( 'de_DE', 'text' ) !== $bannerWord( 'en_US', 'text' ) );

// Build an isolated sandbox appData, bypassing Nino\init()'s session/error-handler bootstrap
$appData = ninoSandbox( 'maintenance' );
$sandbox = ninoSandboxDir( $appData );

echo "Sandbox: $sandbox\n\n";


// --- Modules\Maintenance ---------------------------------------------------

echo "Modules\\Maintenance - one switch answers every page with 503\n";

// A request as Http::request()/response() would leave it before this
// module's global callback runs - same shape as cacheRequest() in http-smoke.php.
function maintenanceRequest( string $uri, string $method = 'GET', array $route = [] ): array {
	return [
		'/nino/http/request' => [
			'method' 		=> $method,
			'rawMethod'	=> $method,
			'uri' 			=> $uri,
			'query' 		=> [],
		],
		// The route's own fields are mixed into the answer by Http::response()
		// before this module's callback runs
		'/nino/http/response' => array_merge( [
			'uri' 				=> $uri,
			'locale' 			=> 'de_DE',
			'statusCode'	=> 200,
			'header' 			=> [],
			'body' 				=> '<html>page</html>',
		], $route ),
	];
}

unset( $appData['./nino/auth/current'] );
$appData['/nino/maintenance/status'] = false;
unset( $appData['/nino/maintenance/retry'] );

$off = maintenanceRequest( '/' );
check( 'status off changes nothing', \Nino\Modules\Maintenance::_prepare( $appData, $off ) === false );
check( '...the response is left exactly as it was', $off['/nino/http/response']['statusCode'] === 200 && $off['/nino/http/response']['body'] === '<html>page</html>' );

// --- status on ---

$appData['/nino/maintenance/status'] = true;
$appData['/nino/maintenance/retry'] = 120;

$home = maintenanceRequest( '/' );
check( 'status on: an anonymous GET of / is answered here', \Nino\Modules\Maintenance::_prepare( $appData, $home ) === true );
check( '...with statusCode 503', $home['/nino/http/response']['statusCode'] === 503 );
check( '...Retry-After from the configured seconds', $home['/nino/http/response']['header']['Retry-After'] === '120' );
check( '...Cache-Control: no-store', $home['/nino/http/response']['header']['Cache-Control'] === 'no-store' );
/*	The sandbox has neither a page-maintenance.tpl nor the module's directory: no template and no text file can be read, and the module holds no
	wording in its code - the page is its built-in body, the status 503 as the heading and the title, no paragraph, and no fill or placeholder left	*/
$fallbackPage = (string) $home['/nino/http/response']['body'];
$fallbackHeading = preg_match( '~<h1>([^<]*)</h1>~', $fallbackPage, $fallbackFound ) === 1 ? $fallbackFound[1] : '';
check( '...the built-in fallback body, no template and no text file on this sandbox: one document whose title is its heading, the status as that heading, no paragraph, and nothing left unfilled',
	$fallbackHeading === (string) $home['/nino/http/response']['statusCode'] && str_contains( $fallbackPage, '<title>'. $fallbackHeading. '</title>' ) === true && str_contains( $fallbackPage, '<p>' ) === false
	&& substr_count( $fallbackPage, '<html lang="en">' ) === 1 && substr_count( $fallbackPage, '</html>' ) === 1 && preg_match( '/\[\[|%\d\$s/', $fallbackPage ) !== 1 );

// /_admin and everything below it keeps working, so an operator can still
// log in and switch this back off
check( '/_admin is untouched', \Nino\Modules\Maintenance::_prepare( $appData, maintenanceRequest( '/_admin' ) ) === false );
check( '...and a screen below it too', \Nino\Modules\Maintenance::_prepare( $appData, maintenanceRequest( '/_admin/config' ) ) === false );

// A module endpoint is answered too - the site is down for a form
// submission exactly as much as for the page it sits on
$formPost = maintenanceRequest( '/.form', 'POST' );
check( 'a /.form POST is answered with the maintenance page as well', \Nino\Modules\Maintenance::_prepare( $appData, $formPost ) === true );
check( '...with statusCode 503', $formPost['/nino/http/response']['statusCode'] === 503 );

// A signed-in account sees the site as it is
$appData['./nino/auth/current'] = [ 'mail' => 'operator@example.com', 'perms' => [] ];
$signedIn = maintenanceRequest( '/' );
check( 'a signed-in user gets the page, not the 503', \Nino\Modules\Maintenance::_prepare( $appData, $signedIn ) === false );
check( '...the response is left exactly as it was', $signedIn['/nino/http/response']['statusCode'] === 200 && $signedIn['/nino/http/response']['body'] === '<html>page</html>' );
unset( $appData['./nino/auth/current'] );

// init() takes the full-page cache out of the loop at runtime, without
// persisting anything - config.php's own /nino/cache/status is untouched
$appData['/nino/cache/status'] = true;
\Nino\Modules\Maintenance::init( $appData );
check( '/nino/cache/status is false at runtime while maintenance is on', $appData['/nino/cache/status'] === false );

$appData['/nino/maintenance/status'] = false;
$appData['/nino/cache/status'] = true;
\Nino\Modules\Maintenance::init( $appData );
check( '...and left alone while maintenance is off', $appData['/nino/cache/status'] === true );

// A route that says 'maintenance' => false stays reachable. The login is one: an
// operator who is not signed in has to be able to sign in, and the answer to that
// POST was the 503 page, the workbench's login form included. Auth carries the
// field on its route, and the module reads it from the answer Http::response()
// has mixed the route into - one mechanism, whatever the route is
$appData['/nino/maintenance/status'] = true;
unset( $appData['./nino/auth/current'] );
$authApp = $appData;
\Nino\Auth::init( $authApp );
$loginRoute 	= $authApp['/nino/http/routes']['POST://.nino/auth/login'] ?? [];
$logoutRoute 	= $authApp['/nino/http/routes']['POST://.nino/auth/logout'] ?? [];
check( 'Auth\'s login route carries the field, its logout route does not', ( $loginRoute['maintenance'] ?? null ) === false && isset( $logoutRoute['maintenance'] ) === false );
$loginPost = maintenanceRequest( '/.nino/auth/login', 'POST', $loginRoute );
check( 'the login POST of a visitor who is not signed in is not answered with the maintenance page', \Nino\Modules\Maintenance::_prepare( $appData, $loginPost ) === false
	&& $loginPost['/nino/http/response']['statusCode'] === 200 && $loginPost['/nino/http/response']['body'] === '<html>page</html>' );
$loginGet = maintenanceRequest( '/.nino/auth/login', 'GET' );
$logoutPost = maintenanceRequest( '/.nino/auth/logout', 'POST', $logoutRoute );
check( '...only a route that says so: anything else at the address, and the logout, is still the maintenance page', \Nino\Modules\Maintenance::_prepare( $appData, $loginGet ) === true
	&& \Nino\Modules\Maintenance::_prepare( $appData, $logoutPost ) === true );
$legalPage = maintenanceRequest( '/impressum', 'GET', [ 'uri' => '/legal/imprint', 'maintenance' => false ] );
check( 'any route with the field is reachable, a page of the Legal module among them', \Nino\Modules\Maintenance::_prepare( $appData, $legalPage ) === false && $legalPage['/nino/http/response']['statusCode'] === 200 );
$notQuite = [ maintenanceRequest( '/x', 'GET', [ 'maintenance' => true ] ), maintenanceRequest( '/x', 'GET', [ 'maintenance' => 'false' ] ), maintenanceRequest( '/x', 'GET', [ 'maintenance' => 0 ] ), maintenanceRequest( '/x', 'GET', [ 'maintenance' => null ] ) ];
check( '...and only the boolean false counts: true, a string, 0 and null are the maintenance page', array_unique( array_map( static function( array $request ) use ( &$appData ): bool { return \Nino\Modules\Maintenance::_prepare( $appData, $request ); }, $notQuite ) ) === [ true ] );
$appData['/nino/maintenance/status'] = false;

/*	The page the module brings. It is its own template per language, read
	from the module's directory - the sandbox has no _nino/, so these point
	the file system at the checkout, as the workbench's own render test does,
	while the text, the templates and the config stay in the sandbox. The
	site's native language is the page's, whatever language the route asked
	for: the visitor has chosen nothing, and this page is not the site's	*/
$moduleApp = $appData;
$moduleApp['./nino/filesystem/path'] = dirname( __DIR__ );
// A path is remembered per file name, and the earlier checks have asked for
// these names with the sandbox as the root
unset( $moduleApp['./nino/filesystem/cache'] );
$moduleApp['/nino/maintenance/status'] = true;
$moduleApp['/nino/locales/available'] = [ 'de_DE', 'en_US', 'fr_FR' ];
unset( $moduleApp['./nino/auth/current'] );
\Nino\Runtime::unsetSessionValue( $moduleApp, './nino/locales/current' );

$german = maintenanceRequest( '/' );
$german['/nino/http/response']['locale'] = 'en_US';
\Nino\Locales::useLocale( $moduleApp, 'en_US' );
check( 'native de_DE: the module\'s German page, though the route asked for en_US', \Nino\Modules\Maintenance::_prepare( $moduleApp, $german ) === true
	&& str_contains( $german['/nino/http/response']['body'], '<html lang="de">' ) === true );
check( '...with the module\'s German defaults for the two texts', str_contains( $german['/nino/http/response']['body'], '<h1>'. $pageTitle( 'de_DE' ). '</h1>' ) === true
	&& str_contains( $german['/nino/http/response']['body'], $pageText( 'de_DE' ) ) === true && str_contains( $german['/nino/http/response']['body'], '[[' ) === false );
check( '...answered as the 503 it is, in the native locale', $german['/nino/http/response']['statusCode'] === 503 && $german['/nino/http/response']['locale'] === 'de_DE' && \Nino\Locales::getCurrentLocale( $moduleApp ) === 'de_DE' );
check( '...and nothing was written into the visitor\'s session', \Nino\Runtime::getSessionValue( $moduleApp, './nino/locales/current', 'unwritten' ) === 'unwritten' );

$moduleApp['/nino/locales/native'] = 'en_US';
$english = maintenanceRequest( '/' );
\Nino\Modules\Maintenance::_prepare( $moduleApp, $english );
check( 'native en_US: the English page', str_contains( $english['/nino/http/response']['body'], '<html lang="en">' ) === true
	&& str_contains( $english['/nino/http/response']['body'], '<h1>'. $pageTitle( 'en_US' ). '</h1>' ) === true && str_contains( $english['/nino/http/response']['body'], $pageText( 'en_US' ) ) === true );

$moduleApp['/nino/locales/native'] = 'fr_FR';
$french = maintenanceRequest( '/' );
\Nino\Modules\Maintenance::_prepare( $moduleApp, $french );
/*	The template is the English one; its words are the module's for the language of the page, and for fr_FR there is no file - they are the
	English file's, read from it	*/
$frenchBody = (string) $french['/nino/http/response']['body'];
check( 'a native language the module has no page for gets the English one, in that locale', str_contains( $frenchBody, '<html lang="en">' ) === true
	&& str_contains( $frenchBody, '<h1>'. $pageTitle( 'en_US' ). '</h1>' ) === true && str_contains( $frenchBody, '<p>'. $pageText( 'en_US' ). '</p>' ) === true
	&& $pageTitle( 'en_US' ) !== $pageTitle( 'de_DE' ) && str_contains( $frenchBody, '[[' ) === false && $french['/nino/http/response']['locale'] === 'fr_FR' );

/*	A copy of the module whose English file gives nothing - a file with no value, then one that is no array, then none at all: the page still
	answers, with the status as its heading and no paragraph, no placeholder and no PHP notice. The language of the page has no file here either	*/
$bareDir = $sandbox. '/bare';
mkdir( $bareDir. '/_nino/Nino/Modules/Maintenance/install/text', 0777, true );
mkdir( $bareDir. '/_nino/Nino/Modules/Maintenance/templates', 0777, true );
foreach( [ 'en_US', 'de_DE' ] as $templateLocale )
	copy( __DIR__. '/../_nino/Nino/Modules/Maintenance/templates/page-maintenance.'. $templateLocale. '.tpl', $bareDir. '/_nino/Nino/Modules/Maintenance/templates/page-maintenance.'. $templateLocale. '.tpl' );
$bareFile = $bareDir. '/_nino/Nino/Modules/Maintenance/install/text/en_US.php';
$bareApp = $moduleApp;
$bareApp['./nino/filesystem/path'] = $bareDir;
$bareApp['/nino/locales/native'] = 'fr_FR';
$bareChecks = [];
foreach( [
	'a file with no value'	=> "<?php return [ '[[/module/maintenance/page/title]]' => '', '[[/module/maintenance/page/text]]' => '' ];",
	'a file that is no array'	=> '<?php return 1;',
	'no file'								=> null,
] as $bareName => $bareSource ) {
	if( $bareSource === null )
		is_file( $bareFile ) === true && unlink( $bareFile );
	else
		file_put_contents( $bareFile, $bareSource );
	unset( $bareApp['./nino/filesystem/cache'] );
	$bare = maintenanceRequest( '/' );
	$bareWarnings = ninoErrors( function() use ( &$bareApp, &$bare ) {
		\Nino\Modules\Maintenance::_prepare( $bareApp, $bare );
	}, $bareFailure );
	$bareBody = (string) $bare['/nino/http/response']['body'];
	$bareChecks[$bareName] = $bare['/nino/http/response']['statusCode'] === 503 && $bareWarnings === [] && $bareFailure === null
		&& preg_match( '~<h1>([^<]*)</h1>~', $bareBody, $bareFound ) === 1 && $bareFound[1] === '503' && str_contains( $bareBody, '<p>' ) === false
		&& str_contains( $bareBody, '[[' ) === false && str_contains( $bareBody, '<html lang="en">' ) === true;
}
check( 'the module\'s English file gives no value, is no array, or is missing: the page is the 503 with the status as its heading, no paragraph, no placeholder and no notice', $bareChecks === [ 'a file with no value' => true, 'a file that is no array' => true, 'no file' => true ] );

// What becomes a path is checked first
$moduleApp['/nino/locales/native'] = '../../x';
\Nino\Locales::useLocale( $moduleApp, 'de_DE' );
$odd = maintenanceRequest( '/' );
check( 'a native locale that is no locale id is not made part of a path: the page of the current one is shown', \Nino\Modules\Maintenance::_prepare( $moduleApp, $odd ) === true
	&& str_contains( $odd['/nino/http/response']['body'], '<html lang="de">' ) === true );
$moduleApp['/nino/locales/native'] = 'de_DE';

// A project's own text wins over the module's default, and is escaped - the
// page is output and a title is something a person typed
\Nino\Html::addFills( $moduleApp, [ '/module/maintenance/page/title' => 'Back <b>soon</b> & "soon"', '/module/maintenance/page/text' => "Line one\nLine <two>" ], '*' );
$filledPage = maintenanceRequest( '/' );
\Nino\Modules\Maintenance::_prepare( $moduleApp, $filledPage );
check( 'a project\'s /module/maintenance/page/title and /module/maintenance/page/text win over the module\'s defaults - on the module\'s page', str_contains( $filledPage['/nino/http/response']['body'], '<h1>Back &lt;b&gt;soon&lt;/b&gt; &amp; &quot;soon&quot;</h1>' ) === true
	&& str_contains( $filledPage['/nino/http/response']['body'], '<p>Line one<br />' ) === true && str_contains( $filledPage['/nino/http/response']['body'], 'Line &lt;two&gt;' ) === true );
check( '...and no markup of theirs reaches the page', str_contains( $filledPage['/nino/http/response']['body'], '<b>' ) === false && str_contains( $filledPage['/nino/http/response']['body'], '<two>' ) === false );

// The links to the legal pages carry the pages' names, stored with their quotes
// and brackets as entities: escaped once, and no bracket left for the render
// pass that follows
$moduleApp['/nino/modules'][] = '\\Nino\\Modules\\Legal';
$moduleApp['/nino/dir'] = '';
\Nino\Modules\Legal::routes( $moduleApp );
\Nino\Html::addFills( $moduleApp, [ '/_nino/webpage/legal/imprint/name' => \Nino\Text::sanitizeValue( 'Tom\'s "Impressum" [[x]]', 'plain' ) ], '*' );
$legalLinks = maintenanceRequest( '/' );
\Nino\Modules\Maintenance::_prepare( $moduleApp, $legalLinks );
check( 'a legal page named with a quote and an apostrophe is escaped once in the maintenance page', str_contains( $legalLinks['/nino/http/response']['body'], '>Tom&#039;s &quot;Impressum&quot; ' ) === true
	&& str_contains( $legalLinks['/nino/http/response']['body'], '&amp;#' ) === false && str_contains( $legalLinks['/nino/http/response']['body'], '&amp;quot;' ) === false );
check( '...and its brackets are entities', str_contains( $legalLinks['/nino/http/response']['body'], '&#91;&#91;x&#93;&#93;' ) === true && str_contains( $legalLinks['/nino/http/response']['body'], '[[x]]' ) === false );
\Nino\Html::addFills( $moduleApp, [ '/_nino/webpage/legal/imprint/name' => '' ], '*' );
$moduleApp['/nino/modules'] = array_values( array_filter( $moduleApp['/nino/modules'], static fn( string $class ): bool => $class !== '\\Nino\\Modules\\Legal' ) );

// A project's own template keeps the language of the route: it wears the
// site's design, and the site is in the visitor's language
$moduleApp['/nino/locales/native'] = 'de_DE';
\Nino\Filesystem::putFileContent( $moduleApp, '/templates/page-maintenance.tpl', '<main><h1>own</h1></main>' );
\Nino\Modules\Template::init( $moduleApp );
$ownRequest = maintenanceRequest( '/' );
$ownRequest['/nino/http/response']['locale'] = 'en_US';
\Nino\Modules\Maintenance::_prepare( $moduleApp, $ownRequest );
check( 'a project\'s page-maintenance.tpl wins, and is rendered in the language of the route, not forced to the native one', str_contains( $ownRequest['/nino/http/response']['body'], '<h1>own</h1>' ) === true
	&& $ownRequest['/nino/http/response']['locale'] === 'en_US' && \Nino\Locales::getCurrentLocale( $moduleApp ) === 'en_US' );
@unlink( \Nino\Filesystem::path( $moduleApp, '/templates/page-maintenance.tpl' ) );

// The banner a signed-in account gets while the site shows everybody else the
// maintenance page. /nino/http/output runs on the finished page, after every
// fill is replaced, so the link is built from the directory
$bannerApp = $moduleApp;
\Nino\Locales::useLocale( $bannerApp, 'de_DE' );
$bannerApp['/nino/dir'] = '/shop';
$bannerApp['./nino/auth/current'] = [ 'mail' => 'operator@example.com', 'perms' => [ '/_admin/maintenance/manage' ] ];
$pageHtml = '<!doctype html><html><head><title>x</title></head><body class="home"><main>page</main></body></html>';
$outputRequest = static function( string $uri = '/', mixed $body = null, array $header = [] ) use ( $pageHtml ): array {
	return [
		'/nino/http/request'	=> [ 'method' => 'GET', 'uri' => $uri ],
		'/nino/http/response'	=> [ 'statusCode' => 200, 'header' => $header, 'body' => $body ?? $pageHtml ],
	];
};

$bannered = $outputRequest();
\Nino\Modules\Maintenance::callbackOutput( $bannerApp, $bannered );
$bannerBody = $bannered['/nino/http/response']['body'];
check( 'a signed-in account gets the banner once, right after the opening <body> - in the flow, not fixed', substr_count( $bannerBody, 'role="status"' ) === 1
	&& str_contains( $bannerBody, '<body class="home"><div role="status"' ) === true && str_contains( $bannerBody, 'position:fixed' ) === false && str_contains( $bannerBody, 'position:relative' ) === true && preg_match( '/z-index:\d+/', $bannerBody ) === 1 && str_contains( $bannerBody, '<main>page</main>' ) === true );
check( '...in the current language, with the words of the module\'s own text file', str_contains( $bannerBody, $bannerWord( 'de_DE', 'text' ) ) === true );
check( '...and with the account\'s permission, a link built from the project directory', str_contains( $bannerBody, '<a href="/shop/_admin#maintenance"' ) === true && str_contains( $bannerBody, '>'. $bannerWord( 'de_DE', 'link' ). '</a>' ) === true && str_contains( $bannerBody, '[[' ) === false );

\Nino\Locales::useLocale( $bannerApp, 'fr_FR' );
$frenchBanner = $outputRequest();
\Nino\Modules\Maintenance::callbackOutput( $bannerApp, $frenchBanner );
check( 'a language without words of its own gets the English ones', str_contains( $frenchBanner['/nino/http/response']['body'], $bannerWord( 'en_US', 'text' ) ) === true );
\Nino\Locales::useLocale( $bannerApp, 'de_DE' );

$noLink = $bannerApp;
$noLink['./nino/auth/current'] = [ 'mail' => 'editor@example.com', 'perms' => [ '/_admin/text/manage' ] ];
$editorBanner = $outputRequest();
\Nino\Modules\Maintenance::callbackOutput( $noLink, $editorBanner );
check( 'an account without the maintenance permission gets the banner and no link', str_contains( $editorBanner['/nino/http/response']['body'], $bannerWord( 'de_DE', 'text' ) ) === true
	&& str_contains( $editorBanner['/nino/http/response']['body'], '<a ' ) === false );

$untouched = [];
$untouched['an anonymous visitor']				= [ $moduleApp, $outputRequest() ];
$untouched['/_admin']											= [ $bannerApp, $outputRequest( '/_admin' ) ];
$untouched['a screen below /_admin']			= [ $bannerApp, $outputRequest( '/_admin/config' ) ];
$untouched['an array body (a json answer)']	= [ $bannerApp, $outputRequest( '/', [ 'status' => 'ok' ] ) ];
$untouched['application/xml']							= [ $bannerApp, $outputRequest( '/sitemap.xml', $pageHtml, [ 'Content-Type' => 'application/xml' ] ) ];
$untouched['a fragment without </body>']	= [ $bannerApp, $outputRequest( '/', '<div>a fragment</div>' ) ];
$statusOff = $bannerApp;
$statusOff['/nino/maintenance/status'] = false;
$untouched['maintenance switched off']		= [ $statusOff, $outputRequest() ];
foreach( $untouched as $label => [ $app, $req ] ) {
	$before = $req['/nino/http/response']['body'];
	\Nino\Modules\Maintenance::callbackOutput( $app, $req );
	check( 'no banner for '. $label, $req['/nino/http/response']['body'] === $before );
}

// A '>' inside a quoted value of the <body> tag is no end of it
foreach( [ '<body data-x="a>b" class=\'c>d\'>' => '<body data-x="a>b" class=\'c>d\'><div role="status"', '<body class="home">' => '<body class="home"><div role="status"' ] as $bodyTag => $expectedStart ) {
	$quoted = $outputRequest( '/', '<!doctype html><html><head><title>x</title></head>'. $bodyTag. '<main>page</main></body></html>' );
	\Nino\Modules\Maintenance::callbackOutput( $bannerApp, $quoted );
	check( 'the banner goes after the whole opening tag '. $bodyTag, str_contains( $quoted['/nino/http/response']['body'], $expectedStart ) === true && substr_count( $quoted['/nino/http/response']['body'], 'role="status"' ) === 1 );
}

$typed = $outputRequest( '/', $pageHtml, [ 'Content-Type' => 'text/html; charset=utf-8' ] );
\Nino\Modules\Maintenance::callbackOutput( $bannerApp, $typed );
check( 'text/html with a charset is a page', str_contains( $typed['/nino/http/response']['body'], 'role="status"' ) === true );

$registered = [];
$hookApp = $appData;
$hookApp['./nino/callbacks'] = [];
\Nino\Modules\Maintenance::init( $hookApp );
foreach( $hookApp['./nino/callbacks']['/nino/http/output'][9] ?? [] as $hook )
	$registered[] = $hook;
check( 'init() registers the banner on /nino/http/output beside Cache\'s own callback (priority 9)', $registered === [ [ \Nino\Modules\Maintenance::class, 'callbackOutput' ] ] );

// A route that stays reachable shows the account what a visitor gets there: no banner. The
// decision is the one the response round made, so a callback of the route that replaces the
// whole answer afterwards (and the field with it) brings no banner back
$bannerApp['/nino/maintenance/status'] = true;
$openPage = maintenanceRequest( '/impressum', 'GET', [ 'uri' => '/legal/imprint', 'maintenance' => false ] );
$openPage['/nino/http/response']['body'] = $pageHtml;
\Nino\Modules\Maintenance::_prepare( $bannerApp, $openPage );
\Nino\Modules\Maintenance::callbackOutput( $bannerApp, $openPage );
check( 'no banner for a signed-in account on a route with \'maintenance\' => false', str_contains( $openPage['/nino/http/response']['body'], 'role="status"' ) === false );
$replaced = maintenanceRequest( '/.members/login', 'GET', [ 'maintenance' => false ] );
\Nino\Modules\Maintenance::_prepare( $bannerApp, $replaced );
$replaced['/nino/http/response'] = [ 'statusCode' => 400, 'header' => [], 'body' => $pageHtml ];
\Nino\Modules\Maintenance::callbackOutput( $bannerApp, $replaced );
check( '...nor where the route\'s callback replaced the whole answer after the response round', str_contains( $replaced['/nino/http/response']['body'], 'role="status"' ) === false );
$closedPage = maintenanceRequest( '/about-us' );
$closedPage['/nino/http/response']['body'] = $pageHtml;
\Nino\Modules\Maintenance::_prepare( $bannerApp, $closedPage );
\Nino\Modules\Maintenance::callbackOutput( $bannerApp, $closedPage );
check( '...and the banner on a route a visitor gets the maintenance page for', substr_count( $closedPage['/nino/http/response']['body'], 'role="status"' ) === 1 );

// open(): a feature keeps paths reachable, matched against the path the routes read
$openApp = $appData;
$openApp['/nino/maintenance/status'] = true;
unset( $openApp['./nino/auth/current'], $openApp['./nino/maintenance/exceptions'] );
$openApp['/nino/http/routes']['GET://news/item'] = [ 'uri' => '/news/item' ];
$openApp['/nino/http/routes']['GET://about-us'] = [ 'uri' => '/about-us' ];
$openApp['/nino/http/routes']['GET://secret'] = [ 'uri' => '/secret' ];
$openApp['/nino/http/routes']['GET://.place'] = [ 'uri' => '/.place' ];
$openApp['/nino/http/routes']['GET://files/*'] = [ 'uri' => '/files/*' ];
$openApp['/nino/http/routes']['GET://About-us'] = [ 'uri' => '/About-us' ];
$openApp['/nino/http/routes']['GET://newsx'] = [ 'uri' => '/newsx' ];
$openApp['/nino/http/routes']['GET://counted'] = [ 'uri' => '/counted' ];
check( 'open() takes exact paths and subtrees of plain segments', \Nino\Modules\Maintenance::open( $openApp, [ '/about-us', '/news/*', '/files/*' ] ) === true
	&& \Nino\Modules\Maintenance::open( $openApp, [ '/secret' ], static fn( array &$appData, array $request ): bool => ( $request['/nino/http/request']['query']['let'] ?? '' ) === 'in' ) === true );
$refusedPatterns = [];
foreach( [ [ '/*' ], [ '/' ], [ '' ], [ 'news/*' ], [ '/a/../b' ], [ '/a//b' ], [ '/a%2Fb' ], [ '/A b' ], [ 1 ], [] ] as $patterns )
	$refusedPatterns[] = ninoErrors( function() use ( &$openApp, $patterns ): void { \Nino\Modules\Maintenance::open( $openApp, $patterns ); } ) !== [] || $patterns === [];
check( '...and refuses \'/*\', the root, a relative path, a dot segment, an empty segment, an encoded or other character, no string and no pattern, with a warning', array_unique( $refusedPatterns ) === [ true ] && count( $openApp['./nino/maintenance/exceptions'] ) === 2 );

// A request as Http::request() reads it from the raw address, and what happens to it
// while the site is down: true where it gets the maintenance page
$visit = static function( string $rawUri, string $method = 'GET', ?string $mapped = null ) use ( &$openApp ): bool {
	$copy = $openApp;
	$server = [ 'REQUEST_METHOD' => $method, 'REQUEST_URI' => $rawUri, 'REMOTE_ADDR' => '127.0.0.1' ];
	\Nino\Http::request( $copy, $server );
	if( $mapped !== null )
		$server['/nino/http/request']['uri'] = $mapped;
	$server['/nino/http/response']['body'] = '<html>page</html>';
	return \Nino\Modules\Maintenance::_prepare( $copy, $server );
};
check( 'a path open() names is answered as usual, a subtree below its prefix too', $visit( '/about-us' ) === false && $visit( '/news/item' ) === false && $visit( '/files/x' ) === false );
check( '...with a slash at its end or a query', $visit( '/about-us/' ) === false && $visit( '/about-us?x=1' ) === false && $visit( '/news/item/?x=1' ) === false );
check( '...another spelling is the maintenance page: other case, a doubled slash, a dot segment, an encoded character, a null byte', $visit( '/About-us' ) === true && $visit( '/ABOUT-US' ) === true && $visit( '//about-us' ) === true
	&& $visit( '/./about-us' ) === true && $visit( '/x/../about-us' ) === true && $visit( '/about-us/..' ) === true && $visit( '/%61bout-us' ) === true
	&& $visit( '/about-us%2F' ) === true && $visit( '/news%2Fitem' ) === true && $visit( '/news/%2e%2e/secret' ) === true && $visit( '/about-us%00' ) === true );
check( '...so is another method, a path no route answers, a path beside the subtree and a dot segment below it', $visit( '/about-us', 'POST' ) === true && $visit( '/news/zzz' ) === true && $visit( '/news' ) === true && $visit( '/newsx' ) === true
	&& $visit( '/news/../secret' ) === true && $visit( '/files/../secret' ) === true && $visit( '/files/./x' ) === true );
check( '...and a path no pattern names, a route among them', $visit( '/' ) === true && $visit( '/nowhere' ) === true && $visit( '/.place' ) === true );
check( '...the feature\'s question decides where it is given', $visit( '/secret' ) === true && $visit( '/secret?let=in' ) === false );
$asked = 0;
\Nino\Modules\Maintenance::open( $openApp, [ '/counted' ], static function( array &$appData, array $request ) use ( &$asked ): bool { $asked++; return false; } );
$visit( '/about-us' );
$visit( '/news/item' );
$visit( '/newsx' );
$visit( '/About-us' );
check( '...a route with its own spelling or beside the subtree stays the maintenance page, and the question is not asked for a path no pattern names', $asked === 0 && $visit( '/counted' ) === true && $asked === 1 );
check( '...a request a listener mapped to another path is judged by the path the routes read: a pattern names it, or it is the maintenance page', $visit( '/anything', 'GET', '/about-us' ) === false
	&& $visit( '/about-us', 'GET', '/.place' ) === true && $visit( '/anything', 'GET', '/secret' ) === true );

// The banner is the answer to the same question: none where open() keeps the path reachable
$bannerOpen = $bannerApp;
$bannerOpen['/nino/maintenance/status'] = true;
$bannerOpen['/nino/http/routes'] = $openApp['/nino/http/routes'];
$bannerOpen['./nino/maintenance/exceptions'] = $openApp['./nino/maintenance/exceptions'];
$bannerOf = static function( string $rawUri ) use ( &$bannerOpen, $pageHtml ): int {
	$copy = $bannerOpen;
	$server = [ 'REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $rawUri, 'REMOTE_ADDR' => '127.0.0.1' ];
	\Nino\Http::request( $copy, $server );
	$server['/nino/http/response']['body'] = $pageHtml;
	\Nino\Modules\Maintenance::_prepare( $copy, $server );
	\Nino\Modules\Maintenance::callbackOutput( $copy, $server );
	return substr_count( $server['/nino/http/response']['body'], 'role="status"' );
};
check( 'a signed-in account sees no banner on a route open() keeps reachable, and the banner on the others', $bannerOf( '/about-us' ) === 0 && $bannerOf( '/news/item' ) === 0 && $bannerOf( '/secret' ) === 1 && $bannerOf( '/' ) === 1 && $bannerOf( '/nowhere' ) === 1 );

// The fallback page renders both fills - a project's own text (however it
// got there) always wins over the hardcoded default
$appData['/nino/maintenance/status'] = true;
\Nino\Html::addFills( $appData, [
	'/module/maintenance/page/title'	=> 'Back soon',
	'/module/maintenance/page/text'		=> 'Custom maintenance notice',
], '*' );

$filled = maintenanceRequest( '/' );
\Nino\Modules\Maintenance::_prepare( $appData, $filled );
check( 'the fallback page renders both fills', str_contains( $filled['/nino/http/response']['body'], 'Back soon' ) === true
	&& str_contains( $filled['/nino/http/response']['body'], 'Custom maintenance notice' ) === true );

// A project's own template wears the site's header, and that header names
// the request fills \Nino\request() only adds after this callback round -
// so the module adds them itself before it renders
\Nino\Filesystem::putFileContent( $appData, '/templates/page-maintenance.tpl', '<main data-uri="[[/nino/http/request/uri]]" data-locale="[[/nino/http/response/locale]]"><h1>[[/module/maintenance/page/title]]</h1></main>' );
\Nino\Modules\Template::init( $appData );
$templated = maintenanceRequest( '/kontakt' );
\Nino\Modules\Maintenance::_prepare( $appData, $templated );
check( 'a project\'s page-maintenance.tpl renders with the request fills the kernel would have added', str_contains( $templated['/nino/http/response']['body'], 'data-uri="/kontakt"' ) === true
	&& str_contains( $templated['/nino/http/response']['body'], '<h1>Back soon</h1>' ) === true && str_contains( $templated['/nino/http/response']['body'], '[[/nino' ) === false );
@unlink( \Nino\Filesystem::path( $appData, '/templates/page-maintenance.tpl' ) );

$appData['/nino/maintenance/status'] = false;
$appData['/nino/cache/status'] = false;
unset( $appData['/nino/maintenance/retry'] );

echo "\n";

// --- The page the unit delivers --------------------------------------------

echo "The page of the unit: an article, readable with the reset alone\n";

$unitPage = (string) file_get_contents( dirname( __DIR__ ). '/_nino/Nino/Modules/Maintenance/install/templates/page-maintenance.tpl' );
check( 'the maintenance page the wizard copies is an article with its title and its text between the head and the foot of the site, and draws no component and no class of a stylesheet: it reads with Nino.css alone, on a site without a feature',
	str_contains( $unitPage, '<article>' ) === true && str_contains( $unitPage, '<h1>[[/module/maintenance/page/title]]</h1>' ) === true && str_contains( $unitPage, '[[/module/maintenance/page/text]]' ) === true
	&& str_starts_with( $unitPage, '[template /templates/html-header]' ) === true && preg_match( '/class=|\[(?:section|header|footer|button|text|image)/', $unitPage ) !== 1 );

echo "\n";

// --- set() ------------------------------------------------------------------

echo "Modules\\Maintenance::set - a call switches the mode and keeps it in config.php\n";

$setApp = $appData;
$setApp['/nino/admin/logs'] = true;
unset( $setApp['./nino/auth/current'] );
$setApp['/nino/maintenance/status'] = false;
unset( $setApp['/nino/maintenance/retry'] );

$stored = static fn(): array => \Nino\Filesystem::getFileContent( $setApp, '/config.php', [] );
$lines = static fn( string $message ): int => count( array_filter( \Nino\Modules\Logs\Admin::recentLines( $setApp, 500 ), static fn( string $line ): bool => str_ends_with( $line, '  '. $message ) ) );
$configBytes = static fn(): string => (string) file_get_contents( \Nino\Filesystem::path( $setApp, '/config.php' ) );

$onBefore = $lines( 'Switch maintenance on' );
check( 'set() on answers true', \Nino\Modules\Maintenance::set( $setApp, true ) === true );
check( '...config.php and the running request hold the mode', ( $stored()['/nino/maintenance/status'] ?? null ) === true && $setApp['/nino/maintenance/status'] === true );
check( '...one line is in the log, with "system" where nobody is signed in', $lines( 'Switch maintenance on' ) === $onBefore + 1
	&& count( array_filter( \Nino\Modules\Logs\Admin::recentLines( $setApp, 500 ), static fn( string $line ): bool => str_contains( $line, '  system  Switch maintenance on' ) ) ) >= 1 );

$home = maintenanceRequest( '/' );
check( '...a visitor is answered 503 while it is on', \Nino\Modules\Maintenance::_prepare( $setApp, $home ) === true && $home['/nino/http/response']['statusCode'] === 503 );
$setApp['./nino/auth/current'] = [ 'mail' => 'operator@example.com', 'perms' => [] ];
$seen = maintenanceRequest( '/' );
check( '...and a signed-in account sees the site', \Nino\Modules\Maintenance::_prepare( $setApp, $seen ) === false && $seen['/nino/http/response']['statusCode'] === 200 );

$before = $configBytes();
$mtime = filemtime( \Nino\Filesystem::path( $setApp, '/config.php' ) );
check( 'set() on while it is on answers true', \Nino\Modules\Maintenance::set( $setApp, true ) === true );
check( '...writes nothing and no line', $configBytes() === $before && $lines( 'Switch maintenance on' ) === $onBefore + 1 && clearstatcache() === null && filemtime( \Nino\Filesystem::path( $setApp, '/config.php' ) ) === $mtime );

$offBefore = $lines( 'Switch maintenance off' );
check( 'set() off answers true', \Nino\Modules\Maintenance::set( $setApp, false ) === true );
check( '...config.php and the running request hold it, and the line names the account', ( $stored()['/nino/maintenance/status'] ?? null ) === false && $setApp['/nino/maintenance/status'] === false
	&& $lines( 'Switch maintenance off' ) === $offBefore + 1
	&& count( array_filter( \Nino\Modules\Logs\Admin::recentLines( $setApp, 500 ), static fn( string $line ): bool => str_contains( $line, '  operator@example.com  Switch maintenance off' ) ) ) === 1 );
unset( $setApp['./nino/auth/current'] );
$offAgain = $configBytes();
check( 'set() off while it is off writes nothing and no line', \Nino\Modules\Maintenance::set( $setApp, false ) === true && $configBytes() === $offAgain && $lines( 'Switch maintenance off' ) === $offBefore + 1 );

\Nino\Modules\Maintenance::set( $setApp, true, 900 );
\Nino\Modules\Maintenance::set( $setApp, false );
check( 'the stored retry time stays as it is when none is handed over', ( $stored()['/nino/maintenance/retry'] ?? null ) === 900 && $setApp['/nino/maintenance/retry'] === 900 );
check( '...and a retry time handed over is written in the same write', \Nino\Modules\Maintenance::set( $setApp, false, 1200 ) === true && $stored()['/nino/maintenance/retry'] === 1200 && $setApp['/nino/maintenance/retry'] === 1200 );

// A config.php that cannot be written: the configuration path is a plain file, so nothing can be created inside it, for root too
$failDir = $sandbox. '/set-fail';
mkdir( $failDir, 0777, true );
file_put_contents( $failDir. '/not-a-directory', 'x' );
$failApp = $setApp;
$failApp['./nino/filesystem/configpath'] = $failDir. '/not-a-directory';
// The paths of the files read so far are cached under the old configuration path
unset( $failApp['./nino/filesystem/cache'] );
$failApp['/nino/maintenance/status'] = false;
$failLines = $lines( 'Switch maintenance on' );
$failed = null;
ninoErrors( function() use ( &$failApp, &$failed ) {
	$failed = \Nino\Modules\Maintenance::set( $failApp, true );
}, $failure );
check( 'a write that fails answers false, ends no request and changes nothing', $failed === false && $failure === null && $failApp['/nino/maintenance/status'] === false
	&& $lines( 'Switch maintenance on' ) === $failLines );
check( '...and the lock of config.php is given back: the call works once the file can be written', \Nino\Modules\Maintenance::set( $setApp, true ) === true && $stored()['/nino/maintenance/status'] === true );

echo "\n";

// --- Cleanup ------------------------------------------------------------

ninoDone( $appData );
