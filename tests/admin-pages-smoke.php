<?php
declare(strict_types=1);

/**
 *	Nino								A compact filesystembased php framework
 *	admin-pages-smoke.php	Dependency-free smoke test for the page panels of the workbench:
 *											PageEditor - create, edit and delete a page, with one address for every
 *											language or one for each, the pages a feature routes at runtime - and
 *											Modules\Navigation\Admin, which menus exist and what stands in them. Runs
 *											against an isolated sandbox directory, never touches the real project data.
 *
 *	Usage: php tests/admin-pages-smoke.php
 */

require __DIR__. '/harness.php';

/**
 *	Dispatch one action directly against a Dev\* module class
 *
 *	A copy of the helper in admin-system-smoke.php, which the other admin suites
 *	carry as well: it is no helper the harness should hold
 *
 *	@param		array 		&$appData
 *	@param		string		$class				eg. "\Nino\Modules\Config\Admin"
 *	@param		string		$method				eg. "apiList"
 *	@param		array 		$data					Post data
 *
 *	@return		array										[ statusCode, body, request ]
 */
function callDev( array &$appData, string $class, string $method, array $data = [] ): array {
	return ninoCall( $appData, [ $class, $method ], $data );
}

$appData = ninoSandbox( 'admin-pages' );
$sandbox = ninoSandboxDir( $appData );

// A set-up project with one developer account, logged in - the shell serves
// the workbench, every panel action runs against this session
ninoUser( $appData, 'dev@example.com' );

echo "Sandbox: $sandbox\n\n";


// --- Dev\PageEditor - create/edit/delete page routes -------------------------

echo "PageEditor - create/edit/delete page routes\n";

// The three languages the checks below expect
callDev( $appData, \Nino\Modules\Language\Admin::class, 'apiSave', [ 'fields' => [
	'/nino/locales/available' => [ 'de_DE', 'en_US', 'fr_FR' ],
	'/nino/locales/native' 		=> 'de_DE',
] ] );

// A project has a templates/ directory for its page templates
mkdir( $sandbox. '/private/templates', 0777, true );

file_put_contents( $sandbox. '/private/templates/page-about.tpl', '<h1>About</h1>' );
file_put_contents( $sandbox. '/private/templates/page-contact.tpl', '<h1>Contact</h1>' );
file_put_contents( $sandbox. '/private/templates/not-a-page.tpl', '<p>ignored - not a page-*.tpl file</p>' );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiList' );
check( 'apiList succeeds', $status === 200 );
check( 'starts with an empty page list', $body['pages'] === [] );
check( 'lists only templates/page-*.tpl files, sorted, extension stripped', $body['templates'] === [ 'page-about', 'page-contact' ] );
check( 'no navigations are offered - Navigation was never picked', $body['navs'] === [] );
check( 'a project with only finished pages is proposed no template - the form asks for a choice', $body['defaultTemplate'] === '' );
check( 'the list names the working language, which is one of the site\'s', $body['selectedLocale'] === \Nino\Admin\Admin::contentLocale( $appData ) && in_array( $body['selectedLocale'], $body['locales'], true ) );

// The working language is a value of its own: the interface speaks another and the list opens on the one a select chose
\Nino\Runtime::setSessionValue( $appData, './admin/locale', 'en_US' );
\Nino\Runtime::setSessionValue( $appData, './admin/content-locale', 'fr_FR' );
[ , $localeBody ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiList' );
\Nino\Runtime::unsetSessionValue( $appData, './admin/locale' );
\Nino\Runtime::unsetSessionValue( $appData, './admin/content-locale' );
check( 'the list opens on the working language when the workbench speaks another', $localeBody['selectedLocale'] === 'fr_FR' );

// The form has a field for each language, named by it: the name the site gives the language for its picker, and the code of one nobody named
\Nino\Filesystem::mutate( $appData, '/text/global.php', function( array $content ): array {
	return array_merge( $content, [ '[[/_nino/locale/de_DE/name]]' => 'Deutsch', '[[/_nino/locale/en_US/name]]' => 'English' ] );
} );
[ , $namedBody ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiList' );
\Nino\Filesystem::mutate( $appData, '/text/global.php', function( array $content ): array {
	return array_diff_key( $content, [ '[[/_nino/locale/de_DE/name]]' => true, '[[/_nino/locale/en_US/name]]' => true ] );
} );
check( 'the list names each language the way the site\'s picker does, in the order of the languages, and by its code where nobody named it', $namedBody['localeNames'] === [ 'de_DE' => 'Deutsch', 'en_US' => 'English', 'fr_FR' => 'fr_FR' ] );

// A directory that is called page-x.tpl is no template: the select the form offers leaves it out, and nothing is read from it
mkdir( $sandbox. '/private/templates/page-dir.tpl' );
ninoWarnings();
[ $status, $dirBody ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiList' );
$dirWarnings = ninoWarnings();
rmdir( $sandbox. '/private/templates/page-dir.tpl' );
check( 'a directory called page-x.tpl among the templates is not offered as one, and the list answers without a warning', $status === 200 && $dirWarnings === [] && $dirBody['templates'] === [ 'page-about', 'page-contact' ] );

// The proposal is the blank page and nothing else - not the template that sorts
// first, which is the 404 here, and not any other finished page
file_put_contents( $sandbox. '/private/templates/page-404.tpl', '<h1>Not found</h1>' );
file_put_contents( $sandbox. '/private/templates/page-blank.tpl', '' );
[ , $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiList' );
check( 'page-blank is the proposed template when the project has it', $body['templates'][0] === 'page-404' && $body['defaultTemplate'] === 'page-blank' );
unlink( $sandbox. '/private/templates/page-blank.tpl' );
[ , $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiList' );
check( '...and never page-404, even when that one sorts first and is all there is besides', $body['templates'][0] === 'page-404' && $body['defaultTemplate'] === '' );
unlink( $sandbox. '/private/templates/page-404.tpl' );

// What the save checks of a new route are written against: a name and a title
// in every active language
$pageText = static function( string $name ) use ( &$appData ): array {
	$text = [];
	foreach( \Nino\Locales::getAvailableLocales( $appData ) as $locale )
		$text[$locale] = [ 'name' => $name, 'title' => $name. ' - '. $locale ];
	return $text;
};
check( 'the fixture project has more than two active languages, so "every language" is more than a pair', count( $pageText('x') ) >= 3 );

[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [
	'originalUri' => '', 'uri' => '../etc/passwd', 'httpUris' => [ '' => '/about' ], 'template' => 'page-about', 'text' => [],
] );
check( 'rejects an unsafe Element-URI with 400', $status === 400 );

[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [
	'originalUri' => '', 'uri' => '/about', 'httpUris' => [ '' => '../etc/passwd' ], 'template' => 'page-about', 'text' => [],
] );
check( 'rejects an unsafe Http-URI with 400', $status === 400 );

[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [
	'originalUri' => '', 'uri' => '/admin-shadow', 'httpUris' => [ '' => '/_admin' ], 'template' => 'page-about', 'text' => [],
] );
check( 'rejects a page mounted on a runtime-owned tool uri', $status === 409 );

\Nino\Filesystem::mutate( $appData, '/config.php', function( array $config ): array {
	$config['/nino/http/routes']['GET://owned'] = [ 'uri' => '/owned', 'body' => 'hand-written route' ];
	return $config;
} );

[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [
	'originalUri' => '', 'uri' => '/owned-page', 'httpUris' => [ '' => '/owned' ], 'template' => 'page-about', 'text' => [],
] );
check( 'rejects an Http-URI already owned by a non-page route', $status === 409 );
check( 'keeps the colliding hand-written route unchanged', ( \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/http/routes']['GET://owned']['body'] ?? null ) === 'hand-written route' );

[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [
	'originalUri' => '', 'uri' => '/about', 'httpUris' => [ '' => '/about' ], 'template' => 'not-a-page', 'text' => [],
] );
check( 'rejects a template outside the page-*.tpl whitelist with 400', $status === 400 );

// The actual, first real save: Element-URI deliberately differs from
// Http-URI, to prove the class uses the entry's own uri, not the request
// path, for the route's own data field/meta namespace
[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [
	'originalUri' => '', 'uri' => '/site-about', 'httpUris' => [ '' => '/about' ], 'template' => 'page-about', 'statusCode' => 200, 'text' => [
		'de_DE' => [ 'name' => 'Über uns', 'title' => 'Über uns', 'description' => 'Über unser Unternehmen.' ],
		'en_US' => [ 'name' => 'About us', 'title' => 'About us', 'description' => '' ],
		'fr_FR' => [ 'name' => 'A propos', 'title' => 'A propos' ],
	],
] );
check( 'apiSave succeeds', $status === 200 );
check( 'response echoes the persisted list', count( $body['pages'] ) === 1 );

$configAfterSave = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] );
check( 'registers a route at "/about" (its Http-URI)', isset( $configAfterSave['/nino/http/routes']['GET://about'] ) === true );
check( 'the route\'s own "uri" data field is the Element-URI, not the Http-URI', $configAfterSave['/nino/http/routes']['GET://about']['uri'] === '/site-about' );
check( 'the route body references the picked template, extension stripped', $configAfterSave['/nino/http/routes']['GET://about']['body'] === '[template /templates/page-about]' );
check( 'a 200 status code is not written out (the implicit default)', isset( $configAfterSave['/nino/http/routes']['GET://about']['statusCode'] ) === false );
check( 'the route is the whole persistence - no second list is written alongside it', isset( $configAfterSave['/nino/install/webpages'] ) === false && count( array_filter( $configAfterSave['/nino/http/routes'], fn( array $r, string $k ): bool => \Nino\Modules\Routes\Admin::isPageRoute( $k, $r ), ARRAY_FILTER_USE_BOTH ) ) === 1 );

$deAfterSave = \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] );
check( 'writes the page\'s own de_DE meta, keyed by its Element-URI', $deAfterSave['[[/_nino/webpage/site-about/name]]'] === 'Über uns' && $deAfterSave['[[/_nino/webpage/site-about/title]]'] === 'Über uns' );

$enAfterSave = \Nino\Filesystem::getFileContent( $appData, '/text/en_US.php', [] );
check( 'a blank description is stored as it is, empty - there is no filler text any more', $enAfterSave['[[/_nino/webpage/site-about/description]]'] === '' && $enAfterSave['[[/_nino/webpage/site-about/name]]'] === 'About us' );
check( '...and no "Page" or "Page Title" placeholder is written anywhere', in_array( 'Page', $enAfterSave, true ) === false && in_array( 'Page Title', $deAfterSave + $enAfterSave, true ) === false );

$globalAfterSave = \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] );
$frAfterSave = \Nino\Filesystem::getFileContent( $appData, '/text/fr_FR.php', [] );
check( 'writes the page\'s reachable Http-URI as a fill a template can link to by name - global.php has it, and so has the file of every language, with that language\'s address', ( $globalAfterSave['[[/_nino/webpage/site-about/uri]]'] ?? null ) === '/about'
	&& ( $deAfterSave['[[/_nino/webpage/site-about/uri]]'] ?? null ) === '/about' && ( $enAfterSave['[[/_nino/webpage/site-about/uri]]'] ?? null ) === '/about' && ( $frAfterSave['[[/_nino/webpage/site-about/uri]]'] ?? null ) === '/about' );
check( 'that uri is blacklisted as a technical value, like every other route key', in_array( '/_nino/webpage/site-about/uri', \Nino\Filesystem::getFileContent( $appData, '/text/blacklist.php', [] ), true ) );

// A name and a title are required in every active language, and a refusal
// writes nothing: not the route, not one of the texts
$configBeforeRefusal = file_get_contents( $sandbox. '/private/config.php' );
$textBeforeRefusal 	= [ file_get_contents( $sandbox. '/private/text/de_DE.php' ), file_get_contents( $sandbox. '/private/text/en_US.php' ), file_get_contents( $sandbox. '/private/text/global.php' ) ];
$complete = $pageText('Contact');
$without 	= static fn( string $locale, string $field ): array => array_replace( $complete, [ $locale => array_diff_key( $complete[$locale], [ $field => 1 ] ) ] );
$refusals = [
	'a name missing in one language' 	=> [ array_diff_key( $complete, [ 'fr_FR' => 1 ] ), 'routes_missing_name', 'fr_FR' ],
	'a blank name' 										=> [ array_replace( $complete, [ 'de_DE' => [ 'name' => '   ', 'title' => 'T' ] ] ), 'routes_missing_name', 'de_DE' ],
	'a name that is not text' 				=> [ array_replace( $complete, [ 'en_US' => [ 'name' => [ 'x' ], 'title' => 'T' ] ] ), 'routes_missing_name', 'en_US' ],
	'a title missing in one language' => [ $without( 'en_US', 'title' ), 'routes_missing_title', 'en_US' ],
	'a blank title' 									=> [ array_replace( $complete, [ 'de_DE' => [ 'name' => 'Kontakt', 'title' => "\t" ] ] ), 'routes_missing_title', 'de_DE' ],
	'no text at all' 									=> [ [], 'routes_missing_name', 'de_DE' ],
];
foreach( $refusals as $label => [ $refusedText, $refusedCode, $refusedLocale ] ) {
	[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [
		'originalUri' => '', 'uri' => '/site-contact', 'httpUris' => [ '' => '/contact' ], 'template' => 'page-contact', 'text' => $refusedText,
	] );
	check( $label. ' is refused with 400, a code and the language', $status === 400 && ( $body['code'] ?? '' ) === $refusedCode && ( $body['params'] ?? [] ) === [ $refusedLocale ] );
}
check( '...and every one of them left config.php and the text files exactly as they were', file_get_contents( $sandbox. '/private/config.php' ) === $configBeforeRefusal
	&& $textBeforeRefusal === [ file_get_contents( $sandbox. '/private/text/de_DE.php' ), file_get_contents( $sandbox. '/private/text/en_US.php' ), file_get_contents( $sandbox. '/private/text/global.php' ) ] );

// Duplicate checks: a second entry may not reuse either uri
[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [
	'originalUri' => '', 'uri' => '/site-about', 'httpUris' => [ '' => '/contact' ], 'template' => 'page-contact', 'text' => [],
] );
check( 'rejects a duplicate Element-URI with 400', $status === 400 );

[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [
	'originalUri' => '', 'uri' => '/site-contact', 'httpUris' => [ '' => '/about' ], 'template' => 'page-contact', 'text' => [],
] );
check( 'rejects a duplicate Http-URI with 400', $status === 400 );

// A real second entry, with a non-200 status code and explicit menu membership
[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [
	'originalUri' => '', 'uri' => '/site-contact', 'httpUris' => [ '' => '/contact' ], 'template' => 'page-contact', 'statusCode' => 404, 'navs' => [ 'main' ], 'text' => $pageText('Kontakt'),
] );
check( 'apiSave succeeds for the second entry too', $status === 200 );

$configAfterSecond = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] );
check( 'a non-200, in-range status code is written out as posted', $configAfterSecond['/nino/http/routes']['GET://contact']['statusCode'] === 404 );
check( 'both page routes are now persisted, in order', array_keys( array_filter( $configAfterSecond['/nino/http/routes'], fn( array $r, string $k ): bool => \Nino\Modules\Routes\Admin::isPageRoute( $k, $r ), ARRAY_FILTER_USE_BOTH ) ) === [ 'GET://about', 'GET://contact' ] );

// Navigation: only regenerated while the module is active
$appData['/nino/modules'][] = '\\Nino\\Modules\\Navigation';
// The registry is what a menu name is checked against, and it is explicit -
// there is no implied default menu to fall back on
$appData['/nino/html/navs'] = [ 'main' ];

[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [
	'originalUri' => '/site-contact', 'uri' => '/site-contact', 'httpUris' => [ '' => '/contact' ], 'template' => 'page-contact', 'navs' => [ 'main' ], 'text' => $pageText('Kontakt'),
] );
check( 'resaving an existing entry unchanged (identified by originalUri) succeeds', $status === 200 );

// Menu membership lives on the route this entry owns, not in a generated
// textfill - see \Nino\Modules\Navigation::routeLines()
$routesAfterNav = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/http/routes'];
check( 'a page explicitly assigned to main joins that menu on its own route', ( $routesAfterNav['GET://contact']['navs'] ?? null ) === [ 'main' => 1 ] );
check( 'a page in no menu carries no membership at all', isset( $routesAfterNav['GET://about']['navs'] ) === false );

// Reordering: assign both entries to main so the generated menu actually
// shows a reorder, not just the list itself
[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [
	'originalUri' => '/site-about', 'uri' => '/site-about', 'httpUris' => [ '' => '/about' ], 'template' => 'page-about', 'navs' => [ 'main' ], 'text' => $pageText('About'),
] );
check( 'assigning the first entry to main too succeeds', $status === 200 );

// A membership a save newly adds goes behind everything already in that menu
check( 'the second page to join the menu lands behind the first, not on top of it', ( \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/http/routes']['GET://about']['navs'] ?? null ) === [ 'main' => 2 ] );

[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiMove', [ 'uri' => '/site-about', 'direction' => 'up' ] );
check( 'moving the first entry up (already at the top) 400s', $status === 400 );

[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiMove', [ 'uri' => '/site-contact', 'direction' => 'down' ] );
check( 'moving the last entry down (already at the bottom) 400s', $status === 400 );

[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiMove', [ 'uri' => '/site-about', 'direction' => 'sideways' ] );
check( 'rejects an invalid direction with 400', $status === 400 );

[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiMove', [ 'uri' => '/does-not-exist', 'direction' => 'up' ] );
check( 'apiMove 404s for an unknown httpUri', $status === 404 );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiMove', [ 'uri' => '/site-about', 'direction' => 'down' ] );
check( 'moving the first entry down succeeds', $status === 200 );
check( 'the two entries actually swapped places', array_column( $body['pages'], 'httpUri' ) === [ '/contact', '/about' ] );

$configAfterMove = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] );
check( 'the swapped order is persisted too', array_slice( array_keys( $configAfterMove['/nino/http/routes'] ), -2 ) === [ 'GET://contact', 'GET://about' ] );
check( 'the hand-written route the swap stepped over kept its own slot', array_keys( $configAfterMove['/nino/http/routes'] )[0] === 'GET://owned' );

// Move it back for the rename/delete checks below, which assume the
// original order ("about" first)
[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiMove', [ 'uri' => '/site-about', 'direction' => 'up' ] );
check( 'moving it back up succeeds', $status === 200 );

// Renaming an entry's Http-URI: the old route key must disappear, the new
// one appear, and the list must stay at 2 entries (replaced in place)
[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [
	'originalUri' => '/site-about', 'uri' => '/site-about', 'httpUris' => [ '' => '/ueber-uns' ], 'template' => 'page-about', 'text' => $pageText('Über uns'),
] );
check( 'renaming an entry\'s Http-URI succeeds', $status === 200 );

$configAfterRename = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] );
check( 'the old route key is gone after a rename', isset( $configAfterRename['/nino/http/routes']['GET://about'] ) === false );
check( 'the new route key exists', isset( $configAfterRename['/nino/http/routes']['GET://ueber-uns'] ) === true );
check( 'still exactly two page routes - rename replaced in place, did not append a third', count( array_filter( $configAfterRename['/nino/http/routes'], fn( array $r, string $k ): bool => \Nino\Modules\Routes\Admin::isPageRoute( $k, $r ), ARRAY_FILTER_USE_BOTH ) ) === 2 );
check( 'the renamed route keeps the slot the old key stood in, rather than dropping to the bottom', array_slice( array_keys( $configAfterRename['/nino/http/routes'] ), -2 ) === [ 'GET://ueber-uns', 'GET://contact' ] );

// Delete
[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiDelete', [ 'uri' => '/site-about' ] );
check( 'apiDelete succeeds', $status === 200 );
check( 'exactly one page remains', count( $body['pages'] ) === 1 );

$configAfterDelete = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] );
check( 'the deleted entry\'s route is gone', isset( $configAfterDelete['/nino/http/routes']['GET://ueber-uns'] ) === false );
check( 'the surviving entry\'s route is untouched', isset( $configAfterDelete['/nino/http/routes']['GET://contact'] ) === true );

$deAfterDelete = \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] );
check( 'the deleted entry\'s own text meta is left in place - additive-only, never auto-deleted', isset( $deAfterDelete['[[/_nino/webpage/site-about/name]]'] ) === true );

[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiDelete', [ 'uri' => '/does-not-exist' ] );
check( 'apiDelete 404s for an unknown httpUri', $status === 404 );

// The page of the address '/' and the page of the status 404 are the ones the site is answered with: the delete keeps them
$keeperRoutes = \Nino\AppData::stored( $appData, '/nino/http/routes', [] );
$keeperSet = static function( array $routes ) use ( &$appData ): void {
	\Nino\Filesystem::mutate( $appData, '/config.php', static function( array $config ) use ( $routes ): array { $config['/nino/http/routes'] = $routes; return $config; } );
	$appData['/nino/http/routes'] = $routes;
};
$keeperFile = static fn(): string => (string) file_get_contents( \Nino\Filesystem::path( $appData, '/config.php' ) );
$keeperPage = static fn( string $uri, string $template = 'page-about', array $more = [] ): array => [ 'uri' => $uri, 'body' => '[template /templates/'. $template. ']' ] + $more;

$keeperSet( [
	'GET://' 					=> $keeperPage( '/home' ),
	'GET://404' 			=> $keeperPage( '/missing', 'page-contact', [ 'statusCode' => 404 ] ),
	'GET://elsewhere' => $keeperPage( '/404', 'page-contact' ),
	'GET://ordinary' 	=> $keeperPage( '/ordinary', 'page-about' ),
] );
$keeperBefore = $keeperFile();

[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiDelete', [ 'uri' => '/home' ] );
check( 'apiDelete refuses the page at "/": 409, routes_remove_home, the Element-URI as the parameter, the field uri, and config.php is byte for byte what it was', $status === 409 && ( $body['code'] ?? '' ) === 'routes_remove_home' && ( $body['params'] ?? [] ) === [ '/home' ] && ( $body['field'] ?? '' ) === 'uri' && $keeperFile() === $keeperBefore );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiDelete', [ 'uri' => '/missing' ] );
check( '...refuses the page that holds GET://404: 409, routes_remove_not_found, nothing written', $status === 409 && ( $body['code'] ?? '' ) === 'routes_remove_not_found' && ( $body['params'] ?? [] ) === [ '/missing' ] && ( $body['field'] ?? '' ) === 'uri' && $keeperFile() === $keeperBefore );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiDelete', [ 'uri' => '/404' ] );
check( '...refuses a page whose Element-URI is /404 at another address, as Pages::uses() refuses it', $status === 409 && ( $body['code'] ?? '' ) === 'routes_remove_not_found' && ( $body['params'] ?? [] ) === [ '/404' ] && $keeperFile() === $keeperBefore
	&& ( \Nino\Pages::uses( $appData, 'page-contact' )['error']['code'] ?? '' ) === 'routes_remove_not_found' );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiList' );
check( '...and the list says deletable false for the page at "/", the page of GET://404 and the page /404, and true for the other', $status === 200 && array_column( $body['pages'], 'deletable', 'uri' ) === [ '/home' => false, '/missing' => false, '/404' => false, '/ordinary' => true ]
	&& array_keys( $body['pages'][0] ) === [ 'uri', 'httpUri', 'httpUris', 'template', 'navs', 'statusCode', 'body', 'text', 'stamp', 'deletable' ] );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiDelete', [ 'uri' => '/ordinary' ] );
check( '...an ordinary page is deleted as ever: 200, its route gone and no other', $status === 200 && array_keys( \Nino\AppData::stored( $appData, '/nino/http/routes', [] ) ) === [ 'GET://', 'GET://404', 'GET://elsewhere' ] );

// The page at '/' in one language only: a route for each language, the one of the language at '/'
$keeperSet( [
	'GET://' 		=> $keeperPage( '/start', 'page-about', [ 'locale' => 'de_DE' ] ),
	'GET://en' 	=> $keeperPage( '/start', 'page-about', [ 'locale' => 'en_US' ] ),
	'GET://fr' 	=> $keeperPage( '/start', 'page-about', [ 'locale' => 'fr_FR' ] ),
] );
$keeperBefore = $keeperFile();
[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiDelete', [ 'uri' => '/start' ] );
check( '...a page with an address for each language, one of them "/", is refused as the page at "/"', $status === 409 && ( $body['code'] ?? '' ) === 'routes_remove_home' && $keeperFile() === $keeperBefore );
[ , $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiList' );
check( '...and the list says it is not deletable', array_column( $body['pages'], 'deletable', 'uri' ) === [ '/start' => false ] );

// Through the workbench's own dispatch: without the right the answer is the one every page gets, and nothing says what the page is
$keeperSet( [ 'GET://' => $keeperPage( '/home' ), 'GET://ordinary' => $keeperPage( '/ordinary' ) ] );
ninoUser( $appData, 'keeperright@example.com', [ '/_admin/images/manage' ] );
$keeperBefore = $keeperFile();
$keeperAnswers = [];
foreach( [ '/home', '/ordinary', '/unknown' ] as $keeperUri )
	$keeperAnswers[$keeperUri] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [ 'uri' => $keeperUri ], 'routes/delete' );
check( 'through handlePost, without the right the page at "/" is answered as every other page is: 403, not allowed with the code not_allowed and no word of the target, nothing written',
	$keeperAnswers['/home'][0] === 403 && ( $keeperAnswers['/home'][1]['error'] ?? '' ) === 'not allowed' && ( $keeperAnswers['/home'][1]['code'] ?? '' ) === 'not_allowed' && $keeperAnswers['/home'][1] === $keeperAnswers['/ordinary'][1] && $keeperAnswers['/home'][1] === $keeperAnswers['/unknown'][1] && $keeperFile() === $keeperBefore );
\Nino\Auth::logoutUser( $appData );
\Nino\Auth::deleteUser( $appData, 'keeperright@example.com' );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

$keeperSet( $keeperRoutes );

// A save that leaves the site without its home page or without its 404 page is asked for: refused with 409 and written when the same data comes
// a second time with confirm => true; the page of GET://404 keeps its status 404, which no confirmation lifts
$leavesText = static function() use ( &$appData ): array {
	$text = [];
	foreach( \Nino\Locales::getAvailableLocales( $appData ) as $locale )
		$text[$locale] = [ 'name' => 'Seite', 'title' => 'Seite - '. $locale ];
	return $text;
};
$leavesStart = static fn(): array => [
	'GET://' 				=> $keeperPage( '/home', 'page-about' ),
	'GET://404' 		=> $keeperPage( '/404', 'page-contact', [ 'statusCode' => 404 ] ),
	'GET://other' 	=> $keeperPage( '/other', 'page-about' ),
];
$leavesSave = static function( array $page ) use ( &$appData, $leavesText ): array {
	[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', $page + [ 'template' => 'page-about', 'text' => $leavesText(), 'statusCode' => 200 ] );
	return [ $status, $body, array_keys( \Nino\AppData::stored( $appData, '/nino/http/routes', [] ) ) ];
};
// Every file of the project, by its bytes: a refused save leaves the whole tree as it was, not config.php alone
$leavesTree = static function() use ( $sandbox ): string {
	$files = [];
	foreach( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $sandbox, FilesystemIterator::SKIP_DOTS ) ) as $file )
		if( $file->isFile() === true )
			$files[ substr( (string) $file, strlen( $sandbox ) ) ] = md5_file( (string) $file );
	ksort( $files );
	return json_encode( $files, JSON_THROW_ON_ERROR );
};
// The sign-in that went before is written to the log with the first request after it: that request is made here, so that what follows compares the saves alone
callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiList' );
$leavesIs = static fn( array $answer, int $status, string $code ): bool => $answer[0] === $status && ( $answer[1]['code'] ?? '' ) === $code;

$home 	= [ 'originalUri' => '/home', 'uri' => '/home', 'httpUris' => [ '' => '/' ] ];
$lost 	= [ 'originalUri' => '/404', 'uri' => '/404', 'httpUris' => [ '' => '/404' ], 'template' => 'page-contact', 'statusCode' => 404 ];

foreach( [
	'S1 the home page moves its address' 											=> [ [ 'httpUris' => [ '' => '/start' ] ] + $home, 'routes_leaves_home', [ 'GET://start', 'GET://404', 'GET://other' ] ],
	'S2 the 404 page moves its address, its Element-URI stays' => [ [ 'httpUris' => [ '' => '/missing' ] ] + $lost, 'routes_leaves_not_found', [ 'GET://', 'GET://missing', 'GET://other' ] ],
	'S5 the 404 page moves its Element-URI and its address' 	=> [ [ 'uri' => '/notfound', 'httpUris' => [ '' => '/gone' ] ] + $lost, 'routes_leaves_not_found', [ 'GET://', 'GET://gone', 'GET://other' ] ],
] as $label => $case ) {

	[ $page, $code, $routeKeys ] = $case;

	$keeperSet( $leavesStart() );
	$leavesBefore = $leavesTree();
	$answer = $leavesSave( $page );
	check( $label. ': without confirm it is refused, 409 with the code '. $code. ', and every file of the project is byte for byte what it was', $leavesIs( $answer, 409, $code ) && $leavesTree() === $leavesBefore );

	foreach( [ 'a string' => 'true', 'a number' => 1, 'the word yes' => 'yes', 'false' => false ] as $kind => $notConfirm ) {
		$answer = $leavesSave( [ 'confirm' => $notConfirm ] + $page );
		check( '...a confirm that is '. $kind. ' is no confirmation', $leavesIs( $answer, 409, $code ) && $leavesTree() === $leavesBefore );
	}

	$answer = $leavesSave( [ 'confirm' => true ] + $page );
	check( '...with confirm => true it is written: 200 and the routes of the table', $answer[0] === 200 && $answer[2] === $routeKeys && $leavesTree() !== $leavesBefore );
}

// Every language of the home page leaves '/': the address of one language that stays at '/' is no loss
$perLanguage = static fn(): array => [
	'GET://' 		=> $keeperPage( '/start', 'page-about', [ 'locale' => 'de_DE' ] ),
	'GET://en' 	=> $keeperPage( '/start', 'page-about', [ 'locale' => 'en_US' ] ),
	'GET://fr' 	=> $keeperPage( '/start', 'page-about', [ 'locale' => 'fr_FR' ] ),
	'GET://404' => $keeperPage( '/404', 'page-contact', [ 'statusCode' => 404 ] ),
];
$perPage = [ 'originalUri' => '/start', 'uri' => '/start' ];
$keeperSet( $perLanguage() );
$leavesBefore = $leavesTree();
$answer = $leavesSave( [ 'httpUris' => [ 'de_DE' => '/de', 'en_US' => '/en', 'fr_FR' => '/fr' ] ] + $perPage );
check( 'S12 the home page with an address for each language: all of them leave "/" - refused 409 routes_leaves_home, nothing written', $leavesIs( $answer, 409, 'routes_leaves_home' ) && $leavesTree() === $leavesBefore );
$answer = $leavesSave( [ 'httpUris' => [ 'de_DE' => '/de', 'en_US' => '/en', 'fr_FR' => '/fr' ], 'confirm' => true ] + $perPage );
check( '...with confirm => true: 200, and no route is left at "/"', $answer[0] === 200 && in_array( 'GET://', $answer[2], true ) === false && in_array( 'GET://de', $answer[2], true ) === true );
$keeperSet( $perLanguage() );
$answer = $leavesSave( [ 'httpUris' => [ 'de_DE' => '/', 'en_US' => '/english', 'fr_FR' => '/francais' ] ] + $perPage );
check( '...one language that keeps "/" while the others move is no loss: 200 without confirm', $answer[0] === 200 && in_array( 'GET://', $answer[2], true ) === true );
$keeperSet( $perLanguage() );
$answer = $leavesSave( [ 'httpUris' => [ 'de_DE' => '/start', 'en_US' => '/', 'fr_FR' => '/francais' ] ] + $perPage );
check( '...and the language that takes "/" over from another keeps the site its home page: 200 without confirm', $answer[0] === 200 && in_array( 'GET://', $answer[2], true ) === true );

// What keeps the role, or moves with the key, is no loss
foreach( [
	'S4 the 404 page changes its Element-URI and keeps its address' 	=> [ [ 'uri' => '/notfound' ] + $lost ],
	'S6 the home page changes its Element-URI and keeps "/"' 				=> [ [ 'uri' => '/start-page' ] + $home ],
	'S7 the home page takes another status' 													=> [ [ 'statusCode' => 500 ] + $home ],
	'S8 the home page draws another template' 												=> [ [ 'template' => 'page-contact' ] + $home ],
	'a page that is neither of them moves its address' 							=> [ [ 'originalUri' => '/other', 'uri' => '/other', 'httpUris' => [ '' => '/elsewhere' ] ] ],
] as $label => [ $page ] ) {

	$keeperSet( $leavesStart() );
	$answer = $leavesSave( $page );
	check( $label. ': 200 without a confirmation', $answer[0] === 200 );
}

// S3 - the page of GET://404 keeps its status, with or without a confirmation, and nothing is written
$keeperSet( $leavesStart() );
$leavesBefore = $leavesTree();
foreach( [ 'without confirm' => [], 'with confirm' => [ 'confirm' => true ] ] as $kind => $more ) {
	foreach( [ 200, 500, 410 ] as $other ) {
		$answer = $leavesSave( $more + [ 'statusCode' => $other ] + $lost );
		check( 'S3 the 404 page saved with the status '. $other. ' '. $kind. ': 400, routes_not_found_status, the field statusCode, the Element-URI as the parameter, nothing written',
			$leavesIs( $answer, 400, 'routes_not_found_status' ) && ( $answer[1]['field'] ?? '' ) === 'statusCode' && ( $answer[1]['params'] ?? [] ) === [ '/404' ] && $leavesTree() === $leavesBefore );
	}
}
$answer = $leavesSave( [ 'statusCode' => 404 ] + $lost );
check( '...the 404 page saved with the status 404 is written', $answer[0] === 200 && ( \Nino\AppData::stored( $appData, '/nino/http/routes', [] )['GET://404']['statusCode'] ?? 0 ) === 404 );

// The page that moves the 404 role away in the same request is held to no status afterwards
$keeperSet( $leavesStart() );
$leavesBefore = $leavesTree();
$answer = $leavesSave( [ 'statusCode' => 200, 'httpUris' => [ '' => '/gone' ] ] + $lost );
check( 'a 404 page that moves its address and takes another status is not refused for the status, it is asked about the role: 409 routes_leaves_not_found', $leavesIs( $answer, 409, 'routes_leaves_not_found' ) && $leavesTree() === $leavesBefore );
$answer = $leavesSave( [ 'statusCode' => 200, 'httpUris' => [ '' => '/gone' ], 'confirm' => true ] + $lost );
check( '...confirmed it is written, with the status the save posted', $answer[0] === 200 && ( \Nino\AppData::stored( $appData, '/nino/http/routes', [] )['GET://gone'] ?? [] ) !== [] && isset( \Nino\AppData::stored( $appData, '/nino/http/routes', [] )['GET://gone']['statusCode'] ) === false );

// What the save makes counts: a page that is written with the route GET://404 has the status 404 whether it held that route before or not
$statusRefused = static fn( array $answer ): bool => $leavesIs( $answer, 400, 'routes_not_found_status' ) && ( $answer[1]['field'] ?? '' ) === 'statusCode';
$keeperSet( [ 'GET://' => $keeperPage( '/home', 'page-about' ), 'GET://other' => $keeperPage( '/other', 'page-about' ) ] );
$leavesBefore = $leavesTree();
$answer = $leavesSave( [ 'originalUri' => '/other', 'uri' => '/other', 'httpUris' => [ '' => '/404' ] ] );
check( 'a page that is saved to the address /404 with the status 200, where the site has no 404 route: 400, routes_not_found_status, the field statusCode, nothing written', $statusRefused( $answer ) && $leavesTree() === $leavesBefore );
$answer = $leavesSave( [ 'originalUri' => '/other', 'uri' => '/other', 'httpUris' => [ '' => '/404' ], 'confirm' => true ] );
check( '...with a confirmation as well', $statusRefused( $answer ) && $leavesTree() === $leavesBefore );
$answer = $leavesSave( [ 'originalUri' => '/other', 'uri' => '/other', 'httpUris' => [ '' => '/404' ], 'statusCode' => 404 ] );
check( '...with the status 404 it is written, and the route answers 404', $answer[0] === 200 && ( \Nino\AppData::stored( $appData, '/nino/http/routes', [] )['GET://404']['statusCode'] ?? 0 ) === 404 );

$keeperSet( [ 'GET://' => $keeperPage( '/home', 'page-about' ), 'GET://other' => $keeperPage( '/other', 'page-about' ) ] );
$leavesBefore = $leavesTree();
$answer = $leavesSave( [ 'originalUri' => '', 'uri' => '/fresh', 'httpUris' => [ '' => '/404' ] ] );
check( 'a new page at the address /404 with the status 200: 400, routes_not_found_status, the field statusCode, nothing written', $statusRefused( $answer ) && $leavesTree() === $leavesBefore );
$answer = $leavesSave( [ 'originalUri' => '', 'uri' => '/fresh', 'httpUris' => [ '' => '/404' ], 'statusCode' => 404 ] );
check( '...with the status 404 it is made', $answer[0] === 200 && in_array( 'GET://404', $answer[2], true ) === true );

$keeperSet( $leavesStart() );
$answer = $leavesSave( [ 'statusCode' => 200, 'httpUris' => [ '' => '/gone' ], 'confirm' => true ] + $lost );
$leavesBefore = $leavesTree();
$back = [ 'originalUri' => '/404', 'uri' => '/404', 'httpUris' => [ '' => '/404' ], 'template' => 'page-contact' ];
$answer = $leavesSave( [ 'statusCode' => 200 ] + $back );
check( 'the 404 page that was moved away with the status 200 and is moved back with the status 200: 400, routes_not_found_status, nothing written', $statusRefused( $answer ) && $leavesTree() === $leavesBefore );
$answer = $leavesSave( [ 'statusCode' => 404 ] + $back );
check( '...moved back with the status 404 it is written, and is the 404 page of the site once more', $answer[0] === 200 && ( \Nino\AppData::stored( $appData, '/nino/http/routes', [] )['GET://404']['statusCode'] ?? 0 ) === 404 );

// One save that loses both roles has a code of its own
$both = static fn(): array => [
	'GET://' 		=> $keeperPage( '/start', 'page-about', [ 'locale' => 'de_DE' ] ),
	'GET://404' => $keeperPage( '/start', 'page-about', [ 'locale' => 'en_US', 'statusCode' => 404 ] ),
	'GET://fr' 	=> $keeperPage( '/start', 'page-about', [ 'locale' => 'fr_FR', 'statusCode' => 404 ] ),
];
$keeperSet( $both() );
$leavesBefore = $leavesTree();
$answer = $leavesSave( [ 'httpUris' => [ 'de_DE' => '/de', 'en_US' => '/en', 'fr_FR' => '/fr' ], 'statusCode' => 404 ] + $perPage );
check( 'a save that loses the home page and the 404 page together is refused with routes_leaves_both, and not with the one of the home page', $leavesIs( $answer, 409, 'routes_leaves_both' ) && $leavesTree() === $leavesBefore );
$answer = $leavesSave( [ 'httpUris' => [ 'de_DE' => '/de', 'en_US' => '/en', 'fr_FR' => '/fr' ], 'statusCode' => 404, 'confirm' => true ] + $perPage );
check( '...confirmed it is written, and neither GET:// nor GET://404 is left', $answer[0] === 200 && array_intersect( [ 'GET://', 'GET://404' ], $answer[2] ) === [] );
$keeperSet( $both() );
$answer = $leavesSave( [ 'httpUris' => [ 'de_DE' => '/de', 'en_US' => '/404', 'fr_FR' => '/fr' ], 'statusCode' => 404 ] + $perPage );
check( '...and one that loses the home page only keeps the code of the home page', $leavesIs( $answer, 409, 'routes_leaves_home' ) );

// A confirm on a save that needs none changes nothing
$keeperSet( $leavesStart() );
$answer = $leavesSave( [ 'originalUri' => '/other', 'uri' => '/other', 'httpUris' => [ '' => '/elsewhere' ] ] );
$leavesPlain = $keeperFile();
$keeperSet( $leavesStart() );
$answer = $leavesSave( [ 'originalUri' => '/other', 'uri' => '/other', 'httpUris' => [ '' => '/elsewhere' ], 'confirm' => true ] );
check( 'a save that needs no confirmation and carries one writes exactly what it writes without', $answer[0] === 200 && $keeperFile() === $leavesPlain );

// The other callers of \Nino\Pages::put() do not know the question: without the key a save is made as it is posted
$keeperSet( $leavesStart() );
$leavesBefore = $leavesTree();
foreach( [ 'the word yes' => 'yes', 'the number 1' => 1, 'true as a string' => 'true', 'false' => false ] as $kind => $notConfirm ) {
	$asked = \Nino\Pages::put( $appData, [ 'uri' => '/home', 'originalUri' => '/home', 'template' => 'page-about', 'httpUris' => [ '' => '/start' ], 'text' => $leavesText(), 'confirm' => $notConfirm ] );
	check( 'Pages::put() with confirm '. $kind. ' is no confirmation: 409, routes_leaves_home, nothing written', ( $asked['error']['status'] ?? 0 ) === 409 && ( $asked['error']['code'] ?? '' ) === 'routes_leaves_home' && $leavesTree() === $leavesBefore );
}
$keeperSet( $leavesStart() );
$asked = \Nino\Pages::put( $appData, [ 'uri' => '/home', 'originalUri' => '/home', 'template' => 'page-about', 'httpUris' => [ '' => '/start' ], 'text' => $leavesText() ] );
check( 'Pages::put() with no confirm key asks nothing: the home page that moves is written', isset( $asked['error'] ) === false && in_array( 'GET://', array_keys( \Nino\AppData::stored( $appData, '/nino/http/routes', [] ) ), true ) === false );
$keeperSet( $leavesStart() );
check( 'Pages::leaves() names what a route array loses: the home page, the 404 page, both, or none',
	\Nino\Pages::leaves( [ 'GET://' => [], 'GET://404' => [] ], [ 'GET://404' => [] ] ) === [ 'home' ] && \Nino\Pages::leaves( [ 'GET://' => [], 'GET://404' => [] ], [ 'GET://' => [] ] ) === [ 'not_found' ]
	&& \Nino\Pages::leaves( [ 'GET://' => [], 'GET://404' => [] ], [] ) === [ 'home', 'not_found' ] && \Nino\Pages::leaves( [ 'GET://' => [] ], [ 'GET://' => [], 'GET://x' => [] ] ) === [] );

$keeperSet( $keeperRoutes );

// What the fields of the record show is what was typed: the texts of a page are stored with their quotes and brackets as entities
$quotedText = [];
foreach( \Nino\Locales::getAvailableLocales( $appData ) as $quotedLocale )
	$quotedText[$quotedLocale] = [ 'name' => 'Über "uns" it\'s [x]', 'title' => 'Titel "T" & Co', 'description' => 'Sag "ja"' ];
$quotedFiles = static function() use ( &$appData ): string {
	$held = '';
	foreach( [ '/config.php', '/text/de_DE.php', '/text/en_US.php', '/text/fr_FR.php', '/text/global.php', '/text/meta.php', '/text/blacklist.php' ] as $file )
		$held .= $file. ':'. ( is_file( \Nino\Filesystem::path( $appData, $file ) ) === true ? (string) file_get_contents( \Nino\Filesystem::path( $appData, $file ) ) : '-' ). "\n";
	return $held;
};
[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [ 'originalUri' => '', 'uri' => '/quoted', 'httpUris' => [ '' => '/quoted' ], 'template' => 'page-about', 'text' => $quotedText ] );
$quotedHeld = $quotedFiles();
[ , $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiList' );
$quotedPage = array_column( $body['pages'], null, 'uri' )['/quoted'] ?? [];
check( 'a page with quotes in its texts is stored with entities and listed as it was typed: the record shows the quotes',
	$status === 200 && ( \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] )['[[/_nino/webpage/quoted/name]]'] ?? '' ) === 'Über &quot;uns&quot; it&#039;s &#91;x&#93;'
	&& ( $quotedPage['text']['de_DE'] ?? [] ) === $quotedText['de_DE'] );
[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [ 'originalUri' => '/quoted', 'uri' => '/quoted', 'httpUris' => $quotedPage['httpUris'], 'template' => $quotedPage['template'], 'navs' => $quotedPage['navs'], 'statusCode' => $quotedPage['statusCode'], 'text' => $quotedPage['text'] ] );
check( '...and the listed record saved a second time leaves every file of the texts and the routes byte for byte as it was', $status === 200 && $quotedFiles() === $quotedHeld );
[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [ 'originalUri' => '/quoted', 'uri' => '/quoted', 'httpUris' => $quotedPage['httpUris'], 'template' => $quotedPage['template'], 'navs' => $quotedPage['navs'], 'statusCode' => $quotedPage['statusCode'], 'text' => $quotedPage['text'] ] );
check( '...a third time as well', $status === 200 && $quotedFiles() === $quotedHeld );
callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiDelete', [ 'uri' => '/quoted' ] );
foreach( [ 'name', 'title', 'description' ] as $quotedField )
	foreach( \Nino\Locales::getAvailableLocales( $appData ) as $quotedLocale )
		\Nino\Filesystem::mutate( $appData, '/text/'. $quotedLocale. '.php', static function( array $content ) use ( $quotedField ): array {
			unset( $content['[[/_nino/webpage/quoted/'. $quotedField. ']]'] );
			return $content;
		} );

// A save writes the files that hold what it changes and no other: a page that is saved as it stands is not written at all - not a byte, not a mtime,
// not an inode - and one text of one language is the file of that language. Every file of the project is put to an old mtime first and read once more after
// the save; the lock files beside the data are the locks' own and no content
$writeTree = static function() use ( $sandbox ): array {
	$files = [];
	clearstatcache();
	foreach( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $sandbox, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
		if( $file->isFile() === false || str_contains( (string) $file, '/.locks/' ) === true )
			continue;
		$files[ substr( (string) $file, strlen( $sandbox. '/private/' ) ) ] = [ md5_file( (string) $file ), fileinode( (string) $file ), filemtime( (string) $file ) ];
	}
	ksort( $files );
	return $files;
};
// What the kernel's writers do after a write (see \Nino\Filesystem::putFileContent()), for a file this suite writes past them: with opcache on the command line
// a file that $writeAged made old is compiled once and handed back as it was for opcache.revalidate_freq seconds after a write by hand (3 checks red without it)
$writeForget = static function( string $path ): void {
	if( function_exists( 'opcache_invalidate' ) === true )
		opcache_invalidate( $path, true );
};
$writeAged = static function() use ( $sandbox ): void {
	foreach( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $sandbox, FilesystemIterator::SKIP_DOTS ) ) as $file )
		if( $file->isFile() === true )
			touch( (string) $file, 1000000000 );
};
// [ files whose bytes differ, files that were written with the bytes they had, files that came or went ]
$writeDiff = static function( array $before, array $after ): array {
	$bytes = $same = $made = [];
	foreach( $after + $before as $path => $unused ) {
		if( isset( $before[$path] ) === false || isset( $after[$path] ) === false )
			$made[] = $path;
		else if( $before[$path][0] !== $after[$path][0] )
			$bytes[] = $path;
		else if( $before[$path][1] !== $after[$path][1] || $before[$path][2] !== $after[$path][2] )
			$same[] = $path;
	}
	return [ $bytes, $same, $made ];
};
$writeBase = [ 'originalUri' => '', 'uri' => '/write-probe', 'httpUris' => [ '' => '/write-probe' ], 'template' => 'page-about', 'statusCode' => 200, 'navs' => [], 'text' => array_map( static fn( array $one ): array => $one + [ 'description' => '' ], $pageText('Probe') ) ];
[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', $writeBase );
check( 'a page for the writes check is created', $status === 200 );
$writeBase['originalUri'] = '/write-probe';
$writeText = static fn( string $locale, string $field, string $value ): array => [ 'text' => array_replace_recursive( $writeBase['text'], [ $locale => [ $field => $value ] ] ) ];

foreach( [
	'a save of the page as it stands' 						=> [ [], [] ],
	'the address of one language' 								=> [ [ 'httpUris' => [ 'de_DE' => '/write-probe-de', '' => '/write-probe' ] ], [ 'config.php', 'text/de_DE.php' ] ],
	'the status code' 														=> [ [ 'statusCode' => 203 ], [ 'config.php' ] ],
	'the template' 																=> [ [ 'template' => 'page-contact' ], [ 'config.php' ] ],
	'the Element-URI' 														=> [ [ 'uri' => '/write-probe-two' ], [ 'config.php', 'text/blacklist.php', 'text/de_DE.php', 'text/en_US.php', 'text/fr_FR.php', 'text/global.php' ] ],
	'the name of one language' 										=> [ $writeText( 'de_DE', 'name', 'Neuer Name' ), [ 'text/de_DE.php' ] ],
	'the title of one language' 									=> [ $writeText( 'en_US', 'title', 'New title' ), [ 'text/en_US.php' ] ],
	'the description of one language' 						=> [ $writeText( 'fr_FR', 'description', 'Une description' ), [ 'text/fr_FR.php' ] ],
	'the one address of every language' 					=> [ [ 'httpUris' => [ '' => '/write-probe-all' ] ], [ 'config.php', 'text/de_DE.php', 'text/en_US.php', 'text/fr_FR.php', 'text/global.php' ] ],
] as $label => [ $change, $expected ] ) {

	$writeAged();
	$writeFrom = $writeTree();
	[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', $change + $writeBase );
	[ $writeBytes, $writeSame, $writeMade ] = $writeDiff( $writeFrom, $writeTree() );
	sort( $expected );
	check( $label. ': 200, and the files that hold it are the ones that differ - '. ( $expected === [] ? 'none' : implode( ', ', $expected ) ). ' - and no other file is written, not even with the bytes it had',
		$status === 200 && $writeBytes === $expected && $writeSame === [] && $writeMade === [] );

	// Back to the page as it was, for the next one
	callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [ 'originalUri' => $change['uri'] ?? $writeBase['uri'] ] + $writeBase );
}

// The answer of a save that writes nothing is the answer of one that writes: 200 and the pages as the list gives them
$writeAged();
$writeFrom = $writeTree();
[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', $writeBase );
[ , $writeList ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiList' );
check( 'a save that writes nothing answers as every save does: 200 and the pages of the list, the page as it was posted', $status === 200 && array_keys( $body ) === [ 'pages' ] && $body['pages'] === $writeList['pages']
	&& $writeDiff( $writeFrom, $writeTree() ) === [ [], [], [] ] && ( array_column( $body['pages'], null, 'uri' )['/write-probe']['text']['en_US'] ?? [] ) === $writeBase['text']['en_US'] );

// "The same" is decided strictly: a text that only reads like the number another one is - "10" and "1e1", "0" and "0.0" - is another text, and is written
foreach( [ [ 'name', 'de_DE', '10', '1e1' ], [ 'title', 'en_US', '0', '0.0' ], [ 'description', 'fr_FR', '100', '1e2' ] ] as [ $numField, $numLocale, $numFrom, $numTo ] ) {
	callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', $writeText( $numLocale, $numField, $numFrom ) + $writeBase );
	$writeAged();
	$writeFrom = $writeTree();
	[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', $writeText( $numLocale, $numField, $numTo ) + $writeBase );
	check( 'the '. $numField. ' of '. $numLocale. ' "'. $numFrom. '" -> "'. $numTo. '" is a change: written, in the file of that language alone', $status === 200 && $writeDiff( $writeFrom, $writeTree() ) === [ [ 'text/'. $numLocale. '.php' ], [], [] ]
		&& ( \Nino\Filesystem::getFileContent( $appData, '/text/'. $numLocale. '.php', [] )['[[/_nino/webpage/write-probe/'. $numField. ']]'] ?? null ) === $numTo );
}
callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', $writeBase );

// What was not written is not given back: a write that fails after the first of two files is taken back, and the files the save did not write are not touched
require_once __DIR__. '/fixtures/faultfs.php';
$writeAged();
$writeFrom = $writeTree();
FaultFs::on( [ 'rename' => static fn( string $to ): bool => str_ends_with( $to, '/private/config.php' ) ] );
[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [ 'statusCode' => 203 ] + $writeText( 'de_DE', 'name', 'Not kept' ) + $writeBase );
FaultFs::off();
unset( $appData['./nino/filesystem/cache'] );
check( 'a save that fails at config.php after it wrote the file of one language is 500, gives that file back byte for byte and does not touch a file it did not write - not the other languages, not global.php, not config.php',
	$status === 500 && $writeDiff( $writeFrom, $writeTree() ) === [ [], [ 'text/de_DE.php' ], [] ] );

// The activity log is the shell's and says what was asked, not what was written: a save that changes nothing is an edit of the route in it, as it is for one that changes something
$writeLogs = static function() use ( &$appData ): string { return implode( "\n", \Nino\Modules\Logs\Admin::recentLines( $appData, 500 ) ); };
$writeLogged = substr_count( $writeLogs(), 'Edit Route /write-probe' );
[ $status ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], $writeBase, 'routes/save' );
check( 'a save that writes nothing is logged as an edit of the route, as one that writes is', $status === 200 && substr_count( $writeLogs(), 'Edit Route /write-probe' ) === $writeLogged + 1 );

// A new page is written whole: the same save with no page behind it is a page
$writeAged();
$writeFrom = $writeTree();
[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [ 'originalUri' => '', 'uri' => '/write-probe-new', 'httpUris' => [ '' => '/write-probe-new' ] ] + $writeBase );
check( 'a new page writes the routes, the texts of every language, the address fill and the blacklist', $status === 200 && $writeDiff( $writeFrom, $writeTree() ) === [ [ 'config.php', 'text/blacklist.php', 'text/de_DE.php', 'text/en_US.php', 'text/fr_FR.php', 'text/global.php' ], [], [] ] );

callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiDelete', [ 'uri' => '/write-probe-new' ] );
callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiDelete', [ 'uri' => '/write-probe' ] );

// A form of a page that exists carries the stamp of the page as the list gave it: a page that was changed or removed by somebody else since is a conflict - 409, and not a save
// that writes over it or makes the page anew - and nothing is written. Whatever a save can change is part of the stamp, and what it keeps is not; a request with no stamp is
// written as it is posted, as every other caller of \Nino\Pages::put() is
$staleBase = [ 'originalUri' => '/stamp-probe', 'uri' => '/stamp-probe', 'httpUris' => [ '' => '/stamp-probe' ], 'template' => 'page-about', 'statusCode' => 200, 'navs' => [], 'text' => $writeBase['text'] ];
$staleDo = static function( string $method, array $data = [], string $class = \Nino\Modules\Routes\Admin::class ) use ( &$appData ): array { return callDev( $appData, $class, $method, $data ); };
$staleSave = static fn( array $page ): array => $staleDo( 'apiSave', $page );
$staleStamp = static function( string $uri = '/stamp-probe' ) use ( $staleDo ): ?string {
	[ , $listed ] = $staleDo( 'apiList' );
	return array_column( $listed['pages'], 'stamp', 'uri' )[$uri] ?? null;
};
$staleFresh = static function() use ( $staleBase, $staleSave, $staleDo ): void {
	$staleDo( 'apiDelete', [ 'uri' => '/stamp-probe' ] );
	$staleDo( 'apiDelete', [ 'uri' => '/stamp-probe-a' ] );
	$staleSave( [ 'originalUri' => '' ] + $staleBase );
};
$staleFresh();
$stamp0 = $staleStamp();
check( 'the list gives every page the stamp of its state: one opaque string, the same for the same state, and another for every other page', is_string( $stamp0 ) === true && $stamp0 !== '' && $stamp0 === $staleStamp()
	&& count( array_unique( array_filter( array_column( callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiList' )[1]['pages'], 'stamp' ) ) ) ) === count( callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiList' )[1]['pages'] ) );

// B saves the form it read at $stamp0 after A did something to the page
$staleHost = static function( string $label, callable $a, string $code = 'routes_conflict' ) use ( $staleBase, $staleSave, $staleStamp, $staleFresh, $writeTree, $writeAged, $writeDiff ): void {
	$staleFresh();
	$from = $staleStamp();
	$a();
	$b = [ 'text' => array_replace_recursive( $staleBase['text'], [ 'de_DE' => [ 'name' => 'Von B' ] ] ), 'stamp' => $from ] + $staleBase;
	$writeAged();
	$held = $writeTree();
	[ $status, $body ] = $staleSave( $b );
	check( $label. ': the save of the form that was read before is 409 with the code '. $code. ', the page named, and every file of the project is as it was', $status === 409 && ( $body['code'] ?? '' ) === $code
		&& ( $body['params'] ?? [] ) === [ '/stamp-probe' ] && $writeDiff( $held, $writeTree() ) === [ [], [], [] ] );
};

$staleHost( 'A moved the address of the page', static fn() => $staleSave( [ 'httpUris' => [ '' => '/stamp-probe-a' ] ] + $staleBase ) );
$staleHost( 'A gave the page the address of one language', static fn() => $staleSave( [ 'httpUris' => [ 'de_DE' => '/stamp-probe-de', '' => '/stamp-probe' ] ] + $staleBase ) );
$staleHost( 'A changed the status', static fn() => $staleSave( [ 'statusCode' => 203 ] + $staleBase ) );
$staleHost( 'A changed the template', static fn() => $staleSave( [ 'template' => 'page-contact' ] + $staleBase ) );
$staleHost( 'A changed the name of one language', static fn() => $staleSave( [ 'text' => array_replace_recursive( $staleBase['text'], [ 'en_US' => [ 'name' => 'Von A' ] ] ) ] + $staleBase ) );
$staleHost( 'A changed the title of one language', static fn() => $staleSave( [ 'text' => array_replace_recursive( $staleBase['text'], [ 'fr_FR' => [ 'title' => 'Von A' ] ] ) ] + $staleBase ) );
$staleHost( 'A changed the description of one language', static fn() => $staleSave( [ 'text' => array_replace_recursive( $staleBase['text'], [ 'de_DE' => [ 'description' => 'Von A' ] ] ) ] + $staleBase ) );
$staleHost( 'A gave the page another Element-URI - the page B read is gone, whatever it is called', static fn() => $staleSave( [ 'uri' => '/stamp-probe-a' ] + $staleBase ), 'routes_conflict_gone' );
$staleHost( 'A removed the page', static fn() => $staleDo( 'apiDelete', [ 'uri' => '/stamp-probe' ] ), 'routes_conflict_gone' );
$staleHost( 'the Text panel changed the title of the page, a text of the page like any other', static fn() => $staleDo( 'apiSaveBatch', [ 'items' => [ [ 'key' => '/_nino/webpage/stamp-probe/title', 'locale' => 'en_US', 'value' => 'From the Text panel' ] ] ], \Nino\Modules\Text\Admin::class ) );
foreach( [ 'name', 'title', 'description', 'uri' ] as $staleField )
	$staleHost( 'a text file was written by hand - the '. $staleField. ' of one language', static function() use ( &$appData, $staleField ): void {
		\Nino\Filesystem::mutate( $appData, '/text/fr_FR.php', static function( array $content ) use ( $staleField ): array { $content['[[/_nino/webpage/stamp-probe/'. $staleField. ']]'] = 'by hand'; return $content; } );
	} );
$staleHost( 'global.php holds another address of the page', static function() use ( &$appData ): void {
	\Nino\Filesystem::mutate( $appData, '/text/global.php', static function( array $content ): array { $content['[[/_nino/webpage/stamp-probe/uri]]'] = '/by-hand'; return $content; } );
} );
$staleHost( 'a language was added to the site', static function() use ( &$appData ): void {
	callDev( $appData, \Nino\Modules\Language\Admin::class, 'apiSave', [ 'fields' => [ '/nino/locales/available' => [ 'de_DE', 'en_US', 'fr_FR', 'it_IT' ], '/nino/locales/native' => 'de_DE' ] ] );
} );
callDev( $appData, \Nino\Modules\Language\Admin::class, 'apiSave', [ 'fields' => [ '/nino/locales/available' => [ 'de_DE', 'en_US', 'fr_FR' ], '/nino/locales/native' => 'de_DE' ] ] );

// Another writer's change that lands while a save is on its way: the Texts panel writes a text file under that file's lock alone. A file of the text that is planted with a
// hook gives the content it has and, once, writes another text of the project - at the moment the save reads it
$staleEffect = static function( string $file, string $from, string $to ) use ( $sandbox, $writeForget ): bool {
	$path = $sandbox. '/private'. $file;
	file_put_contents( $path, str_replace( $from, $to, (string) file_get_contents( $path ) ) );
	$writeForget( $path );
	return true;
};
$stalePlant = static function( string $file, callable $effect ) use ( &$appData, $sandbox, $writeForget ): callable {
	$content = \Nino\Filesystem::getFileContent( $appData, $file, [] );
	$fired = false;
	$GLOBALS['ninoHook']['stale'] = static function() use ( $content, $effect, &$fired ): array {
		if( $fired === false && $effect() !== false )
			$fired = true;

		return $content;
	};
	file_put_contents( $sandbox. '/private'. $file, '<?php return ( $GLOBALS[\'ninoHook\'][\'stale\'] ?? static fn(): array => [] )();' );
	$writeForget( $sandbox. '/private'. $file );
	unset( $appData['./nino/filesystem/cache'] );
	return static function() use ( &$appData, $file, $content ): void {
		unset( $GLOBALS['ninoHook'], $appData['./nino/filesystem/cache'] );
		\Nino\Filesystem::putFileContent( $appData, $file, $content );
	};
};
$staleFile = static fn( string $file ): string => (string) file_get_contents( $sandbox. '/private'. $file );

// A text changed after the save has read the files and before it writes them is a conflict, and the save writes none of its files - the one it would have written first included
$staleFresh();
$from = $staleStamp();
$unplant = $stalePlant( '/text/global.php', static fn(): bool => $staleEffect( '/text/en_US.php', 'Probe - en_US', 'Elsewhere' ) );
$configBefore = $staleFile( '/config.php' );
[ $status, $body ] = $staleSave( [ 'text' => array_replace_recursive( $staleBase['text'], [ 'de_DE' => [ 'name' => 'Neuer Name' ] ] ), 'statusCode' => 203, 'stamp' => $from ] + $staleBase );
$unplant();
check( 'a text of the page that was written between the check and the write is 409 routes_conflict, and nothing of the save is written: not the file of the first language, not the routes, and what the other writer wrote stays',
	$status === 409 && ( $body['code'] ?? '' ) === 'routes_conflict' && str_contains( $staleFile( '/text/en_US.php' ), 'Elsewhere' ) && str_contains( $staleFile( '/text/de_DE.php' ), 'Neuer Name' ) === false && $staleFile( '/config.php' ) === $configBefore );
// No lock is held after a save that was refused: asked from a second handle that does not wait, while the app data of the request is alive
$staleHeld = static function() use ( $appData ): array {
	$held = [];
	foreach( [ '/config.php', '/text/de_DE.php', '/text/en_US.php', '/text/fr_FR.php', '/text/global.php' ] as $lockPath ) {
		$other = $appData;
		unset( $other['./nino/filesystem/locks'] );
		if( \Nino\Filesystem::lockFile( $other, $lockPath, false ) === false )
			$held[] = $lockPath;
		else
			\Nino\Filesystem::unlockFile( $other, $lockPath );
	}
	return $held;
};
check( '...and a save that was refused for a text that changed meanwhile holds no lock afterwards: not config.php, not a file of the text', $staleHeld() === [] );
[ $status ] = $staleSave( [ 'stamp' => $staleStamp() ] + $staleBase );
check( '...and the locks are let go: the next save with the state the page has is written', $status === 200 && $staleHeld() === [] );

// A text file whose lock cannot be taken: a directory where its side-car lock goes. The save is 500, writes nothing, and holds no lock - the file it had locked before the one that failed included
$staleFresh();
$staleFrom = $staleStamp();
$staleLock = $sandbox. '/private/data/.locks/'. sha1( '/text/en_US.php' ). '.lock';
unset( $appData['./nino/filesystem/locks'] );
@unlink( $staleLock );
mkdir( $staleLock );
$writeAged();
$held = $writeTree();
[ $status, $body ] = $staleSave( [ 'text' => array_replace_recursive( $staleBase['text'], [ 'de_DE' => [ 'name' => 'Neuer Name' ] ] ), 'statusCode' => 203, 'stamp' => $staleFrom ] + $staleBase );
$heldAfter = $staleHeld();
rmdir( $staleLock );
check( 'a save whose text file cannot be locked is 500, writes no file - not the file of the language it had locked, not the routes - and no lock is held after it', $status === 500 && $writeDiff( $held, $writeTree() ) === [ [], [], [] ] && $heldAfter === [ '/text/en_US.php' ] );
unset( $appData['./nino/filesystem/locks'] );
[ $status ] = $staleSave( [ 'stamp' => $staleStamp() ] + $staleBase );
check( '...and with the lock to be had the same save is written', $status === 200 );

// The state a save answers with is the state it wrote: a change that lands after its write and before the list is read is no part of the stamp the form takes, so the form's next save is a conflict
$staleFresh();
$from = $staleStamp();
$unplant = $stalePlant( '/text/en_US.php', static fn(): bool => str_contains( $staleFile( '/text/de_DE.php' ), 'Neuer Name' ) === true && $staleEffect( '/text/de_DE.php', 'Probe - de_DE', 'Elsewhere' ) );
[ $status, $body ] = $staleSave( [ 'text' => array_replace_recursive( $staleBase['text'], [ 'de_DE' => [ 'name' => 'Neuer Name' ] ] ), 'stamp' => $from ] + $staleBase );
$unplant();
$answered = array_column( $body['pages'] ?? [], 'stamp', 'uri' )['/stamp-probe'] ?? '';
check( 'a save answers with the state of the page as it wrote it: another write that landed after it is not in that stamp', $status === 200 && str_contains( $staleFile( '/text/de_DE.php' ), 'Elsewhere' ) && $answered !== '' && $answered !== $staleStamp() );
[ $status, $body ] = $staleSave( [ 'text' => array_replace_recursive( $staleBase['text'], [ 'de_DE' => [ 'name' => 'Neuer Name zwei' ] ] ), 'stamp' => $answered ] + $staleBase );
check( '...so the next save of that form is a conflict, and does not write over what landed', $status === 409 && ( $body['code'] ?? '' ) === 'routes_conflict' && str_contains( $staleFile( '/text/de_DE.php' ), 'Elsewhere' ) );
$staleFresh();

// What a save keeps and no form edits, and the place of the page among the others, are no change of the page: a form that was read before them is saved
$staleFresh();
$from = $staleStamp();
\Nino\Filesystem::mutate( $appData, '/config.php', static function( array $config ): array { $config['/nino/http/routes']['GET://stamp-probe'] += [ 'maintenance' => false, 'header' => [ 'X-Kept' => '1' ] ]; return $config; } );
callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiMove', [ 'uri' => '/stamp-probe', 'direction' => 'up' ] );
check( 'a field the form does not edit and the place of the page in the order are no part of its state: the stamp is what it was', $staleStamp() === $from );
[ $status ] = $staleSave( [ 'stamp' => $from ] + $staleBase );
check( '...and the form that was read before is saved', $status === 200 );

// A save with the fresh state is a save, twice from one form with the stamp the first one answered with, and the stamp does not move for a save that writes nothing
$staleFresh();
$from = $staleStamp();
[ $status, $body ] = $staleSave( [ 'text' => array_replace_recursive( $staleBase['text'], [ 'de_DE' => [ 'name' => 'Erst' ] ] ), 'stamp' => $from ] + $staleBase );
$answered = array_column( $body['pages'] ?? [], 'stamp', 'uri' )['/stamp-probe'] ?? '';
check( 'a save with the state the page has is written, and answers the pages with the stamp of the page as it is stored', $status === 200 && $answered !== $from && $answered === $staleStamp() );
[ $status, $body ] = $staleSave( [ 'text' => array_replace_recursive( $staleBase['text'], [ 'de_DE' => [ 'name' => 'Erst' ] ] ), 'stamp' => $answered ] + $staleBase );
check( '...the second save of the same form, with that stamp, is written as well, and one that writes nothing leaves the stamp as it is', $status === 200 && ( array_column( $body['pages'], 'stamp', 'uri' )['/stamp-probe'] ?? '' ) === $answered && $staleStamp() === $answered );
[ $status ] = $staleSave( [ 'text' => array_replace_recursive( $staleBase['text'], [ 'de_DE' => [ 'name' => 'Zweit' ] ] ), 'stamp' => $from ] + $staleBase );
check( '...and the first stamp is stale after the first save', $status === 409 );

// A save with the state the page has may give it another Element-URI: the texts are asked for as they stood under the name of then, and written under the new one
$staleFresh();
[ $status, $body ] = $staleSave( [ 'uri' => '/stamp-probe-a', 'stamp' => $staleStamp() ] + $staleBase );
$answered = array_column( $body['pages'] ?? [], 'stamp', 'uri' )['/stamp-probe-a'] ?? '';
check( 'a save that carries the state of the page and gives it another Element-URI is written, and answers with the stamp of the page under its new name', $status === 200 && $answered !== '' && $answered === $staleStamp( '/stamp-probe-a' ) && $staleStamp() === null );
$staleFresh();

// No stamp: as it was for every caller - the page that was changed is written over, the page that is gone is made anew
$staleFresh();
$staleSave( [ 'httpUris' => [ '' => '/stamp-probe-a' ] ] + $staleBase );
[ $status ] = $staleSave( $staleBase );
check( 'a save with no stamp of a page that was changed writes what it posts', $status === 200 && $staleStamp() !== null && isset( \Nino\AppData::stored( $appData, '/nino/http/routes', [] )['GET://stamp-probe'] ) === true && isset( \Nino\AppData::stored( $appData, '/nino/http/routes', [] )['GET://stamp-probe-a'] ) === false );
callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiDelete', [ 'uri' => '/stamp-probe' ] );
[ $status ] = $staleSave( $staleBase );
check( '...and one of a page that is gone makes it anew', $status === 200 && $staleStamp() !== null );
$staleFresh();
$staleFrom = $staleStamp();
callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiDelete', [ 'uri' => '/stamp-probe' ] );
$writeAged();
$held = $writeTree();
[ $status, $body ] = $staleSave( [ 'stamp' => $staleFrom ] + $staleBase );
check( 'a save with the stamp of a page that is gone does not make it: 409 routes_conflict_gone, and no file is touched', $status === 409 && ( $body['code'] ?? '' ) === 'routes_conflict_gone' && $writeDiff( $held, $writeTree() ) === [ [], [], [] ] && $staleStamp() === null );

// A stamp that is no stamp: of another page, a string that was never one - the page was not as that - and what is no string at all or no page's
$staleFresh();
$other = $staleStamp( '/stamp-probe' );
foreach( [ 'the stamp of another page' => $staleStamp( array_key_first( array_diff_key( array_column( callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiList' )[1]['pages'], 'stamp', 'uri' ), [ '/stamp-probe' => true ] ) ) ), 'a string that is none' => 'garbage', 'an empty string' => '' ] as $kind => $given ) {
	$writeAged();
	$held = $writeTree();
	[ $status, $body ] = $staleSave( [ 'stamp' => $given ] + $staleBase );
	check( $kind. ' is a conflict: 409 routes_conflict, nothing written', $status === 409 && ( $body['code'] ?? '' ) === 'routes_conflict' && $writeDiff( $held, $writeTree() ) === [ [], [], [] ] );
}
foreach( [ 'a number' => 5, 'null' => null, 'a list' => [ $other ], 'a true' => true ] as $kind => $given ) {
	$writeAged();
	$held = $writeTree();
	[ $status, $body ] = $staleSave( [ 'stamp' => $given ] + $staleBase );
	check( $kind. ' is no stamp: 400 routes_invalid_stamp at the field stamp, nothing written', $status === 400 && ( $body['code'] ?? '' ) === 'routes_invalid_stamp' && ( $body['field'] ?? '' ) === 'stamp' && $writeDiff( $held, $writeTree() ) === [ [], [], [] ] );
}
[ $status, $body ] = $staleSave( [ 'originalUri' => '', 'uri' => '/stamp-probe-new', 'httpUris' => [ '' => '/stamp-probe-new' ], 'stamp' => $other ] + $staleBase );
check( 'a stamp with a page that is new has no page to be the state of: 400 routes_invalid_stamp, and the page is not made', $status === 400 && ( $body['code'] ?? '' ) === 'routes_invalid_stamp' && isset( \Nino\AppData::stored( $appData, '/nino/http/routes', [] )['GET://stamp-probe-new'] ) === false );

// The order of the refusals: what is wrong with the form itself first - then the conflict - then the status of the 404 page, then the question of the start page
$staleSet = static function( array $routes ) use ( &$appData ): void {
	\Nino\Filesystem::mutate( $appData, '/config.php', static function( array $config ) use ( $routes ): array { $config['/nino/http/routes'] = $routes; return $config; } );
	$appData['/nino/http/routes'] = $routes;
};
$staleRoutes = \Nino\AppData::stored( $appData, '/nino/http/routes', [] );
$staleFresh();
$staleEntry = static fn( string $uri ): array => [ 'uri' => $uri, 'body' => '[template /templates/page-about]' ];
$staleSet( \Nino\AppData::stored( $appData, '/nino/http/routes', [] ) + [ 'GET://' => $staleEntry( '/stamp-home' ), 'GET://404' => $staleEntry( '/stamp-lost' ) + [ 'statusCode' => 404 ] ] );
$homeBase = [ 'originalUri' => '/stamp-home', 'uri' => '/stamp-home', 'httpUris' => [ '' => '/' ], 'template' => 'page-about', 'statusCode' => 200, 'navs' => [], 'text' => $writeBase['text'] ];
$lostBase = [ 'originalUri' => '/stamp-lost', 'uri' => '/stamp-lost', 'httpUris' => [ '' => '/404' ], 'template' => 'page-about', 'statusCode' => 404, 'navs' => [], 'text' => $writeBase['text'] ];
$homeFrom = $staleStamp( '/stamp-home' );
$lostFrom = $staleStamp( '/stamp-lost' );
$staleSave( [ 'text' => array_replace_recursive( $writeBase['text'], [ 'de_DE' => [ 'name' => 'Von A' ] ] ) ] + $homeBase );
$staleSave( [ 'text' => array_replace_recursive( $writeBase['text'], [ 'de_DE' => [ 'name' => 'Von A' ] ] ) ] + $lostBase );
$writeAged();
$held = $writeTree();
[ , $body ] = $staleSave( [ 'httpUris' => [ '' => '/start' ], 'stamp' => $homeFrom ] + $homeBase );
check( 'a stale form that would take the start page away is a conflict first: routes_conflict, and not the question of the start page', ( $body['code'] ?? '' ) === 'routes_conflict' && $writeDiff( $held, $writeTree() ) === [ [], [], [] ] );
[ , $body ] = $staleSave( [ 'statusCode' => 200, 'stamp' => $lostFrom ] + $lostBase );
check( '...and a stale form that gives the 404 page another status is a conflict first: routes_conflict, and not routes_not_found_status', ( $body['code'] ?? '' ) === 'routes_conflict' && $writeDiff( $held, $writeTree() ) === [ [], [], [] ] );
[ , $body ] = $staleSave( [ 'statusCode' => 200, 'stamp' => $staleStamp( '/stamp-lost' ) ] + $lostBase );
check( '...with the state the page has, the status of the 404 page is the rule that answers', ( $body['code'] ?? '' ) === 'routes_not_found_status' && $writeDiff( $held, $writeTree() ) === [ [], [], [] ] );
[ , $body ] = $staleSave( [ 'httpUris' => [ '' => '/start' ], 'stamp' => $staleStamp( '/stamp-home' ) ] + $homeBase );
check( '...and the question of the start page is the one a fresh form is asked', ( $body['code'] ?? '' ) === 'routes_leaves_home' && $writeDiff( $held, $writeTree() ) === [ [], [], [] ] );
// The confirmed save is the same save with the same stamp, and is checked as the first one was
$confirmFrom = $staleStamp( '/stamp-home' );
$staleSave( [ 'text' => array_replace_recursive( $writeBase['text'], [ 'en_US' => [ 'title' => 'Von C' ] ] ) ] + $homeBase );
[ $status, $body ] = $staleSave( [ 'httpUris' => [ '' => '/start' ], 'stamp' => $confirmFrom, 'confirm' => true ] + $homeBase );
check( 'a confirmed save carries the stamp and is still checked: the page was changed between the question and the answer, so it is 409 routes_conflict and not written', $status === 409 && ( $body['code'] ?? '' ) === 'routes_conflict' && isset( \Nino\AppData::stored( $appData, '/nino/http/routes', [] )['GET://'] ) === true );
[ $status ] = $staleSave( [ 'httpUris' => [ '' => '/start' ], 'stamp' => $staleStamp( '/stamp-home' ), 'confirm' => true ] + $homeBase );
check( '...and with the state the page has it is written', $status === 200 && isset( \Nino\AppData::stored( $appData, '/nino/http/routes', [] )['GET://'] ) === false );
$staleSet( $staleRoutes );
$staleFresh();

// The delete carries the stamp as well: the page that was changed or removed since is not the one that was asked to be taken away; no stamp, and it is as it was
$staleFrom = $staleStamp();
$staleSave( [ 'httpUris' => [ '' => '/stamp-probe-a' ] ] + $staleBase );
$writeAged();
$held = $writeTree();
[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiDelete', [ 'uri' => '/stamp-probe', 'stamp' => $staleFrom ] );
check( 'a delete of the page as it was read before it was changed is 409 routes_conflict, and nothing is removed', $status === 409 && ( $body['code'] ?? '' ) === 'routes_conflict' && ( $body['params'] ?? [] ) === [ '/stamp-probe' ] && $writeDiff( $held, $writeTree() ) === [ [], [], [] ] );
$staleFresh();
$staleFrom = $staleStamp();
callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiDelete', [ 'uri' => '/stamp-probe' ] );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiDelete', [ 'uri' => '/stamp-probe', 'stamp' => $staleFrom ] );
check( 'a delete of a page that somebody else removed is 409 routes_conflict_gone with a stamp, and 404 "unknown page" with none, as it was', $status === 409 && ( $body['code'] ?? '' ) === 'routes_conflict_gone'
	&& callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiDelete', [ 'uri' => '/stamp-probe' ] )[0] === 404 );
[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiDelete', [ 'uri' => '/stamp-probe', 'stamp' => 5 ] );
check( 'a delete with a stamp that is no string is 400', $status === 400 );
$staleFresh();
$staleFrom = $staleStamp();
$staleSave( [ 'httpUris' => [ '' => '/stamp-probe-a' ] ] + $staleBase );
[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiDelete', [ 'uri' => '/stamp-probe' ] );
check( 'a delete with no stamp takes the page that was changed, as it did', $status === 200 && $staleStamp() === null );
$staleFresh();
[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiDelete', [ 'uri' => '/stamp-probe', 'stamp' => $staleStamp() ] );
check( 'a delete with the state the page has takes it', $status === 200 && $staleStamp() === null );
$staleSet( \Nino\AppData::stored( $appData, '/nino/http/routes', [] ) + [ 'GET://' => $staleEntry( '/stamp-home' ) ] );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiDelete', [ 'uri' => '/stamp-home', 'stamp' => $staleStamp( '/stamp-home' ) ] );
check( 'the page at "/" is refused as it is with a state that is current: 409 routes_remove_home', $status === 409 && ( $body['code'] ?? '' ) === 'routes_remove_home' );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiDelete', [ 'uri' => '/stamp-home', 'stamp' => 'garbage' ] );
check( '...and with a state that is not, the conflict is what is said first', $status === 409 && ( $body['code'] ?? '' ) === 'routes_conflict' );
$staleSet( $staleRoutes );

$staleDo( 'apiDelete', [ 'uri' => '/stamp-probe' ] );

// What a route carries that the form does not edit stays. Somebody put a
// 'maintenance' => false, a 'locale' and a 'header' on it in config.php - the
// first keeps a page up while the site is down - and a save used to build the
// route anew from the form's four fields and drop the rest
[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [
	'originalUri' => '', 'uri' => '/site-kept', 'httpUris' => [ '' => '/kept' ], 'template' => 'page-about', 'navs' => [ 'main' ], 'text' => $pageText('Kept'),
] );
check( 'a page for the fields-kept check is created', $status === 200 );
\Nino\Filesystem::mutate( $appData, '/config.php', function( array $config ): array {
	$config['/nino/http/routes']['GET://kept'] = array_merge( $config['/nino/http/routes']['GET://kept'], [ 'maintenance' => false, 'locale' => 'de_DE', 'header' => [ 'X-Kept' => '1' ], 'statusCode' => 201 ] );
	return $config;
} );
[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [
	'originalUri' => '/site-kept', 'uri' => '/site-kept', 'httpUris' => [ '' => '/kept-on' ], 'template' => 'page-contact', 'statusCode' => 200, 'navs' => [], 'text' => $pageText('Kept'),
] );
$keptRoutes = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/http/routes'];
check( 'a save keeps the fields of the route it does not edit - it moved to its new path with them', $status === 200 && isset( $keptRoutes['GET://kept'] ) === false
	&& ( $keptRoutes['GET://kept-on']['maintenance'] ?? null ) === false && ( $keptRoutes['GET://kept-on']['header'] ?? null ) === [ 'X-Kept' => '1' ] );
check( '...but not its language: that is what the addresses say, and a page that has one address for every language has none', isset( $keptRoutes['GET://kept-on']['locale'] ) === false );
check( '...and sets the four it does edit: the body, the status code - 200 is no field -, the menus', $keptRoutes['GET://kept-on']['body'] === '[template /templates/page-contact]'
	&& isset( $keptRoutes['GET://kept-on']['statusCode'] ) === false && isset( $keptRoutes['GET://kept-on']['navs'] ) === false && $keptRoutes['GET://kept-on']['uri'] === '/site-kept' );
callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiDelete', [ 'uri' => '/site-kept' ] );

// The key of the page's address goes on the blacklist, and a blacklist that
// cannot be written is an answer of its own: a directory where the sidecar lock
// of text/blacklist.php goes, so lockFile() cannot open it
$blacklistLock = $sandbox. '/private/data/.locks/'. sha1( '/text/blacklist.php' ). '.lock';
unset( $appData['./nino/filesystem/locks'] );
@unlink( $blacklistLock );
@mkdir( $blacklistLock );
check( 'Text::setBlacklisted() says false when the list cannot be written', \Nino\Text::setBlacklisted( $appData, '/_nino/webpage/site-hidden/uri', true ) === false );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [
	'originalUri' => '', 'uri' => '/site-hidden', 'httpUris' => [ '' => '/hidden' ], 'template' => 'page-about', 'text' => $pageText('Hidden'),
] );
check( 'routes/save that could not write the blacklist says so rather than reporting success', $status === 500 && str_contains( (string) ( $body['error'] ?? '' ), '/text/blacklist.php' ) === true && isset( $body['pages'] ) === false );
@rmdir( $blacklistLock );
unset( $appData['./nino/filesystem/locks'], $appData['./nino/filesystem/cache'] );
check( '...and true when it can, and when the key is already as asked', \Nino\Text::setBlacklisted( $appData, '/_nino/webpage/site-hidden/uri', true ) === true && \Nino\Text::setBlacklisted( $appData, '/_nino/webpage/site-hidden/uri', true ) === true
	&& \Nino\Text::setBlacklisted( $appData, '/_nino/webpage/site-hidden/uri', false ) === true && \Nino\Text::setBlacklisted( $appData, '/_nino/webpage/site-hidden/uri', false ) === true );
callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiDelete', [ 'uri' => '/site-hidden' ] );

// The imprint and the privacy policy are the Legal module's
$configBeforeReserved = file_get_contents( $sandbox. '/private/config.php' );
foreach( [ '/legal/imprint', '/legal/privacy' ] as $reservedUri ) {
	[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [
		'originalUri' => '', 'uri' => $reservedUri, 'httpUris' => [ '' => '/mine' ], 'template' => 'page-about', 'text' => $pageText('Mine'),
	] );
	check( 'a page with the Element-URI '. $reservedUri. ' is refused with 409, a code and the uri', $status === 409 && ( $body['code'] ?? '' ) === 'routes_reserved_uri' && ( $body['params'] ?? [] ) === [ $reservedUri ] );
}
[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [
	'originalUri' => '/site-contact', 'uri' => '/legal/imprint', 'httpUris' => [ '' => '/contact' ], 'template' => 'page-contact', 'text' => $pageText('Kontakt'),
] );
check( '...and so is an existing page that is moved onto one, and nothing was written', $status === 409 && file_get_contents( $sandbox. '/private/config.php' ) === $configBeforeReserved );

// --- a page with an address per language -------------------------------------

echo "PageEditor - a page with an address per language\n";

/*	A page has one address for every language - one route, as it always had - or one for each language: a route each, with the language it is
	for and the Element-URI of the page, and a route without a language for an address several languages share (the rule Modules\Legal
	routes its pages by). The sandbox has three languages and German is the native one	*/
$routesNow = static function() use ( &$appData ): array {
	return \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/http/routes'];
};
$routesOf = static fn( string $uri ): array => array_filter( $routesNow(), static fn( mixed $route ): bool => is_array( $route ) === true && ( $route['uri'] ?? null ) === $uri );
$textNow = static function( string $locale ) use ( &$appData ): array {
	return \Nino\Filesystem::getFileContent( $appData, '/text/'. $locale. '.php', [] );
};
$saveAddresses = static function( array $payload ) use ( &$appData, $pageText ): array {
	return callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', $payload + [ 'originalUri' => '', 'template' => 'page-about', 'text' => $pageText('Trip') ] );
};
$tripUri = '/site-trip';

[ $status, $body ] = $saveAddresses( [ 'uri' => $tripUri, 'httpUris' => [ 'de_DE' => '/reise', 'en_US' => '/trip', 'fr_FR' => '/voyage' ], 'navs' => [ 'main' ], 'statusCode' => 201 ] );
$tripRoutes = $routesOf( $tripUri );
check( 'a save with an address per language writes one route for each, with the Element-URI of the page and the language it is for',
	$status === 200 && array_keys( $tripRoutes ) === [ 'GET://reise', 'GET://trip', 'GET://voyage' ] && array_column( $tripRoutes, 'locale' ) === [ 'de_DE', 'en_US', 'fr_FR' ] );
$tripMenus = array_unique( array_map( 'json_encode', array_column( $tripRoutes, 'navs' ) ) );
check( '...every one with the body, the status code and the menus of the page', array_column( $tripRoutes, 'body' ) === array_fill( 0, 3, '[template /templates/page-about]' )
	&& array_column( $tripRoutes, 'statusCode' ) === [ 201, 201, 201 ] && count( array_column( $tripRoutes, 'navs' ) ) === 3 && count( $tripMenus ) === 1 && array_keys( array_column( $tripRoutes, 'navs' )[0] ) === [ 'main' ] );
$tripPage = array_column( $body['pages'], null, 'uri' )[$tripUri] ?? [];
check( '...and the list answers them as one page, the address of each language named, and the native language\'s the one the line of the list shows',
	count( array_filter( $body['pages'], static fn( array $page ): bool => $page['uri'] === '/site-trip' ) ) === 1
	&& ( $tripPage['httpUris'] ?? null ) === [ 'de_DE' => '/reise', 'en_US' => '/trip', 'fr_FR' => '/voyage' ] && ( $tripPage['httpUri'] ?? null ) === '/reise' );
check( '...and the fill of the page\'s address says in each language the address of that language, and in global.php the native one',
	( $textNow('de_DE')['[[/_nino/webpage/site-trip/uri]]'] ?? null ) === '/reise' && ( $textNow('en_US')['[[/_nino/webpage/site-trip/uri]]'] ?? null ) === '/trip'
	&& ( $textNow('fr_FR')['[[/_nino/webpage/site-trip/uri]]'] ?? null ) === '/voyage' && ( $textNow('global')['[[/_nino/webpage/site-trip/uri]]'] ?? null ) === '/reise' );
check( '...a template that links to it reads the address of the language the page is in',
	\Nino\Html::getFills( $appData, 'en_US' )['[[/_nino/webpage/site-trip/uri]]'] === '/trip' && \Nino\Html::getFills( $appData, 'fr_FR' )['[[/_nino/webpage/site-trip/uri]]'] === '/voyage' );
check( '...and the key is blacklisted like the one of a page with one address', in_array( '/_nino/webpage/site-trip/uri', \Nino\Filesystem::getFileContent( $appData, '/text/blacklist.php', [] ), true ) );
check( 'the dashboard tile counts pages, not routes: a page with three routes is one', \Nino\Modules\Routes\Admin::count( $appData ) === count( $body['pages'] ) );

// Another page behind it, so that a page that is saved again shows whether it keeps its place
$saveAddresses( [ 'uri' => '/site-after', 'httpUris' => [ '' => '/after' ] ] );
check( 'a page written after it stands behind its routes', array_slice( array_keys( $routesNow() ), -4 ) === [ 'GET://reise', 'GET://trip', 'GET://voyage', 'GET://after' ] );

// English and French share an address now: it is the empty key's, that of the languages with none of their own
[ $status, $body ] = $saveAddresses( [ 'originalUri' => $tripUri, 'uri' => $tripUri, 'httpUris' => [ 'de_DE' => '/reise', '' => '/trip' ], 'navs' => [ 'main' ], 'statusCode' => 201 ] );
$tripRoutes = $routesOf( $tripUri );
check( 'languages that share an address share one route, which has no language - and the route of a language of its own stands before it',
	$status === 200 && array_keys( $tripRoutes ) === [ 'GET://reise', 'GET://trip' ] && ( $tripRoutes['GET://reise']['locale'] ?? null ) === 'de_DE' && isset( $tripRoutes['GET://trip']['locale'] ) === false );
check( '...the routes of before are replaced at the slot the page had, and not at the end', array_slice( array_keys( $routesNow() ), -3 ) === [ 'GET://reise', 'GET://trip', 'GET://after' ]
	&& isset( $routesNow()['GET://voyage'] ) === false );
check( '...the list names them as they are: the address of one language, and the one that serves the others under the empty key', ( array_column( $body['pages'], null, 'uri' )[$tripUri]['httpUris'] ?? null ) === [ 'de_DE' => '/reise', '' => '/trip' ] );
check( '...and the fill in each language is the address that language is reached at, global.php has the shared one',
	( $textNow('de_DE')['[[/_nino/webpage/site-trip/uri]]'] ?? null ) === '/reise' && ( $textNow('en_US')['[[/_nino/webpage/site-trip/uri]]'] ?? null ) === '/trip'
	&& ( $textNow('fr_FR')['[[/_nino/webpage/site-trip/uri]]'] ?? null ) === '/trip' && ( $textNow('global')['[[/_nino/webpage/site-trip/uri]]'] ?? null ) === '/trip' );
check( 'a page keeps the priority it was given in a menu when it is saved again - the same one on each of its routes', count( array_column( $tripRoutes, 'navs' ) ) === count( $tripRoutes ) && array_unique( array_map( 'json_encode', array_column( $tripRoutes, 'navs' ) ) ) === $tripMenus );

// The address for every language, with a language of its own beside it
[ $status ] = $saveAddresses( [ 'originalUri' => $tripUri, 'uri' => $tripUri, 'httpUris' => [ '' => '/trip', 'fr_FR' => '/voyage' ] ] );
$tripRoutes = $routesOf( $tripUri );
check( 'an address for every language beside the address of one: the routes of the languages that share it carry no language, the other one is its language\'s',
	$status === 200 && array_keys( $tripRoutes ) === [ 'GET://voyage', 'GET://trip' ] && ( $tripRoutes['GET://voyage']['locale'] ?? null ) === 'fr_FR' && isset( $tripRoutes['GET://trip']['locale'] ) === false );
[ $status ] = $saveAddresses( [ 'originalUri' => $tripUri, 'uri' => $tripUri, 'httpUris' => [ '' => '/unused', 'de_DE' => '/reise', 'en_US' => '/trip', 'fr_FR' => '/voyage' ] ] );
check( '...an address that no language needs is no route', $status === 200 && isset( $routesNow()['GET://unused'] ) === false && array_keys( $routesOf( $tripUri ) ) === [ 'GET://reise', 'GET://trip', 'GET://voyage' ] );

// What no language's file decides, global.php: the address that serves every language - above -, else the native language's, else the first
$siteNative = $appData['/nino/locales/native'];
foreach( [ 'en_US' => '/b', 'it_IT' => '/a' ] as $nativeLocale => $expected ) {
	$appData['/nino/locales/native'] = $nativeLocale;
	$saveAddresses( [ 'uri' => '/site-global', 'httpUris' => [ 'de_DE' => '/a', 'en_US' => '/b', 'fr_FR' => '/c' ] ] );
	check( $nativeLocale === 'en_US' ? '...with no address that every language shares, global.php has the one of the native language, wherever that one stands in the list' : '...and the first one where the native language is none the site has',
		( $textNow('global')['[[/_nino/webpage/site-global/uri]]'] ?? null ) === $expected );
	callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiDelete', [ 'uri' => '/site-global' ] );
}
$appData['/nino/locales/native'] = $siteNative;

// One address for every language is the route there always was
[ $status ] = $saveAddresses( [ 'originalUri' => $tripUri, 'uri' => $tripUri, 'httpUris' => [ '' => '/trip' ], 'text' => $pageText('Trip') ] );
check( 'a save with the empty key alone writes the one route of a page that has one address: no language on it, and nothing but what that route had',
	$status === 200 && $routesOf( $tripUri ) === [ 'GET://trip' => [ 'uri' => $tripUri, 'body' => '[template /templates/page-about]' ] ] );
check( '...the fill is that address in every language file and in global.php',
	array_unique( [ $textNow('de_DE')['[[/_nino/webpage/site-trip/uri]]'], $textNow('en_US')['[[/_nino/webpage/site-trip/uri]]'], $textNow('fr_FR')['[[/_nino/webpage/site-trip/uri]]'], $textNow('global')['[[/_nino/webpage/site-trip/uri]]'] ] ) === [ '/trip' ] );
check( '...and the list answers it as the one address of every language', ( array_column( $saveAddresses( [ 'originalUri' => $tripUri, 'uri' => $tripUri, 'httpUris' => [ '' => '/trip' ] ] )[1]['pages'], null, 'uri' )[$tripUri]['httpUris'] ?? null ) === [ '' => '/trip' ] );

// A site with one language has an address for every language, whatever the form says
$siteLanguages = $appData['/nino/locales/available'];
$appData['/nino/locales/available'] = [ 'de_DE' ];
[ $status ] = $saveAddresses( [ 'originalUri' => $tripUri, 'uri' => $tripUri, 'httpUris' => [ 'de_DE' => '/reise' ] ] );
$oneLanguage = $routesOf( $tripUri );
[ $oneStatus, $oneBody ] = $saveAddresses( [ 'originalUri' => $tripUri, 'uri' => $tripUri, 'httpUris' => [ 'de_DE' => '/after' ] ] );
$appData['/nino/locales/available'] = $siteLanguages;
check( 'the one language of a site is every language: its address is the route without a language', $status === 200 && array_keys( $oneLanguage ) === [ 'GET://reise' ] && isset( $oneLanguage['GET://reise']['locale'] ) === false );
check( '...and when that address is another page\'s the refusal names the field of the key it was posted with, the one the form draws for the language - and not a field for every language', $oneStatus === 400
	&& ( $oneBody['code'] ?? '' ) === 'routes_duplicate_http_uri' && ( $oneBody['params'] ?? [] ) === [ '/after' ] && ( $oneBody['field'] ?? '' ) === 'httpUri-de_DE' );
$saveAddresses( [ 'originalUri' => $tripUri, 'uri' => $tripUri, 'httpUris' => [ 'de_DE' => '/reise', 'en_US' => '/trip', 'fr_FR' => '/voyage' ], 'navs' => [ 'main' ] ] );

// What the form does not edit stays on every route; a new Element-URI takes every route of the page with it
\Nino\Filesystem::mutate( $appData, '/config.php', function( array $config ): array {
	$config['/nino/http/routes']['GET://reise'] = array_merge( $config['/nino/http/routes']['GET://reise'], [ 'maintenance' => false, 'header' => [ 'X-Trip' => '1' ] ] );
	return $config;
} );
[ $status ] = $saveAddresses( [ 'originalUri' => $tripUri, 'uri' => '/site-journey', 'httpUris' => [ 'de_DE' => '/reise', 'en_US' => '/trip', 'fr_FR' => '/voyage' ], 'navs' => [ 'main' ], 'text' => $pageText('Journey') ] );
$journeyRoutes = $routesOf( '/site-journey' );
check( 'a rename of the Element-URI moves every route of the page: none stands under the old one, and each is bound to its language still',
	$status === 200 && $routesOf( $tripUri ) === [] && array_keys( $journeyRoutes ) === [ 'GET://reise', 'GET://trip', 'GET://voyage' ] && array_column( $journeyRoutes, 'locale' ) === [ 'de_DE', 'en_US', 'fr_FR' ] );
check( '...with what the form does not edit, which the first route carried, on all of them', array_column( $journeyRoutes, 'maintenance' ) === [ false, false, false ]
	&& array_column( $journeyRoutes, 'header' ) === array_fill( 0, 3, [ 'X-Trip' => '1' ] ) );
check( '...in the slot the page stood in', array_slice( array_keys( $routesNow() ), -4 ) === [ 'GET://reise', 'GET://trip', 'GET://voyage', 'GET://after' ] );
check( '...and the fills of its addresses are written under the new one', ( $textNow('en_US')['[[/_nino/webpage/site-journey/uri]]'] ?? null ) === '/trip' && ( $textNow('de_DE')['[[/_nino/webpage/site-journey/uri]]'] ?? null ) === '/reise' );
$tripUri = '/site-journey';

// Refusals: each says why, with its code, the address and the field, and writes nothing
$configBeforeAddresses = file_get_contents( $sandbox. '/private/config.php' );
$textBeforeAddresses = array_map( static fn( string $name ): string => (string) file_get_contents( $sandbox. '/private/text/'. $name. '.php' ), [ 'de_DE', 'en_US', 'fr_FR', 'global' ] );
$refusedAddresses = [
	'an address that another route has'								=> [ [ 'de_DE' => '/owned', 'en_US' => '/trip', 'fr_FR' => '/voyage' ], 409, 'routes_http_uri_taken', [ '/owned' ], 'httpUri-de_DE' ],
	'an address that another page has'								=> [ [ 'de_DE' => '/reise', 'en_US' => '/contact', 'fr_FR' => '/voyage' ], 400, 'routes_duplicate_http_uri', [ '/contact' ], 'httpUri-en_US' ],
	'an address that is shared and another page has'	=> [ [ '' => '/after' ], 400, 'routes_duplicate_http_uri', [ '/after' ], 'httpUri' ],
	'an address the workbench owns'										=> [ [ 'de_DE' => '/reise', 'en_US' => '/_admin', 'fr_FR' => '/voyage' ], 409, 'routes_reserved_http_uri', [ '/_admin' ], 'httpUri-en_US' ],
	'an address the router never serves'							=> [ [ 'de_DE' => '/reise', 'en_US' => '/features', 'fr_FR' => '/voyage' ], 409, 'routes_reserved_http_uri', [ '/features' ], 'httpUri-en_US' ],
	'an address below one the router never serves'		=> [ [ 'de_DE' => '/reise', 'en_US' => '/trip', 'fr_FR' => '/features/x' ], 409, 'routes_reserved_http_uri', [ '/features/x' ], 'httpUri-fr_FR' ],
	'an address with a doubled slash'									=> [ [ 'de_DE' => '/reise', 'en_US' => '//features', 'fr_FR' => '/voyage' ], 409, 'routes_reserved_http_uri', [ '//features' ], 'httpUri-en_US' ],
	'an address in other letters'										=> [ [ 'de_DE' => '/reise', 'en_US' => '/trip', 'fr_FR' => '/Features' ], 409, 'routes_reserved_http_uri', [ '/Features' ], 'httpUri-fr_FR' ],
	'an address below one in other letters'				=> [ [ '' => '/DOCS/x' ], 409, 'routes_reserved_http_uri', [ '/DOCS/x' ], 'httpUri' ],
	'another address the router never serves'					=> [ [ '' => '/docs' ], 409, 'routes_reserved_http_uri', [ '/docs' ], 'httpUri' ],
	'an address that is no path'											=> [ [ 'de_DE' => '/reise', 'en_US' => '/trip', 'fr_FR' => '../etc/passwd' ], 400, 'routes_invalid_http_uri', [ '../etc/passwd' ], 'httpUri-fr_FR' ],
	'a language that has none'												=> [ [ 'de_DE' => '/reise', 'en_US' => '/trip' ], 400, 'routes_missing_http_uri', [ 'fr_FR' ], 'httpUri-fr_FR' ],
	'a language whose address is blank'								=> [ [ 'de_DE' => '/reise', 'en_US' => '   ', 'fr_FR' => '/voyage' ], 400, 'routes_missing_http_uri', [ 'en_US' ], 'httpUri-en_US' ],
	'a language whose address is no text'							=> [ [ 'de_DE' => '/reise', 'en_US' => [ '/trip' ], 'fr_FR' => '/voyage' ], 400, 'routes_missing_http_uri', [ 'en_US' ], 'httpUri-en_US' ],
	'no address at all'																=> [ [], 400, 'routes_missing_http_uri', [ 'de_DE' ], 'httpUri-de_DE' ],
	'a key that is no language of the site'						=> [ [ 'de_DE' => '/reise', 'en_US' => '/trip', 'fr_FR' => '/voyage', 'it_IT' => '/viaggio' ], 400, 'routes_unknown_locale', [ 'it_IT' ], 'httpUri-it_IT' ],
	'a key that is a path and no language'						=> [ [ '/reise' => '/reise', '' => '/trip' ], 400, 'routes_unknown_locale', [ '/reise' ], 'httpUri-/reise' ],
	'an address given for two languages'							=> [ [ 'de_DE' => '/reise', 'en_US' => '/trip', 'fr_FR' => '/trip' ], 400, 'routes_duplicate_http_uri', [ '/trip' ], 'httpUri-fr_FR' ],
	'an address given for the first two of three languages'	=> [ [ 'de_DE' => '/trip', 'en_US' => '/trip', 'fr_FR' => '/voyage' ], 400, 'routes_duplicate_http_uri', [ '/trip' ], 'httpUri-en_US' ],
	'an address given for every language and again for a language'	=> [ [ '' => '/trip', 'en_US' => '/trip' ], 400, 'routes_duplicate_http_uri', [ '/trip' ], 'httpUri-en_US' ],
	'an address given for a language and again for every language'	=> [ [ 'en_US' => '/trip', '' => '/trip' ], 400, 'routes_duplicate_http_uri', [ '/trip' ], 'httpUri' ],
	'an address given for two languages that another page has'	=> [ [ 'de_DE' => '/contact', 'en_US' => '/contact', 'fr_FR' => '/voyage' ], 400, 'routes_duplicate_http_uri', [ '/contact' ], 'httpUri-en_US' ],
	'an address for the languages that have none of their own, which another page has'	=> [ [ '' => '/contact', 'fr_FR' => '/voyage' ], 400, 'routes_duplicate_http_uri', [ '/contact' ], 'httpUri' ],
	'an address for every language that only one is left with, which another page has'	=> [ [ 'de_DE' => '/reise', 'en_US' => '/trip', '' => '/contact' ], 400, 'routes_duplicate_http_uri', [ '/contact' ], 'httpUri' ],
];
foreach( $refusedAddresses as $label => [ $refusedMap, $refusedStatus, $refusedCode, $refusedParams, $refusedField ] ) {
	[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [ 'originalUri' => $tripUri, 'uri' => $tripUri, 'httpUris' => $refusedMap, 'template' => 'page-about', 'text' => $pageText('Journey') ] );
	check( $label. ' is refused with '. $refusedStatus. ', its code, what was wrong and the field', $status === $refusedStatus && ( $body['code'] ?? '' ) === $refusedCode && ( $body['params'] ?? [] ) === $refusedParams && ( $body['field'] ?? '' ) === $refusedField );
}
[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [ 'originalHttpUri' => '/trip', 'uri' => '/site-old-keys', 'httpUri' => '/old-keys', 'template' => 'page-about', 'text' => $pageText('Old') ] );
check( 'the request of the old shape - the address in httpUri, the page by the address it had - is read as none: a request without an address, refused with the language', $status === 400 && ( $body['code'] ?? '' ) === 'routes_missing_http_uri' && ( $body['params'] ?? [] ) === [ 'de_DE' ] );
check( '...and every one of these refusals left config.php and the text files exactly as they were', file_get_contents( $sandbox. '/private/config.php' ) === $configBeforeAddresses
	&& $textBeforeAddresses === array_map( static fn( string $name ): string => (string) file_get_contents( $sandbox. '/private/text/'. $name. '.php' ), [ 'de_DE', 'en_US', 'fr_FR', 'global' ] ) );

// A name that only starts like one of those is no such address: written, and taken away again
foreach( [ '/featured', '/apps' ] as $servedAddress ) {
	[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [ 'originalUri' => '', 'uri' => '/site-served', 'httpUris' => [ '' => $servedAddress ], 'template' => 'page-about', 'text' => $pageText('Served') ] );
	check( 'a page at '. $servedAddress. ', which only starts like an address the router never serves, is saved', $status === 200 && array_keys( $routesOf( '/site-served' ) ) === [ 'GET:/'. $servedAddress ] );
	[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiDelete', [ 'uri' => '/site-served' ] );
	check( '...and deleted again', $status === 200 && $routesOf( '/site-served' ) === [] );
}

// Four languages that want two addresses, a pair each: a page has one address that several languages share - the empty key's - and
// a second pair has no way to say it, so the request is refused rather than written as two routes without a language, which
// would serve every language from the first of them
$fourLanguages = [ 'de_DE', 'de_AT', 'en_US', 'en_GB' ];
$appData['/nino/locales/available'] = $fourLanguages;
$textFiles = static fn(): array => array_map( static fn( string $file ): string => $file. ' '. md5( (string) file_get_contents( $file ) ), glob( $sandbox. '/private/text/*.php' ) ?: [] );
$configBeforePairs = file_get_contents( $sandbox. '/private/config.php' );
$textBeforePairs = $textFiles();
$pairs = [
	'two pairs of languages that each give one address'	=> [ [ 'de_DE' => '/pair-de', 'de_AT' => '/pair-de', 'en_US' => '/pair-en', 'en_GB' => '/pair-en' ], '/pair-de', 'httpUri-de_AT' ],
	'...with the first pair sent as the empty key\'s, which is all a form can do'	=> [ [ '' => '/pair-de', 'en_US' => '/pair-en', 'en_GB' => '/pair-en' ], '/pair-en', 'httpUri-en_GB' ],
];
foreach( $pairs as $label => [ $pairMap, $pairAddress, $pairField ] ) {
	[ $status, $body ] = $saveAddresses( [ 'uri' => '/site-pairs', 'httpUris' => $pairMap ] );
	check( $label. ' are refused with 400, a code, the address and the later field', $status === 400 && ( $body['code'] ?? '' ) === 'routes_duplicate_http_uri' && ( $body['params'] ?? [] ) === [ $pairAddress ] && ( $body['field'] ?? '' ) === $pairField );
}
check( '...and nothing was written: no route, no text, no language file', file_get_contents( $sandbox. '/private/config.php' ) === $configBeforePairs && $routesOf( '/site-pairs' ) === [] && $textFiles() === $textBeforePairs );
[ $status ] = $saveAddresses( [ 'uri' => '/site-pairs', 'httpUris' => [ '' => '/pair-de', 'en_US' => '/pair-us', 'en_GB' => '/pair-uk' ] ] );
$pairRoutes = $routesOf( '/site-pairs' );
check( 'one pair is possible, as the empty key\'s, beside an address of its own for each of the other languages: the pair is the route without a language', $status === 200
	&& array_keys( $pairRoutes ) === [ 'GET://pair-us', 'GET://pair-uk', 'GET://pair-de' ] && array_column( $pairRoutes, 'locale' ) === [ 'en_US', 'en_GB' ] && isset( $pairRoutes['GET://pair-de']['locale'] ) === false );
callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiDelete', [ 'uri' => '/site-pairs' ] );
$appData['/nino/locales/available'] = $siteLanguages;
@unlink( $sandbox. '/private/text/de_AT.php' );
@unlink( $sandbox. '/private/text/en_GB.php' );

// A page that is saved again keeps its own addresses, whatever it does with the route that carries them
[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [ 'originalUri' => $tripUri, 'uri' => $tripUri, 'httpUris' => [ 'de_DE' => '/trip', 'en_US' => '/reise', 'fr_FR' => '/voyage' ], 'template' => 'page-about', 'text' => $pageText('Journey') ] );
check( 'the addresses of a page may trade places between its languages: they are its own', $status === 200 && ( $routesNow()['GET://trip']['locale'] ?? null ) === 'de_DE' && ( $routesNow()['GET://reise']['locale'] ?? null ) === 'en_US' );
[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [ 'originalUri' => $tripUri, 'uri' => '/site-contact', 'httpUris' => [ '' => '/trip' ], 'template' => 'page-about', 'text' => $pageText('Journey') ] );
check( 'the Element-URI of another page is refused to a page that has several routes, as to one that has one', $status === 400 && count( $routesOf( $tripUri ) ) === 3 );
$saveAddresses( [ 'originalUri' => $tripUri, 'uri' => $tripUri, 'httpUris' => [ 'de_DE' => '/reise', 'en_US' => '/trip', 'fr_FR' => '/voyage' ] ] );

// The pages as the routes make them, in the order of the first route of each
$languageRoutes = [
	'GET://p-en' 		=> [ 'uri' => '/p', 'locale' => 'en_US', 'body' => '[template /templates/page-about]', 'navs' => [ 'main' => 1 ] ],
	'GET://q-fr' 		=> [ 'uri' => '/q', 'locale' => 'fr_FR', 'body' => '[template /templates/page-contact]', 'statusCode' => 404 ],
	'GET://p-de' 		=> [ 'uri' => '/p', 'locale' => 'de_DE', 'body' => '[template /templates/page-about]' ],
	'GET://q' 			=> [ 'uri' => '/q', 'body' => '[template /templates/page-contact]' ],
	'GET://r-en' 		=> [ 'uri' => '/r', 'locale' => 'en_US', 'body' => '[template /templates/page-about]' ],
	'GET://robots.txt' => [ 'uri' => '/robots.txt', 'body' => 'plain text' ],
	'POST://p-form' => [ 'uri' => '/p', 'body' => '' ],
];
$listed = \Nino\Modules\Routes\Admin::pages( $appData, $languageRoutes, [ 'de_DE', 'en_US', 'fr_FR' ], [ 'main' ] );
check( 'the routes of one Element-URI are one page, in the order of the first route of each - a route that is no page, and the endpoint of a page, are none',
	array_column( $listed, 'uri' ) === [ '/p', '/q', '/r' ] );
check( '...httpUris names the address of each language, the key of the one that has no language being empty', array_column( $listed, 'httpUris' ) === [ [ 'en_US' => '/p-en', 'de_DE' => '/p-de' ], [ 'fr_FR' => '/q-fr', '' => '/q' ], [ 'en_US' => '/r-en' ] ] );
check( '...and httpUri the one the line of the list shows: the native language\'s, else the one that has no language, else the first', array_column( $listed, 'httpUri' ) === [ '/p-de', '/q', '/r-en' ] );
check( '...with the template, the status code and the menus of the first route', array_column( $listed, 'template' ) === [ 'page-about', 'page-contact', 'page-about' ] && array_column( $listed, 'statusCode' ) === [ 200, 404, 200 ] && $listed[0]['navs'] === [ 'main' ] );

// Moving and deleting take the page, with all its routes
$orderBeforeMove = array_keys( $routesNow() );
$tripBlock = array_keys( $routesOf( $tripUri ) );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiMove', [ 'uri' => $tripUri, 'direction' => 'up' ] );
$orderAfterMove = array_keys( $routesNow() );
check( 'moving a page that has a route per language moves them as one block, past the page before it', $status === 200
	&& array_slice( $orderAfterMove, array_search( $tripBlock[0], $orderAfterMove, true ), 3 ) === $tripBlock && array_search( 'GET://contact', $orderAfterMove, true ) === array_search( $tripBlock[0], $orderAfterMove, true ) + 3 );
check( '...the list answers the pages in that order, and a route of somebody else stays where it stood', array_slice( array_column( $body['pages'], 'uri' ), -3 ) === [ $tripUri, '/site-contact', '/site-after' ] && array_keys( $routesNow() )[0] === 'GET://owned' );
[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiMove', [ 'uri' => '/site-after', 'direction' => 'down' ] );
check( '...and the last page cannot move down', $status === 400 );
callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiMove', [ 'uri' => $tripUri, 'direction' => 'down' ] );
check( '...the block moves back where it stood', array_keys( $routesNow() ) === $orderBeforeMove );

[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiDelete', [ 'uri' => 'GET://reise' ] );
check( 'a delete takes the Element-URI of a page: the key of one of its routes is none', $status === 404 && count( $routesOf( $tripUri ) ) === 3 );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiDelete', [ 'uri' => $tripUri ] );
check( 'a delete removes every route of the page, and no other', $status === 200 && $routesOf( $tripUri ) === [] && isset( $routesNow()['GET://after'], $routesNow()['GET://contact'], $routesNow()['GET://owned'] ) && array_column( $body['pages'], 'uri' ) === [ '/site-contact', '/site-after' ] );
check( '...its texts and the fills of its addresses stay, in every language, as they do for a page with one address', ( $textNow('de_DE')['[[/_nino/webpage/site-journey/name]]'] ?? null ) === 'Trip'
	&& ( $textNow('fr_FR')['[[/_nino/webpage/site-journey/uri]]'] ?? null ) === '/voyage' && ( $textNow('global')['[[/_nino/webpage/site-journey/uri]]'] ?? null ) === '/reise' );
callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiDelete', [ 'uri' => '/site-after' ] );

echo "\n";


// --- the pages a feature routes at runtime ---------------------------------
//
// Posts' /blog, the Newsletter's /.newsletter, Hello's /hello are in no
// config.php. Their name, title and description are keys of the system the
// Text Keys tab will not create, so this panel lists them apart and writes
// those three keys - and nothing else
$configBeforeRuntime = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] );
// The text of a post for every language the sandbox has: German and English as given, any other as the English
$runtimeLocales = \Nino\Locales::getAvailableLocales( $appData );
$runtimeText = static fn( array $de, array $en ): array => array_combine( $runtimeLocales, array_map( static fn( string $locale ): array => $locale === 'de_DE' ? $de : $en, $runtimeLocales ) );
$appData['/nino/http/routes']['GET://blog/*'] = [ 'uri' => '/blog/post', 'body' => '[template /templates/page-post]' ];
$appData['/nino/http/routes']['GET://.newsletter'] = [ 'uri' => '/.newsletter', 'body' => '[template /templates/page-newsletter]' ];
$appData['/nino/http/routes']['GET://.search'] = [ 'uri' => '/.search' ];
$appData['/nino/http/routes']['GET://hello'] = [ 'uri' => '/hello', 'body' => '[template /templates/page-hello]' ];
$appData['/nino/http/routes']['POST://.newsletter'] = [ 'uri' => '/.newsletter' ];
[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiList' );
$runtimeByUri = array_column( $body['runtime'] ?? [], null, 'uri' );
check( 'routes/list lists the pages features route under "runtime"', $status === 200 && array_keys( $runtimeByUri ) === [ '/blog/post', '/.newsletter', '/hello' ] );
check( '...with the path as the feature routes it, placeholder and all', array_column( $body['runtime'], 'httpUri', 'uri' ) === [ '/blog/post' => '/blog/*', '/.newsletter' => '/.newsletter', '/hello' => '/hello' ] );
check( '...a route with no page template (/.search) and a persisted one are not among them', isset( $runtimeByUri['/.search'] ) === false && in_array( '/contact', array_column( $body['runtime'], 'httpUri' ), true ) === false );
check( '...and the persisted pages still come as before, without the runtime ones', array_column( $body['pages'], 'httpUri' ) === [ '/contact' ] );
check( '...each with its name, title and description per language, empty while nobody wrote them', array_keys( $runtimeByUri['/hello']['text'] ) === $runtimeLocales && $runtimeByUri['/hello']['text']['de_DE'] === [ 'name' => '', 'title' => '', 'description' => '' ] );
check( '...every page with its paths: one for a page of its own', $runtimeByUri['/hello']['httpUris'] === [ '/hello' ] );

// A page with a route per language is one page: the imprint of Modules\Legal
$appData['/nino/http/routes']['GET://impressum'] = [ 'uri' => '/legal/imprint', 'locale' => 'de_DE', 'body' => '[template /templates/page-legal-imprint]', 'maintenance' => false ];
$appData['/nino/http/routes']['GET://imprint'] = [ 'uri' => '/legal/imprint', 'locale' => 'en_US', 'body' => '[template /templates/page-legal-imprint]', 'maintenance' => false ];
[ , $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiList' );
$languageByUri = array_column( $body['runtime'], null, 'uri' );
check( 'the routes of one Element-URI are one page, with all their paths', array_keys( $languageByUri ) === [ '/blog/post', '/.newsletter', '/hello', '/legal/imprint' ]
	&& $languageByUri['/legal/imprint']['httpUri'] === '/impressum' && $languageByUri['/legal/imprint']['httpUris'] === [ '/impressum', '/imprint' ] );
[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSaveTexts', [ 'uri' => '/legal/imprint', 'text' => $runtimeText( [ 'name' => 'Impressum', 'title' => 'Impressum' ], [ 'name' => 'Imprint', 'title' => 'Imprint' ] ) ] );
check( '...whose details are written once, under the Element-URI they share', $status === 200 && ( \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] )['[[/_nino/webpage/legal/imprint/name]]'] ?? null ) === 'Impressum' );
unset( $appData['/nino/http/routes']['GET://impressum'], $appData['/nino/http/routes']['GET://imprint'] );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSaveTexts', [ 'uri' => '/.newsletter', 'text' => $runtimeText(
	[ 'name' => ' Newsletter ', 'title' => 'Newsletter abonnieren', 'description' => 'Alle drei Monate.' ],
	[ 'name' => 'Newsletter', 'title' => 'Subscribe', 'description' => '' ]
) ] );
$deRuntime = \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] );
$enRuntime = \Nino\Filesystem::getFileContent( $appData, '/text/en_US.php', [] );
check( 'routes/savetexts writes name, title and description per language, trimmed', $status === 200 && ( $deRuntime['[[/_nino/webpage/.newsletter/name]]'] ?? null ) === 'Newsletter' && ( $deRuntime['[[/_nino/webpage/.newsletter/title]]'] ?? null ) === 'Newsletter abonnieren'
	&& ( $deRuntime['[[/_nino/webpage/.newsletter/description]]'] ?? null ) === 'Alle drei Monate.' && ( $enRuntime['[[/_nino/webpage/.newsletter/title]]'] ?? null ) === 'Subscribe' && ( $enRuntime['[[/_nino/webpage/.newsletter/description]]'] ?? null ) === '' );
check( '...writes no uri key, so the feature\'s path is not copied and cannot go stale, and nothing goes on the blacklist', isset( \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] )['[[/_nino/webpage/.newsletter/uri]]'] ) === false
	&& array_filter( \Nino\Filesystem::getFileContent( $appData, '/text/blacklist.php', [] ), static fn( string $key ): bool => str_starts_with( $key, '/_nino/webpage/.newsletter' ) ) === [] );
check( '...and no route into config.php', \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/http/routes'] === $configBeforeRuntime['/nino/http/routes'] );
check( '...and answers with the list as it stands now', ( array_column( $body['runtime'], null, 'uri' )['/.newsletter']['text']['de_DE']['name'] ?? null ) === 'Newsletter' );
check( 'the key is the one the menu and the page header read, so it renders', \Nino\Html::renderTextfill( $appData, '/_nino/webpage/.newsletter/name' ) === 'Newsletter' );

// A directory where the language file's sidecar lock goes: lockFile() cannot open it, so the
// write is refused - what a read-only or full disk gives, without needing either
$runtimeLock = $sandbox. '/private/data/.locks/'. sha1( '/text/de_DE.php' ). '.lock';
unset( $appData['./nino/filesystem/locks'] );
@unlink( $runtimeLock );
@mkdir( $runtimeLock );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSaveTexts', [ 'uri' => '/.newsletter', 'text' => $runtimeText(
	[ 'name' => 'Neu', 'title' => 'Neu', 'description' => '' ],
	[ 'name' => 'New', 'title' => 'New', 'description' => '' ]
) ] );
check( 'routes/savetexts that could not write the language file says so rather than reporting success', $status === 500 && str_contains( (string) ( $body['error'] ?? '' ), '/text/de_DE.php' ) === true && isset( $body['runtime'] ) === false );
@rmdir( $runtimeLock );
unset( $appData['./nino/filesystem/locks'], $appData['./nino/filesystem/cache'] );
check( '...and the text it had is still there', ( \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] )['[[/_nino/webpage/.newsletter/name]]'] ?? null ) === 'Newsletter' );

// The title and the description land in an attribute of the page head, through a blind str_replace
[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSaveTexts', [ 'uri' => '/.newsletter', 'text' => $runtimeText(
	[ 'name' => '<b>Newsletter</b>', 'title' => 'x" onmouseover="y', 'description' => '<script>z</script>Alle drei Monate.' ],
	[ 'name' => 'Newsletter', 'title' => 'Subscribe', 'description' => '' ]
) ] );
$deRuntime = \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] );
check( 'routes/savetexts stores the words as plain text, as the Text panel does: no markup, no quote that closes an attribute', $status === 200 && $deRuntime['[[/_nino/webpage/.newsletter/name]]'] === 'Newsletter'
	&& $deRuntime['[[/_nino/webpage/.newsletter/title]]'] === 'x&quot; onmouseover=&quot;y' && str_contains( $deRuntime['[[/_nino/webpage/.newsletter/description]]'], '<' ) === false );
callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSaveTexts', [ 'uri' => '/.newsletter', 'text' => $runtimeText(
	[ 'name' => 'Newsletter', 'title' => 'Newsletter abonnieren', 'description' => 'Alle drei Monate.' ],
	[ 'name' => 'Newsletter', 'title' => 'Subscribe', 'description' => '' ]
) ] );

[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSaveTexts', [ 'uri' => '/nowhere', 'text' => $runtimeText( [ 'name' => 'x', 'title' => 'y' ], [ 'name' => 'x', 'title' => 'y' ] ) ] );
check( 'routes/savetexts is a 404 for an Element-URI no feature route carries', $status === 404 && isset( \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] )['[[/_nino/webpage/nowhere/name]]'] ) === false );
[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSaveTexts', [ 'uri' => '/contact', 'text' => $runtimeText( [ 'name' => 'x', 'title' => 'y' ], [ 'name' => 'x', 'title' => 'y' ] ) ] );
check( '...and for the Element-URI of a persisted page, which is saved the way it always was', $status === 404 );
[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSaveTexts', [ 'uri' => '/.search', 'text' => $runtimeText( [ 'name' => 'x', 'title' => 'y' ], [ 'name' => 'x', 'title' => 'y' ] ) ] );
check( '...and for a route that is no page', $status === 404 );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSaveTexts', [ 'uri' => '/hello', 'text' => $runtimeText( [ 'name' => 'Hallo', 'title' => 'Hallo Welt' ], [ 'name' => 'Hello', 'title' => '' ] ) ] );
check( 'a title missing in one language is refused with the code and the field, and nothing is written', $status === 400 && ( $body['code'] ?? '' ) === 'routes_missing_title' && ( $body['params'] ?? [] ) === [ 'en_US' ] && ( $body['field'] ?? '' ) === 'title'
	&& isset( \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] )['[[/_nino/webpage/hello/name]]'] ) === false );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSaveTexts', [ 'uri' => '/hello', 'text' => $runtimeText( [ 'name' => '', 'title' => 'y' ], [ 'name' => 'Hello', 'title' => 'x' ] ) ] );
check( '...and so is a missing name', $status === 400 && ( $body['code'] ?? '' ) === 'routes_missing_name' );
check( 'the log has a line for it, with the Element-URI', \Nino\Modules\Routes\Admin::log( 'routes/savetexts', [ 'uri' => '/.newsletter' ] ) === 'Edit Feature Route /.newsletter' );
$logLines = [
	\Nino\Modules\Routes\Admin::log( 'routes/save', [ 'originalUri' => '', 'uri' => '/site-x' ] ),
	\Nino\Modules\Routes\Admin::log( 'routes/save', [ 'originalUri' => '/site-x', 'uri' => '/site-x' ] ),
	\Nino\Modules\Routes\Admin::log( 'routes/delete', [ 'uri' => '/site-x' ] ),
	\Nino\Modules\Routes\Admin::log( 'routes/move', [ 'uri' => '/site-x', 'direction' => 'down' ] ),
];
check( '...and so has the page of a save, a delete and a move: the Element-URI names it, a new page is told from one saved again, and a move says which way', count( array_unique( $logLines ) ) === 4
	&& count( array_filter( $logLines, fn( string $line ): bool => str_contains( $line, '/site-x' ) ) ) === 4 && str_contains( $logLines[3], 'down' ) );
\Nino\Auth::logoutUser( $appData );
[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSaveTexts', [ 'uri' => '/hello', 'text' => [] ] );
check( '...and routes/savetexts needs the panel\'s session and permission like every action of it', $status === 401 );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
// --- Routes: who may call the five actions ----------------------------------------------------------------------------

/*	The panel is the directory of the pages with a record over it, and it calls the five actions of \Nino\Modules\Routes\Admin and no other. What stands in
	front of them is the dispatch of the workbench (a session, the token the csrf guard has checked) and guardPerm() (the right /_admin/routes/manage). Each
	action is called through Admin::handlePost(), as the page calls it: with no session, with a token the csrf guard refused, with an account that has
	another right, and with the right - which does what the action does	*/
echo "\nRoutes - who may call the five actions\n";


foreach( [ '/acc-a', '/acc-b' ] as $accUri )
	callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [ 'originalUri' => '', 'uri' => $accUri, 'httpUris' => [ '' => $accUri ], 'template' => 'page-about', 'text' => $pageText( $accUri ) ] );

$routeActions = [
	'routes/list'				=> [],
	'routes/save'				=> [ 'originalUri' => '/acc-a', 'uri' => '/acc-a', 'httpUris' => [ '' => '/acc-a' ], 'template' => 'page-about', 'text' => $pageText( 'acc-a changed' ) ],
	'routes/move'				=> [ 'uri' => '/acc-b', 'direction' => 'up' ],
	'routes/delete'			=> [ 'uri' => '/acc-b' ],
	'routes/savetexts'	=> [ 'uri' => '/.newsletter', 'text' => $runtimeText( [ 'name' => 'Rechte', 'title' => 'Rechte' ], [ 'name' => 'Rights', 'title' => 'Rights' ] ) ],
];
// What the actions write: the routes of config.php and the texts of the first language
$routesHeld = static fn(): string => serialize( [ \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/http/routes'] ?? null, \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] ) ] );
$routesAnswers = [ 'session' => [], 'token' => [], 'right' => [] ];
$routesBefore = $routesHeld();

\Nino\Auth::logoutUser( $appData );

foreach( $routeActions as $routeAction => $routeData ) {
	[ $status, $body ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], $routeData, $routeAction );
	$routesAnswers['session'][$routeAction] = [ $status, $body['code'] ?? '', $routesHeld() === $routesBefore ];
}

ninoUser( $appData, 'otherright@example.com', [ '/_admin/images/manage' ] );

foreach( $routeActions as $routeAction => $routeData ) {
	[ $status, $body ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], $routeData, $routeAction );
	$routesAnswers['right'][$routeAction] = [ $status, $body['error'] ?? '', $routesHeld() === $routesBefore ];
}

\Nino\Auth::logoutUser( $appData );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

foreach( $routeActions as $routeAction => $routeData ) {
	[ $status, $body ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], $routeData, $routeAction, 403 );
	$routesAnswers['token'][$routeAction] = [ $status, $body['code'] ?? '', $routesHeld() === $routesBefore ];
}

\Nino\Auth::deleteUser( $appData, 'otherright@example.com' );

check( 'with no session every one of the five actions is a 401 with the code "session", and nothing is read or written', $routesAnswers['session'] === array_fill_keys( array_keys( $routeActions ), [ 401, 'session', true ] ) );
check( '...with the right of another panel and not the right to manage the routes every one is a 403, "not allowed", and nothing is read or written', $routesAnswers['right'] === array_fill_keys( array_keys( $routeActions ), [ 403, 'not allowed', true ] ) );
check( '...with a token the csrf guard refused every one is a 403 and is not looked at', $routesAnswers['token'] === array_fill_keys( array_keys( $routeActions ), [ 403, '', true ] ) );

ninoUser( $appData, 'routesright@example.com', [ \Nino\Modules\Routes\Admin::MANAGE_PERM ] );

[ $status, $body ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'routes/list' );
check( 'with the right the list answers the pages in the order they are stored in, with what the table shows and the record reads - and writes nothing', $status === 200 && $routesHeld() === $routesBefore && in_array( '/acc-a', array_column( $body['pages'], 'uri' ), true )
	&& array_search( '/acc-a', array_column( $body['pages'], 'uri' ), true ) < array_search( '/acc-b', array_column( $body['pages'], 'uri' ), true )
	&& array_keys( $body['pages'][0] ) === [ 'uri', 'httpUri', 'httpUris', 'template', 'navs', 'statusCode', 'body', 'text', 'stamp', 'deletable' ] && isset( $body['runtime'], $body['templates'], $body['locales'], $body['localeNames'], $body['selectedLocale'], $body['navs'], $body['navNames'], $body['defaultTemplate'] ) );
[ $status ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], $routeActions['routes/save'], 'routes/save' );
check( '...a save writes the page: its texts', $status === 200 && ( \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] )['[[/_nino/webpage/acc-a/name]]'] ?? '' ) === 'acc-a changed' );
$accOrder = static fn(): array => array_column( ( ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'routes/list' )[1] )['pages'], 'uri' );
$accBefore = $accOrder();
[ $status ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], $routeActions['routes/move'], 'routes/move' );
$accAfter = $accOrder();
check( '...a move swaps the page with its neighbour in the stored order', $status === 200 && array_search( '/acc-b', $accAfter, true ) === array_search( '/acc-b', $accBefore, true ) - 1 );
// A page a feature routes is in no config.php, and a save of the routes reads them anew: it is there when its texts are written
$appData['/nino/http/routes']['GET://.newsletter'] = [ 'uri' => '/.newsletter', 'body' => '[template /templates/page-newsletter]' ];
[ $status ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], $routeActions['routes/savetexts'], 'routes/savetexts' );
check( '...savetexts writes the texts of a page a feature routes', $status === 200 && ( \Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] )['[[/_nino/webpage/.newsletter/name]]'] ?? '' ) === 'Rechte' );
[ $status ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], $routeActions['routes/delete'], 'routes/delete' );
check( '...and a delete takes the routes of the page away, and no other', $status === 200 && in_array( '/acc-b', $accOrder(), true ) === false && in_array( '/acc-a', $accOrder(), true ) === true );

\Nino\Auth::logoutUser( $appData );
\Nino\Auth::deleteUser( $appData, 'routesright@example.com' );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiDelete', [ 'uri' => '/acc-a' ] );

foreach( [ 'name', 'title', 'description' ] as $runtimeField )
	foreach( [ '/text/de_DE.php', '/text/en_US.php' ] as $runtimeFile )
		\Nino\Filesystem::mutate( $appData, $runtimeFile, function( array $content ) use ( $runtimeField ): array {
			unset( $content['[[/_nino/webpage/.newsletter/'. $runtimeField. ']]'] );
			return $content;
		} );
unset( $appData['/nino/http/routes']['GET://blog/*'], $appData['/nino/http/routes']['GET://.newsletter'], $appData['/nino/http/routes']['GET://.search'], $appData['/nino/http/routes']['GET://hello'], $appData['/nino/http/routes']['POST://.newsletter'] );

array_pop( $appData['/nino/modules'] ); // drop the simulated Navigation module again

unlink( $sandbox. '/private/templates/page-about.tpl' );
unlink( $sandbox. '/private/templates/page-contact.tpl' );
unlink( $sandbox. '/private/templates/not-a-page.tpl' );

\Nino\Auth::logoutUser( $appData );
[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiList' );
check( 'PageEditor actions require an authed _admin session too', $status === 401 );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

// A config.php that holds the routes as null - a hand edit - is a project without routes, as the readers took it
// before they read through AppData::stored(): the tile counts none and a move finds no page, where a TypeError is a 500
$routesStored = \Nino\AppData::stored( $appData, '/nino/http/routes' );
\Nino\Filesystem::mutate( $appData, '/config.php', static function( array $config ): array { $config['/nino/http/routes'] = null; return $config; } );
[ $nullStatus ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiMove', [ 'uri' => '/site-about', 'direction' => 'up' ] );
check( 'a config.php that holds the routes as null is a project without routes: the dashboard tile counts none and a move finds no page', \Nino\Modules\Routes\Admin::count( $appData ) === 0 && $nullStatus === 404 );
\Nino\Filesystem::mutate( $appData, '/config.php', static function( array $config ) use ( $routesStored ): array { $config['/nino/http/routes'] = $routesStored; return $config; } );

echo "\n";


// --- Modules\Navigation\Admin - which menus exist, and what stands in them -------

echo "Modules\\Navigation\\Admin - menus and their running order\n";

// Same two config keys the Routes module writes, from the other side: this
// one opens one menu and sets its whole running order. Route bodies are
// deliberately mixed - a page route, and one no page editor manages
// (robots.txt) - to prove a menu is only ever "a path with a name"
\Nino\Filesystem::mutate( $appData, '/config.php', function( array $config ): array {
	$config['/nino/html/navs'] = [ 'main', 'footer' ];
	$config['/nino/http/routes'] = [
		'GET://' 						=> [ 'uri' => '/home', 	'body' => '[template /templates/page-home]', 'navs' => [ 'main' => 1 ] ],
		'GET://robots.txt' 	=> [ 'uri' => '/robots.txt', 'body' => '[template /templates/robots]' ],
		'GET://contact' 		=> [ 'uri' => '/contact', 'body' => '[template /templates/page-contact]', 'navs' => [ 'main' => 2 ] ],
		'GET://legal' 			=> [ 'uri' => '/legal', 'body' => '[template /templates/page-legal]' ],
	];
	return $config;
} );
$appData['/nino/html/navs'] = [ 'main', 'footer' ];
// The live routes are the persisted ones here: nothing registers a route of its own yet
$appData['/nino/http/routes'] = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/http/routes'];
\Nino\Filesystem::putFileContent( $appData, '/text/de_DE.php', array_merge(
	\Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] ),
	[ '[[/_nino/webpage/home/name]]' => 'Start', '[[/_nino/webpage/contact/name]]' => 'Kontakt', '[[/_nino/webpage/legal/name]]' => 'Impressum' ]
) );

$navKeys = fn( array $body ): array => array_column( $body['navs'], 'key' );
$entriesOf = fn( array $body, string $key ): array => array_column(
	$body['navs'][ array_search( $key, array_column( $body['navs'], 'key' ), true ) ]['entries'], 'httpUri'
);

[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiList' );
check( 'apiList succeeds', $status === 200 );
check( 'lists every registered menu, in registry order', $navKeys( $body ) === [ 'main', 'footer' ] );
check( 'a menu reports its members in running order', $entriesOf( $body, 'main' ) === [ '/', '/contact' ] );
check( 'a registered menu nobody is in is still listed, empty', $entriesOf( $body, 'footer' ) === [] );
check( 'offers every GET route as a possible entry, not just the page ones', array_column( $body['routes'], 'httpUri' ) === [ '/', '/robots.txt', '/contact', '/legal' ] );
check( 'labels a route by the /_nino/webpage<uri>/name key the menu would render', $body['routes'][0]['label'] === 'Start' );
check( '...and falls back to the path for one nobody named', $body['routes'][1]['label'] === '/robots.txt' );
check( 'a route with no name is reported as such - routeLines() would skip it', $body['routes'][1]['named'] === false && $body['routes'][0]['named'] === true );
check( 'a route that is in config.php is not marked as a runtime one', array_column( $body['routes'], 'runtime' ) === [ false, false, false, false ] );

// A menu is saved as a whole: Save posts the complete running order, there is no
// action that adds, moves or removes one entry
check( 'the three per-entry actions are gone', array_keys( \Nino\Modules\Navigation\Admin::actions() ) === [ 'navs/list', 'navs/save', 'navs/delete' ] );

$configNow = static fn(): string => (string) file_get_contents( $sandbox. '/private/config.php' );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'main', 'key' => 'main', 'entries' => [ '/legal', '/', '/contact' ] ] );
check( 'saving a menu with its entries succeeds', $status === 200 );
check( 'the entries are the menu\'s running order, in the order they were posted', $entriesOf( $body, 'main' ) === [ '/legal', '/', '/contact' ] );

$routesAfterOrder = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/http/routes'];
check( 'membership is written onto the route itself, densely numbered 1..n', [
	$routesAfterOrder['GET://legal']['navs'], $routesAfterOrder['GET://']['navs'], $routesAfterOrder['GET://contact']['navs'],
] === [ [ 'main' => 1 ], [ 'main' => 2 ], [ 'main' => 3 ] ] );
check( 'the route array itself is not reordered by a menu save', array_keys( $routesAfterOrder ) === [ 'GET://', 'GET://robots.txt', 'GET://contact', 'GET://legal' ] );
check( 'no runtime membership key is written while there are none', array_key_exists( '/nino/html/navroutes', \Nino\Filesystem::getFileContent( $appData, '/config.php', [] ) ) === false );

// A member that is left out loses its membership - and a route left in no menu
// carries no "navs" at all rather than an empty one
[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'main', 'key' => 'main', 'entries' => [ '/contact', '/legal' ] ] );
check( 'a save with fewer entries succeeds', $status === 200 && $entriesOf( $body, 'main' ) === [ '/contact', '/legal' ] );

$routesAfterLeaveOut = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/http/routes'];
check( 'the entries that stay are renumbered from 1', [ $routesAfterLeaveOut['GET://contact']['navs'], $routesAfterLeaveOut['GET://legal']['navs'] ] === [ [ 'main' => 1 ], [ 'main' => 2 ] ] );
check( 'a route that was left out carries no "navs" key rather than an empty one, and survives', isset( $routesAfterLeaveOut['GET://'] ) === true && isset( $routesAfterLeaveOut['GET://']['navs'] ) === false );

// Refusals write nothing
$configBeforeRefusals = $configNow();
foreach( [
	'a route listed twice' 					=> [ [ '/contact', '/legal', '/contact' ], 400, 'navs_duplicate_entry' ],
	'the same route in two spellings' => [ [ '/contact', 'contact/' ], 400, 'navs_duplicate_entry' ],
	'a route that does not exist' 	=> [ [ '/contact', '/does-not-exist' ], 404, 'navs_unknown_route' ],
	'a workbench route' 							=> [ [ '/_admin' ], 404, 'navs_unknown_route' ],
	'entries that are no list' 			=> [ 'contact', 400, 'navs_invalid_entries' ],
	'an entry that is no uri' 			=> [ [ '/contact', 7 ], 400, 'navs_invalid_entries' ],
] as $label => [ $refused, $refusedStatus, $refusedCode ] ) {
	[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'main', 'key' => 'main', 'entries' => $refused ] );
	check( $label. ' is refused with '. $refusedStatus. ' and its code', $status === $refusedStatus && ( $body['code'] ?? '' ) === $refusedCode );
}
[ $status ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'nope', 'key' => 'nope', 'entries' => [ '/contact' ] ] );
check( 'entries for an unknown menu 404 as well', $status === 404 );
check( '...and none of the refusals wrote anything', $configNow() === $configBeforeRefusals );

// Entries stay optional: a save without them only creates or renames
[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'main', 'key' => 'main' ] );
check( 'a save without entries leaves the running order alone', $status === 200 && $entriesOf( $body, 'main' ) === [ '/contact', '/legal' ] );

// Put the menu back the way the checks below were written against
callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'main', 'key' => 'main', 'entries' => [ '/', '/contact' ] ] );
$routesAfterRestore = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/http/routes'];
check( 'a route that was left out comes back into the menu at the place it was given', [ $routesAfterRestore['GET://']['navs'], $routesAfterRestore['GET://contact']['navs'] ] === [ [ 'main' => 1 ], [ 'main' => 2 ] ] );
check( '...and the one that was dropped is in no menu, and still a route', isset( $routesAfterRestore['GET://legal']['navs'] ) === false && isset( $routesAfterRestore['GET://legal'] ) === true );

// Create
[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => '', 'key' => 'meta' ] );
check( 'creating a menu succeeds', $status === 200 );
check( 'it is registered, at the end', $navKeys( $body ) === [ 'main', 'footer', 'meta' ] );
check( '...and starts empty', $entriesOf( $body, 'meta' ) === [] );

[ $status ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => '', 'key' => 'meta' ] );
check( 'creating one that already exists 409s', $status === 409 );

foreach( [ 'Main Menu', 'main/sub', '', '2fast', 'MAIN' ] as $badKey ) {
	[ $status ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => '', 'key' => $badKey ] );
	check( 'rejects "'. $badKey. '" as a menu id', $status === 400 );
}

// Rename: follows the key into the registry and onto every member route
[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'main', 'key' => 'primary' ] );
check( 'renaming succeeds', $status === 200 );
check( 'the renamed menu keeps its place in the registry', $navKeys( $body ) === [ 'primary', 'footer', 'meta' ] );
check( '...and keeps its members, in order', $entriesOf( $body, 'primary' ) === [ '/', '/contact' ] );

$routesAfterRename = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/http/routes'];
check( 'every member route carries the new key, at the priority it had', [ $routesAfterRename['GET://']['navs'], $routesAfterRename['GET://contact']['navs'] ] === [ [ 'primary' => 1 ], [ 'primary' => 2 ] ] );
check( 'the old key is gone from the routes', isset( $routesAfterRename['GET://']['navs']['main'] ) === false );

[ $status ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'primary', 'key' => 'footer' ] );
check( 'renaming onto a registered id 409s', $status === 409 );

// ...and onto one only a route carries: without this the rename would merge
// two memberships into one and silently drop a priority
\Nino\Filesystem::mutate( $appData, '/config.php', function( array $config ): array {
	$config['/nino/http/routes']['GET://']['navs']['handwritten'] = 4;
	return $config;
} );
[ $status ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'primary', 'key' => 'handwritten' ] );
check( 'renaming onto an id only a hand-written route carries 409s too', $status === 409 );

[ $status ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'nope', 'key' => 'whatever' ] );
check( 'renaming an unknown menu 404s', $status === 404 );

// Rename and entries in one call, one lock, one write
[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'meta', 'key' => 'metax', 'entries' => [ '/legal' ] ] );
check( 'a rename and its entries go through in one save', $status === 200 && $navKeys( $body ) === [ 'primary', 'footer', 'metax' ] && $entriesOf( $body, 'metax' ) === [ '/legal' ] );
check( '...and the route carries the new key only', \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/http/routes']['GET://legal']['navs'] === [ 'metax' => 1 ] );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'metax', 'key' => 'meta', 'entries' => [] ] );
check( 'an empty list empties the menu, and the route it held carries no "navs" afterwards', $status === 200 && $entriesOf( $body, 'meta' ) === []
	&& isset( \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/http/routes']['GET://legal']['navs'] ) === false );

// Delete: out of the registry, and off every route
[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiDelete', [ 'key' => 'primary' ] );
check( 'deleting succeeds', $status === 200 );
check( 'it is out of the registry', $navKeys( $body ) === [ 'footer', 'meta' ] );

$routesAfterDelete = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/http/routes'];
check( 'every member route lost the membership too', isset( $routesAfterDelete['GET://contact']['navs'] ) === false );
check( 'a route that was in a second menu keeps that one', $routesAfterDelete['GET://']['navs'] === [ 'handwritten' => 4 ] );
check( 'the routes themselves survive', array_keys( $routesAfterDelete ) === [ 'GET://', 'GET://robots.txt', 'GET://contact', 'GET://legal' ] );

[ $status ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiDelete', [ 'key' => 'primary' ] );
check( 'deleting an unknown menu 404s', $status === 404 );

// Deleting the last one really does leave none.
callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiDelete', [ 'key' => 'footer' ] );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiDelete', [ 'key' => 'meta' ] );
check( 'the last menu can be deleted, and stays deleted', $navKeys( $body ) === [] );

/*	The registry a save or a delete starts from is the one config.php holds
	under the lock, not the copy this request loaded when it began: another
	request may have changed the file since, and writing the old copy back
	would lose its menus (or give back one it deleted). The copy is stale
	here on purpose - it knows 'main' and a 'ghost' that is gone, the file
	knows 'footer' and 'side'.	*/
\Nino\Filesystem::mutate( $appData, '/config.php', function( array $config ): array {
	$config['/nino/html/navs'] = [ 'main', 'footer', 'side' ];
	return $config;
} );
$registryInFile = static fn(): array => \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/html/navs'];

$appData['/nino/html/navs'] = [ 'main', 'ghost' ];
[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => '', 'key' => 'top' ] );
check( 'a create keeps the menus that are only in config.php', $status === 200 && $registryInFile() === [ 'main', 'footer', 'side', 'top' ] && $navKeys( $body ) === [ 'main', 'footer', 'side', 'top' ] );

[ $status ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => '', 'key' => 'side' ] );
check( '...and an id that only config.php knows is taken', $status === 409 );

$appData['/nino/html/navs'] = [ 'main', 'ghost' ];
[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'side', 'key' => 'flank' ] );
check( 'a rename finds a menu that is only in config.php, and keeps its place', $status === 200 && $registryInFile() === [ 'main', 'footer', 'flank', 'top' ] );

$appData['/nino/html/navs'] = [ 'main', 'ghost' ];
[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiDelete', [ 'key' => 'footer' ] );
check( 'a delete removes one menu and keeps the others of config.php', $status === 200 && $registryInFile() === [ 'main', 'flank', 'top' ] && $navKeys( $body ) === [ 'main', 'flank', 'top' ] );

\Nino\Filesystem::mutate( $appData, '/config.php', function( array $config ): array {
	$config['/nino/html/navs'] = [];
	return $config;
} );

unset( $appData['/nino/html/navs'] );
check( 'a missing navigation registry exposes no implicit menu', \Nino\Modules\Navigation\Admin::registry( $appData ) === [] );
$appData['/nino/html/navs'] = [];
check( 'an empty navigation registry stays empty', \Nino\Modules\Navigation\Admin::registry( $appData ) === [] );

/*	What "named" has to mean: the menu renders the name through the fill
	engine, and that merges the locale-independent global.php under the file
	of the locale the visitor is on. A name written once in global.php, and a
	name written only in a language that is not the native one, are both names
	the menu puts on the page - and the panel read the native locale's file
	alone, so it called them missing and refused to offer the route.	*/
\Nino\Filesystem::mutate( $appData, '/config.php', function( array $config ): array {
	$config['/nino/http/routes']['GET://shared']	= [ 'uri' => '/shared', 'body' => '[template /templates/page-shared]' ];
	$config['/nino/http/routes']['GET://jobs'] 		= [ 'uri' => '/jobs', 'body' => '[template /templates/page-jobs]' ];
	$config['/nino/http/routes']['GET://press'] 	= [ 'uri' => '/press', 'body' => '[template /templates/page-press]' ];
	return $config;
} );
\Nino\Filesystem::putFileContent( $appData, '/text/global.php', array_merge(
	\Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] ),
	[ '[[/_nino/webpage/shared/name]]' => 'Shared', '[[/_nino/webpage/press/name]]' => 'Press' ]
) );
\Nino\Filesystem::putFileContent( $appData, '/text/en_US.php', array_merge(
	\Nino\Filesystem::getFileContent( $appData, '/text/en_US.php', [] ),
	[ '[[/_nino/webpage/jobs/name]]' => 'Jobs' ]
) );
\Nino\Filesystem::putFileContent( $appData, '/text/de_DE.php', array_merge(
	\Nino\Filesystem::getFileContent( $appData, '/text/de_DE.php', [] ),
	[ '[[/_nino/webpage/press/name]]' => 'Presse' ]
) );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiList' );
$byUri = array_column( $body['routes'], null, 'httpUri' );

check( 'apiList succeeds after the three unnamed-looking routes joined', $status === 200 );
check( 'a name written once in global.php for every language is a name', ( $byUri['/shared']['named'] ?? null ) === true
	&& ( $byUri['/shared']['label'] ?? null ) === 'Shared' );
check( 'a name only a non-native locale carries is a name too - that menu renders it', ( $byUri['/jobs']['named'] ?? null ) === true
	&& ( $byUri['/jobs']['label'] ?? null ) === 'Jobs' );
check( 'the locale file still beats global.php for the label, as the fill engine does', ( $byUri['/press']['label'] ?? null ) === 'Presse' );
check( '...and a route no language named at all is still reported unnamed', ( $byUri['/robots.txt']['named'] ?? null ) === false
	&& ( $byUri['/robots.txt']['label'] ?? null ) === '/robots.txt' );

/*	Routes that exist only at runtime. A feature registers its routes in its
	init(), so /blog is in the live route array and nowhere in config.php - it
	has no route of its own to carry a "navs". The panel offers it all the same,
	and what it joins lives in '/nino/html/navroutes', which the shortcode reads
	for a live route (see http-smoke.php). Config.php never gets a stub route:	*/
$persistedRoutes = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/http/routes'];
$runtimeRoutes = [
	'GET://blog' 								=> [ 'uri' => '/blog', 'body' => '' ],
	'GET://blog/*' 							=> [ 'uri' => '/blog/*', 'body' => '' ],
	'GET://.search' 						=> [ 'uri' => '/.search', 'body' => '' ],
	'GET://_admin' 							=> [ 'uri' => '/_admin', 'body' => '' ],
	'GET://_admin/recovery.php' => [ 'uri' => '/_admin/recovery.php', 'body' => '' ],
	'POST://.newsletter' 				=> [ 'uri' => '/.newsletter', 'body' => '' ],
];
$appData['/nino/http/routes'] = $persistedRoutes + $runtimeRoutes;
[ $status ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => '', 'key' => 'main' ] );
check( 'a menu for the runtime routes to join is created', $status === 200 );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiList' );
$offered = array_column( $body['routes'], null, 'httpUri' );
check( 'a route registered only at runtime is offered, marked as one', ( $offered['/blog']['runtime'] ?? null ) === true && ( $offered['/blog']['named'] ?? null ) === false );
check( '...a technical route that has no entry in config.php too: the menu\'s owner decides what a visitor should see', isset( $offered['/.search'] ) === true );
check( '...but no wildcard route, no route of the workbench - the recovery page included - and no POST endpoint', isset( $offered['/blog/*'], $offered['/_admin'], $offered['/_admin/recovery.php'], $offered['/.newsletter'] ) === false );
check( '...while the persisted technical route stays offered, and is not marked as a runtime one', ( $offered['/robots.txt']['runtime'] ?? null ) === false );

$configBeforeRuntime = $configNow();
[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'main', 'key' => 'main', 'entries' => [ '/', '/blog', '/contact' ] ] );
check( 'a runtime route can be put into the running order', $status === 200 && $entriesOf( $body, 'main' ) === [ '/', '/blog', '/contact' ] );

$configAfterRuntime = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] );
check( 'its membership is written under /nino/html/navroutes, by the page\'s Element-URI, at its position in the order', ( $configAfterRuntime['/nino/html/navroutes'] ?? null ) === [ '/blog' => [ 'main' => 2 ] ] );
check( '...the routes that are in config.php take the numbers around it', [ $configAfterRuntime['/nino/http/routes']['GET://']['navs']['main'], $configAfterRuntime['/nino/http/routes']['GET://contact']['navs']['main'] ] === [ 1, 3 ] );
check( '...and no stub route for it is written into config.php - nor any other runtime route', array_keys( $configAfterRuntime['/nino/http/routes'] ) === array_keys( $persistedRoutes ) );
check( 'the live route array still holds the runtime routes after the save', isset( $appData['/nino/http/routes']['GET://blog'], $appData['/nino/http/routes']['GET://_admin/recovery.php'] ) === true
	&& array_keys( array_diff_key( $appData['/nino/http/routes'], $persistedRoutes ) ) === array_keys( $runtimeRoutes ) );

// The shortcode's side of it, from the same config: the menu renders the
// runtime route in its place once it is named
$appData['/nino/html/navroutes'] = $configAfterRuntime['/nino/html/navroutes'];
\Nino\Html::addFills( $appData, [ '/_nino/webpage/blog/name' => 'Blog', '/_nino/webpage/home/name' => 'Start', '/_nino/webpage/contact/name' => 'Kontakt' ], 'de_DE' );
\Nino\Locales::setCurrentLocale( $appData, 'de_DE' );
check( 'the Navigation shortcode draws the runtime route between the two pages', \Nino\Modules\Navigation::routeLines( $appData, 'main' ) === [ '/:Start', '/blog:Blog', '/contact:Kontakt' ] );

// A runtime route that is gone - its feature switched off - is not offered, is
// not rendered, and drops out with the next save of that menu
$appData['/nino/http/routes'] = $persistedRoutes;
[ , $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiList' );
check( 'a runtime route that is not live any more is neither offered nor listed in its menu', isset( array_column( $body['routes'], null, 'httpUri' )['/blog'] ) === false && $entriesOf( $body, 'main' ) === [ '/', '/contact' ] );
unset( $appData['/nino/html/navroutes'] );
check( '...nor rendered', in_array( '/blog:Blog', \Nino\Modules\Navigation::routeLines( $appData, 'main' ), true ) === false );

[ $status ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'main', 'key' => 'main', 'entries' => [ '/', '/blog' ] ] );
check( 'it cannot be saved into a menu while it is gone', $status === 404 );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'main', 'key' => 'main', 'entries' => [ '/', '/contact' ] ] );
check( 'the next save of that menu drops what was stored for it', $status === 200 && array_key_exists( '/nino/html/navroutes', \Nino\Filesystem::getFileContent( $appData, '/config.php', [] ) ) === false );

// Rename and delete follow a runtime membership too
$appData['/nino/http/routes'] = $persistedRoutes + $runtimeRoutes;
callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'main', 'key' => 'main', 'entries' => [ '/blog', '/', '/.search' ] ] );
check( 'two runtime routes in one menu, one of them first', ( \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/html/navroutes'] ?? null ) === [ '/blog' => [ 'main' => 1 ], '/.search' => [ 'main' => 3 ] ] );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'main', 'key' => 'primary' ] );
check( 'a rename follows the key onto a runtime membership', $status === 200 && $entriesOf( $body, 'primary' ) === [ '/blog', '/', '/.search' ]
	&& ( \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/html/navroutes']['/blog'] ?? null ) === [ 'primary' => 1 ] );
[ $status ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => '', 'key' => 'primary' ] );
check( 'a menu id a runtime membership carries is taken', $status === 409 );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiDelete', [ 'key' => 'primary' ] );
check( 'deleting a menu takes its runtime memberships away too, and the key with them when none is left', $status === 200
	&& array_key_exists( '/nino/html/navroutes', \Nino\Filesystem::getFileContent( $appData, '/config.php', [] ) ) === false );
check( '...and the runtime routes are still live afterwards', isset( $appData['/nino/http/routes']['GET://blog'] ) === true );
$appData['/nino/http/routes'] = $persistedRoutes;
unset( $appData['/nino/html/navroutes'] );

/*	A page with a route per language - the imprint of Modules\Legal - is one
	entry: its routes share an Element-URI, the menu keeps the page by that
	uri, and a path of any of its routes names it. Nothing is written for it
	into config.php's routes	*/
$languageRoutes = [
	'GET://imprint' 		=> [ 'uri' => '/legal/imprint', 'locale' => 'en_US', 'body' => '', 'maintenance' => false ],
	'GET://impressum' 	=> [ 'uri' => '/legal/imprint', 'locale' => 'de_DE', 'body' => '', 'maintenance' => false ],
	'GET://shared-page' => [ 'uri' => '/legal/shared', 'body' => '' ],
];
\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', function( array $content ): array { $content['[[/_nino/webpage/legal/imprint/name]]'] = 'Impressum'; return $content; } );
\Nino\Filesystem::mutate( $appData, '/text/en_US.php', function( array $content ): array { $content['[[/_nino/webpage/legal/imprint/name]]'] = 'Imprint'; return $content; } );
$appData['/nino/http/routes'] = $persistedRoutes + $languageRoutes;
callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => '', 'key' => 'legal' ] );
[ , $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiList' );
$languageEntries = array_values( array_filter( $body['routes'], static fn( array $route ): bool => $route['uri'] === '/legal/imprint' ) );
check( 'the routes of one Element-URI are one entry, named in the native language, with every path', count( $languageEntries ) === 1
	&& $languageEntries[0]['label'] === 'Impressum' && $languageEntries[0]['runtime'] === true && $languageEntries[0]['named'] === true );
check( '...the path of the native language names it, all of them are listed', $languageEntries[0]['httpUri'] === '/impressum' && $languageEntries[0]['paths'] === [ '/impressum', '/imprint' ] );
check( 'a route on its own has its one path', array_column( $body['routes'], 'paths', 'httpUri' )['/contact'] === [ '/contact' ] );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'legal', 'key' => 'legal', 'entries' => [ '/contact', '/imprint' ] ] );
check( 'any path of the page puts it into the running order, once', $status === 200 && $entriesOf( $body, 'legal' ) === [ '/contact', '/impressum' ] );
$configAfterLanguage = \Nino\Filesystem::getFileContent( $appData, '/config.php', [] );
check( '...under its Element-URI in /nino/html/navroutes, and nowhere as a route of config.php', ( $configAfterLanguage['/nino/html/navroutes'] ?? null ) === [ '/legal/imprint' => [ 'legal' => 2 ] ]
	&& isset( $configAfterLanguage['/nino/http/routes']['GET://imprint'] ) === false && isset( $configAfterLanguage['/nino/http/routes']['GET://impressum'] ) === false );
[ $status ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'legal', 'key' => 'legal', 'entries' => [ '/imprint', '/impressum' ] ] );
check( 'two paths of one page are listed twice', $status === 400 );
check( 'the menu reads it the way the shortcode does, in each language', ( function() use ( &$appData ): bool {
	\Nino\Locales::setCurrentLocale( $appData, 'en_US' );
	$english = \Nino\Modules\Navigation::routeLines( $appData, 'legal' );
	\Nino\Locales::setCurrentLocale( $appData, 'de_DE' );
	return in_array( '/imprint:Imprint', $english, true ) === true && in_array( '/impressum:Impressum', \Nino\Modules\Navigation::routeLines( $appData, 'legal' ), true ) === true;
} )() );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'legal', 'key' => 'rechtliches' ] );
check( 'a rename follows the page\'s Element-URI', $status === 200 && ( \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/html/navroutes']['/legal/imprint'] ?? null ) === [ 'rechtliches' => 2 ] );
[ $status ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => '', 'key' => 'rechtliches' ] );
check( 'a menu id a page is in is taken', $status === 409 );
callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiDelete', [ 'key' => 'rechtliches' ] );
check( 'deleting the menu takes the page out of it', array_key_exists( '/nino/html/navroutes', \Nino\Filesystem::getFileContent( $appData, '/config.php', [] ) ) === false
	&& isset( $appData['/nino/http/routes']['GET://imprint'] ) === true );
$appData['/nino/http/routes'] = $persistedRoutes;
unset( $appData['/nino/html/navroutes'] );

/*	The name of a menu. It is an entry of '/nino/html/navnames' beside the plain list of keys: a menu without a name has no entry,
	and a config.php that holds no name is written back as it was, byte for byte	*/
echo "Modules\\Navigation\\Admin - the name of a menu\n";

\Nino\Filesystem::mutate( $appData, '/config.php', function( array $config ): array {
	$config['/nino/html/navs'] = [ 'main', 'footer' ];
	unset( $config['/nino/html/navnames'] );
	return $config;
} );
$appData['/nino/html/navs'] = [ 'main', 'footer' ];
unset( $appData['/nino/html/navnames'] );
$namesInFile = static fn(): mixed => \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/html/navnames'] ?? null;
$nameOf = static function( array $body, string $key ): ?string {
	$at = array_search( $key, array_column( $body['navs'], 'key' ), true );
	return $at === false ? null : $body['navs'][$at]['name'];
};

callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'main', 'key' => 'main', 'entries' => [ '/', '/contact' ] ] );
$before = $configNow();
[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'main', 'key' => 'main', 'entries' => [ '/', '/contact' ] ] );
check( 'a menu that has no name is saved byte for byte as it was, and is listed with an empty one', $status === 200 && $configNow() === $before && $nameOf( $body, 'main' ) === '' );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'main', 'key' => 'main', 'name' => '  ', 'entries' => [ '/', '/contact' ] ] );
check( '...whether the name is left out or empty', $status === 200 && $configNow() === $before && $namesInFile() === null );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'main', 'key' => 'main', 'name' => '  Hauptmenü ' ] );
check( 'a name is kept trimmed, under its key, beside the plain list of keys', $status === 200 && $namesInFile() === [ 'main' => 'Hauptmenü' ] && $nameOf( $body, 'main' ) === 'Hauptmenü'
	&& \Nino\Filesystem::getFileContent( $appData, '/config.php', [] )['/nino/html/navs'] === [ 'main', 'footer' ] );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'main', 'key' => 'main', 'entries' => [ '/contact', '/' ] ] );
check( 'a save that does not post the name leaves it', $status === 200 && $nameOf( $body, 'main' ) === 'Hauptmenü' && $namesInFile() === [ 'main' => 'Hauptmenü' ] );

$appData['/nino/html/navs'] = [ 'main', 'footer' ];
$appData['/nino/modules'][] = '\\Nino\\Modules\\Navigation';
$kept = $appData['/nino/html/navnames'];
$appData['/nino/html/navnames'] = $kept + [ 'ghost' => 'Geist', 'footer' => 42 ];
[ , $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiList' );
$appData['/nino/html/navnames'] = $kept;
array_pop( $appData['/nino/modules'] );
check( 'the Routes panel is told the names of the menus that have one - not of a menu that is not registered, nor one that is no text', ( $body['navNames'] ?? null ) === [ 'main' => 'Hauptmenü' ] );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'main', 'key' => 'primary' ] );
check( 'a rename of the key takes the name along', $status === 200 && $namesInFile() === [ 'primary' => 'Hauptmenü' ] && $nameOf( $body, 'primary' ) === 'Hauptmenü' );

$refusals = [
	'a line break'			=> "Haupt\nmenü",
	'a null byte'				=> "Haupt\0menü",
	'a direction mark'	=> "Haupt\u{202E}menü",
	'a line separator'	=> "Haupt\u{2028}menü",
	'a tab'							=> "Haupt\tmenü",
	'a list'						=> [ 'a' ],
	'a number'					=> 5,
	'too long'					=> str_repeat( 'ä', \Nino\Modules\Navigation\Admin::NAME_MAX + 1 ),
];
$before = $configNow();
$refused = [];
foreach( $refusals as $what => $posted ) {
	[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'primary', 'key' => 'primary', 'name' => $posted ] );
	if( $status !== 400 || ( $body['code'] ?? '' ) !== 'navs_invalid_name' || ( $body['field'] ?? '' ) !== 'name' )
		$refused[] = $what;
}
check( 'a name that is not one line of plain text is refused at the field "name", and nothing is written'. ( $refused === [] ? '' : ' - not '. implode( ', ', $refused ) ), $refused === [] && $configNow() === $before
	&& \Nino\Modules\Navigation\Admin::cleanName( "Haupt\xC3\x28menü" ) === null );
[ $status ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'primary', 'key' => 'primary', 'name' => str_repeat( 'ä', \Nino\Modules\Navigation\Admin::NAME_MAX ) ] );
check( '...and the longest one it takes is as long as the limit says, counted in characters', $status === 200 && mb_strlen( $namesInFile()['primary'], 'UTF-8' ) === \Nino\Modules\Navigation\Admin::NAME_MAX );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'primary', 'key' => 'primary', 'name' => '' ] );
check( 'an empty name takes the name away, and with the last one the key of names leaves config.php', $status === 200 && $nameOf( $body, 'primary' ) === '' && $namesInFile() === null );

callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'primary', 'key' => 'primary', 'name' => 'Kopf' ] );
callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => '', 'key' => 'side', 'name' => 'Seite' ] );
callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiDelete', [ 'key' => 'side' ] );
check( 'a created menu has the name it was given, and the delete of a menu takes its name away and no other', $namesInFile() === [ 'primary' => 'Kopf' ] );

$before = $configNow();
[ $status ] = ninoCall( $appData, [ \Nino\Modules\Navigation\Admin::class, 'apiSave' ], [ 'originalKey' => 'primary', 'key' => 'primary', 'name' => 'Fremd' ], null, 403 );
check( 'a request the CSRF check has refused writes no name', $status === 403 && $configNow() === $before );
\Nino\Auth::logoutUser( $appData );
ninoUser( $appData, 'routes-only@example.com', [ '/_admin/routes/manage' ] );
[ $status ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'primary', 'key' => 'primary', 'name' => 'Fremd' ] );
check( '...nor does an account without the right to manage the navigations', $status === 403 && $namesInFile() === [ 'primary' => 'Kopf' ] );
\Nino\Auth::logoutUser( $appData );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

$configArray = static fn(): array => \Nino\Filesystem::getFileContent( $appData, '/config.php', [] );
$setNames = static function( mixed $names ) use ( &$appData ): void {
	\Nino\Filesystem::mutate( $appData, '/config.php', function( array $config ) use ( $names ): array {
		if( $names === null )
			unset( $config['/nino/html/navnames'] );
		else
			$config['/nino/html/navnames'] = $names;
		return $config;
	} );
	$names === null ? ( function() use ( &$appData ) { unset( $appData['/nino/html/navnames'] ); } )() : ( $appData['/nino/html/navnames'] = $names );
};

// Saving a name leaves the rest of config.php as it is: the routes keep their memberships and their order
$setNames( null );
$kept = $configArray();
[ $status ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'primary', 'key' => 'primary', 'name' => 'Nur der Name' ] );
$after = $configArray();
$named = $after['/nino/html/navnames'] ?? null;
unset( $after['/nino/html/navnames'] );
check( 'a save of the name alone changes nothing in config.php but the names', $status === 200 && $named === [ 'primary' => 'Nur der Name' ] && $after === $kept );

// What somebody wrote by hand into the names - a number, a list, a name for a key nobody has - stays when another menu is saved
$foreign = [ 'footer' => 42, 'legal' => [ 'x' ], 'ghost' => 'Geist' ];
$setNames( $foreign );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'primary', 'key' => 'primary', 'name' => 'Kopf' ] );
check( 'an entry of the names that is no name, or is for a key no menu has, is kept when another menu is saved, and read as no name', $status === 200 && $configArray()['/nino/html/navnames'] === $foreign + [ 'primary' => 'Kopf' ]
	&& $nameOf( $body, 'footer' ) === '' && $nameOf( $body, 'primary' ) === 'Kopf' );
[ $status ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'primary', 'key' => 'primary', 'name' => '' ] );
check( '...and an empty name takes away its own entry and no other', $status === 200 && $configArray()['/nino/html/navnames'] === $foreign );

// A key that is no list at all is left as it is, and a name is refused for it
$setNames( 'Hauptmenü' );
$before = $configNow();
[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'primary', 'key' => 'primary', 'name' => 'Kopf' ] );
check( 'names that are no list in config.php are not written over: a name is refused with a code at the field, and nothing is written', $status === 409 && ( $body['code'] ?? '' ) === 'navs_names_unusable' && ( $body['field'] ?? '' ) === 'name' && $configNow() === $before );
[ $status ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'primary', 'key' => 'primary', 'name' => '', 'entries' => [ '/' ] ] );
check( '...a save with no name goes through and leaves the key as it was', $status === 200 && $configArray()['/nino/html/navnames'] === 'Hauptmenü' );
$setNames( null );

// A name of blanks of any kind - a no-break space too - is no name, and blanks at its ends are none of it
[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'primary', 'key' => 'primary', 'name' => "\u{00A0}\u{2003} " ] );
check( 'a name of no-break spaces alone is no name', $status === 200 && $nameOf( $body, 'primary' ) === '' && $namesInFile() === null );
[ , $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'primary', 'key' => 'primary', 'name' => "\u{00A0}Kopf\u{00A0}" ] );
check( '...and no-break spaces around a name are cut off it', $nameOf( $body, 'primary' ) === 'Kopf' );

// A tick for a navigation that is not there is refused by the page action, and nothing is written; with the module off the form has no ticks
$appData['/nino/modules'][] = '\\Nino\\Modules\\Navigation';
$beforeRoutes = $configArray()['/nino/http/routes'];
[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [
	'originalUri' => '/home', 'uri' => '/home', 'httpUris' => [ '' => '/' ], 'template' => 'page-home', 'navs' => [ 'primary', 'ghost' ], 'text' => $pageText('Home'),
] );
check( 'a page saved with a tick for a navigation that is gone is refused with a code at the field "navs", and nothing is written', $status === 400 && ( $body['code'] ?? '' ) === 'routes_unknown_nav' && ( $body['field'] ?? '' ) === 'navs' && ( $body['params'] ?? [] ) === [ 'ghost' ]
	&& $configArray()['/nino/http/routes'] === $beforeRoutes );
// A form of a page that was read before a menu it is in was renamed is a conflict, and not the refusal of a tick for a menu that is gone
file_put_contents( $sandbox. '/private/templates/page-nav.tpl', '<h1>Nav</h1>' );
[ $status ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [ 'originalUri' => '', 'uri' => '/nav-probe', 'httpUris' => [ '' => '/nav-probe' ], 'template' => 'page-nav', 'navs' => [ 'primary' ], 'text' => $pageText('Nav') ] );
[ , $navListed ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiList' );
$navStamp = array_column( $navListed['pages'], 'stamp', 'uri' )['/nav-probe'] ?? '';
callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'primary', 'key' => 'prime' ] );
$navForm = [ 'originalUri' => '/nav-probe', 'uri' => '/nav-probe', 'httpUris' => [ '' => '/nav-probe' ], 'template' => 'page-nav', 'navs' => [ 'primary' ], 'text' => $pageText('Nav') ];
[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', $navForm + [ 'stamp' => $navStamp ] );
check( 'a stale form that ticks a menu that was renamed is 409 routes_conflict, where a form with no stamp is refused for the tick', $status === 409 && ( $body['code'] ?? '' ) === 'routes_conflict'
	&& ( callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', $navForm )[1]['code'] ?? '' ) === 'routes_unknown_nav' );
// ...also where the same form gives the page another Element-URI: the page the stamp is of is the one it was read as, whatever it is called after the save
[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [ 'uri' => '/nav-probe-two' ] + $navForm + [ 'stamp' => $navStamp ] );
check( 'a stale form that ticks a menu that was renamed and renames the page too is 409 routes_conflict, for the page it was read as', $status === 409 && ( $body['code'] ?? '' ) === 'routes_conflict' && ( $body['params'] ?? [] ) === [ '/nav-probe' ] );
[ , $navListed ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiList' );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [ 'uri' => '/nav-probe-two' ] + $navForm + [ 'stamp' => array_column( $navListed['pages'], 'stamp', 'uri' )['/nav-probe'] ?? '' ] );
check( '...and one that is not stale is refused for the tick, as before', $status === 400 && ( $body['code'] ?? '' ) === 'routes_unknown_nav' );
callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'originalKey' => 'prime', 'key' => 'primary' ] );
callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiDelete', [ 'uri' => '/nav-probe' ] );
unlink( $sandbox. '/private/templates/page-nav.tpl' );
array_pop( $appData['/nino/modules'] );

unset( $appData['/nino/html/navnames'] );
callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiDelete', [ 'key' => 'primary' ] );

echo "\n";

/*	The hook the shortcode's lines pass through before they are drawn. Three
	pages in 'main', none in 'side'; every registration is taken away again by
	its name, so that nothing after this block is called by it	*/
echo "Navigation - /nino/navigation/lines\n";

$appData['/nino/http/routes'] = [
	'GET://alpha' => [ 'uri' => '/alpha', 'body' => '', 'navs' => [ 'main' => 3 ] ],
	'GET://beta' 	=> [ 'uri' => '/beta', 'body' => '', 'navs' => [ 'main' => 1 ] ],
	'GET://gamma' => [ 'uri' => '/gamma', 'body' => '', 'navs' => [ 'main' => 2 ] ],
];
\Nino\Html::addFills( $appData, [ '/_nino/webpage/alpha/name' => 'Alpha', '/_nino/webpage/beta/name' => 'Beta', '/_nino/webpage/gamma/name' => 'Gamma' ], 'de_DE' );
\Nino\Locales::setCurrentLocale( $appData, 'de_DE' );
$appData['/nino/dir'] = '';

$hook = '/nino/navigation/lines';
ninoWarnings();
check( 'nothing answers the hook before the block registers', \Nino\Callbacks::registered( $appData, $hook ) === [] );

$plainLines	= \Nino\Modules\Navigation::routeLines( $appData, 'main' );
$plainHtml	= \Nino\Modules\Navigation::doShortcode( $appData, [ 'nav' => 'main', 'content' => '/hand:Hand' ] );
check( 'without a callback the lines are the three pages in menu order', $plainLines === [ '/beta:Beta', '/gamma:Gamma', '/alpha:Alpha' ] );

$seen = [];
\Nino\Callbacks::registerCallback( $appData, $hook, static function( array &$appData, mixed &$args ) use ( &$seen ): void {
	$seen[] = $args;
} );
$watchedLines = \Nino\Modules\Navigation::routeLines( $appData, 'main' );
\Nino\Callbacks::removeCallbacks( $appData, $hook );
check( 'the hook fires once per call, with the key of the menu and its lines in menu order', $seen === [ [ 'nav' => 'main', 'lines' => [ '/beta:Beta', '/gamma:Gamma', '/alpha:Alpha' ] ] ] );
check( '...and a callback that does nothing leaves the lines as they are', $watchedLines === $plainLines );

$seen = [];
\Nino\Callbacks::registerCallback( $appData, $hook, static function( array &$appData, mixed &$args ) use ( &$seen ): void {
	$seen[] = $args;
} );
$watchedHtml	= \Nino\Modules\Navigation::doShortcode( $appData, [ 'nav' => 'main', 'content' => '/hand:Hand' ] );
$emptyLines		= \Nino\Modules\Navigation::routeLines( $appData, 'side' );
\Nino\Callbacks::removeCallbacks( $appData, $hook );
check( '...and the rendered shortcode is byte for byte the one without it', $watchedHtml === $plainHtml );
check( 'the hand-written lines of the shortcode are not in the argument', count( $seen ) === 2 && $seen[0]['lines'] === $plainLines && str_contains( $watchedHtml, '>Hand<' ) === true );
check( 'a menu without lines fires it with an empty list', $seen[1] === [ 'nav' => 'side', 'lines' => [] ] && $emptyLines === [] );

\Nino\Callbacks::registerCallback( $appData, $hook, static function( array &$appData, mixed &$args ): void {
	$args['lines'] = array_values( array_filter( $args['lines'], static fn( string $line ): bool => str_starts_with( $line, '/beta:' ) === false ) );
} );
$removedLines = \Nino\Modules\Navigation::routeLines( $appData, 'main' );
$removedHtml	= \Nino\Modules\Navigation::doShortcode( $appData, [ 'nav' => 'main', 'content' => '/hand:Hand' ] );
\Nino\Callbacks::removeCallbacks( $appData, $hook );
check( 'a callback that takes a line away takes it out of the result', $removedLines === [ '/gamma:Gamma', '/alpha:Alpha' ] );
check( '...and out of the menu the shortcode draws, which keeps the others and the hand-written line', str_contains( $removedHtml, '>Beta<' ) === false
	&& str_contains( $removedHtml, '>Alpha<' ) === true && str_contains( $removedHtml, '>Gamma<' ) === true && str_contains( $removedHtml, '>Hand<' ) === true );

\Nino\Callbacks::registerCallback( $appData, $hook, static function( array &$appData, mixed &$args ): void {
	$args['lines'][] = '/delta:Delta';
} );
$addedLines = \Nino\Modules\Navigation::routeLines( $appData, 'main' );
$addedHtml	= \Nino\Modules\Navigation::doShortcode( $appData, [ 'nav' => 'main' ] );
\Nino\Callbacks::removeCallbacks( $appData, $hook );
check( 'a callback that appends a line brings it into the result, last', $addedLines === [ '/beta:Beta', '/gamma:Gamma', '/alpha:Alpha', '/delta:Delta' ] );
check( '...and into the menu the shortcode draws', str_contains( $addedHtml, '>Delta<' ) === true );

\Nino\Callbacks::registerCallback( $appData, $hook, static function( array &$appData, mixed &$args ): array {
	return [ 'nav' => $args['nav'], 'lines' => [ '/gamma:Gamma', '/alpha:Alpha' ] ];
} );
$returnedLines = \Nino\Modules\Navigation::routeLines( $appData, 'main' );
\Nino\Callbacks::removeCallbacks( $appData, $hook );
check( 'an array a callback returns takes the place of the argument', $returnedLines === [ '/gamma:Gamma', '/alpha:Alpha' ] );

foreach( [ 'a string' => 'x', 'null' => null, 'an integer' => 5, 'an array of arrays' => [ 'other' => [ '/alpha:Alpha' ] ] ] as $what => $value ) {
	\Nino\Callbacks::registerCallback( $appData, $hook, static function( array &$appData, mixed &$args ) use ( $value ): void {
		$args['lines'] = $value;
	} );
	$brokenLines	= \Nino\Modules\Navigation::routeLines( $appData, 'main' );
	$brokenHtml		= \Nino\Modules\Navigation::doShortcode( $appData, [ 'nav' => 'main' ] );
	\Nino\Callbacks::removeCallbacks( $appData, $hook );
	check( 'a callback that sets lines to '. $what. ' ends in no lines, and a shortcode that draws nothing', $brokenLines === [] && $brokenHtml === '' );
}

\Nino\Callbacks::registerCallback( $appData, $hook, static function( array &$appData, mixed &$args ): void {
	unset( $args['lines'] );
} );
$unsetLines = \Nino\Modules\Navigation::routeLines( $appData, 'main' );
\Nino\Callbacks::removeCallbacks( $appData, $hook );
check( 'a callback that removes lines ends in no lines', $unsetLines === [] );

\Nino\Callbacks::registerCallback( $appData, $hook, static function( array &$appData, mixed &$args ): string {
	return 'not an argument';
} );
$stringLines = \Nino\Modules\Navigation::routeLines( $appData, 'main' );
\Nino\Callbacks::removeCallbacks( $appData, $hook );
check( 'a callback that replaces the argument by a string ends in no lines', $stringLines === [] );

\Nino\Callbacks::registerCallback( $appData, $hook, static function( array &$appData, mixed &$args ): void {
	$args['lines'] = [ 7 => '/alpha:Alpha', 'k' => [ '/beta:Beta' ], 9 => null, 10 => 3, 11 => '/gamma:Gamma', 12 => false ];
} );
$mixedLines = \Nino\Modules\Navigation::routeLines( $appData, 'main' );
\Nino\Callbacks::removeCallbacks( $appData, $hook );
check( 'what is no string in lines falls away and the rest is numbered from zero', $mixedLines === [ '/alpha:Alpha', '/gamma:Gamma' ] && array_is_list( $mixedLines ) === true );

/*	What a callback leaves in the lines is drawn as text. The page is rendered
	the way a visitor's is, so a '<' that became an element or a fill that was
	filled shows	*/
\Nino\Html::addFills( $appData, [ '/template/common/probe/word' => 'FILLED' ], 'de_DE' );
\Nino\Modules\Navigation::init( $appData );
$hostile = [ 'with a colon' => '/x:T<i>y</i> [[/template/common/probe/word]] [navigation nav="side"]', 'without a colon' => 'NOCOLON<i>y</i> [[/template/common/probe/word]] [navigation nav="side"]' ];

foreach( $hostile as $what => $line ) {
	\Nino\Callbacks::registerCallback( $appData, $hook, static function( array &$appData, mixed &$args ) use ( $line ): void {
		$args['lines'][] = $line;
	} );
	$hostileHtml = \Nino\Html::renderHtml( $appData, '[navigation nav="main"][/navigation]' );
	\Nino\Callbacks::removeCallbacks( $appData, $hook );
	check( 'a line from a callback '. $what. ' is text: no element, no filled fill, no shortcode run', str_contains( $hostileHtml, '&lt;i&gt;y&lt;/i&gt;' ) === true
		&& str_contains( $hostileHtml, '<i>' ) === false && str_contains( $hostileHtml, 'FILLED' ) === false && str_contains( $hostileHtml, '&#91;navigation' ) === true );
}

check( 'the block raised no warning', ninoWarnings() === [] );
check( 'the registrations are gone again', \Nino\Callbacks::registered( $appData, $hook ) === [] );
$appData['/nino/http/routes'] = $persistedRoutes;
unset( $appData['/nino/dir'] );

echo "\n";

\Nino\Auth::logoutUser( $appData );
[ $status ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiList' );
check( 'Navigations actions require an authed _admin session too', $status === 401 );
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

echo "\n";

// A project the setup wizard made: its starter pages have their address in global.php alone and no key of it in a language file, and a route in the shape
// the wizard writes. A save of such a page that changes nothing writes nothing, one status writes config.php, one name writes one language's file - and the site reads what it read
require_once dirname( __DIR__ ). '/_admin/install/Install.php';
echo "A project made by the setup wizard\n";
$wizard = ninoSandbox( 'admin-pages-wizard' );
$wizardDir = ninoSandboxDir( $wizard );
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
foreach( [ '/private/templates', '/public/images', '/private/text', '/private/assets' ] as $wizardPath )
	mkdir( $wizardDir. $wizardPath, 0777, true );
$wizard['/nino/html/navs'] = \Nino\AppData::DEFAULTS['/nino/html/navs'];
\Nino\Filesystem::putFileContent( $wizard, '/config.php', [ '/nino/locales/native' => 'de_DE', '/nino/locales/available' => [ 'de_DE', 'en_US' ], '/nino/modules' => [], '/nino/html/assets' => [], '/nino/http/routes' => [], '/nino/error/log' => false ] );
[ $status ] = ninoCall( $wizard, [ \Nino\Install\Setup::class, 'apiApply' ], [ 'locales' => [ 'de_DE', 'en_US' ], 'native' => 'de_DE', 'modules' => [] ] );
check( 'the wizard\'s own setup and starter pages are applied', $status === 200 && \Nino\Install\StarterPages::apply( $wizard, false ) === true );
ninoUser( $wizard, 'wizard@example.com' );
// The sign-in is written with the first request after it: that request is made here, so that what follows compares the saves alone
ninoCall( $wizard, [ \Nino\Modules\Routes\Admin::class, 'apiList' ] );
$wizardTree = static function() use ( $wizardDir ): array {
	$files = [];
	clearstatcache();
	foreach( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $wizardDir, FilesystemIterator::SKIP_DOTS ) ) as $file )
		if( $file->isFile() === true && str_contains( (string) $file, '/.locks/' ) === false && str_contains( (string) $file, '/.logs/' ) === false )
			$files[ substr( (string) $file, strlen( $wizardDir. '/private/' ) ) ] = [ md5_file( (string) $file ), fileinode( (string) $file ), filemtime( (string) $file ) ];
	ksort( $files );
	return $files;
};
$wizardAged = static function() use ( $wizardDir ): void {
	foreach( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $wizardDir, FilesystemIterator::SKIP_DOTS ) ) as $file )
		if( $file->isFile() === true )
			touch( (string) $file, 1000000000 );
};
$wizardPage = static function( string $uri ) use ( &$wizard ): array {
	unset( $wizard['./nino/filesystem/cache'] );
	[ , $listed ] = ninoCall( $wizard, [ \Nino\Modules\Routes\Admin::class, 'apiList' ] );
	$page = array_column( $listed['pages'], null, 'uri' )[$uri];
	return [ 'uri' => $uri, 'originalUri' => $uri, 'httpUris' => $page['httpUris'], 'template' => $page['template'], 'text' => $page['text'], 'navs' => $page['navs'], 'statusCode' => $page['statusCode'], 'stamp' => $page['stamp'] ];
};
$wizardSave = static function( array $form ) use ( &$wizard ): array {
	unset( $wizard['./nino/filesystem/cache'] );
	return ninoCall( $wizard, [ \Nino\Modules\Routes\Admin::class, 'apiSave' ], $form );
};
$wizardFills = static function() use ( &$wizard ): array {
	unset( $wizard['./nino/filesystem/cache'], $wizard['./nino/html/filecache'], $wizard['./nino/locales/text'] );
	$read = [];
	foreach( [ 'de_DE', 'en_US' ] as $wizardLocale ) {
		$wizard['./nino/locales/current'] = $wizardLocale;
		unset( $wizard['./nino/html/filecache'] );
		foreach( [ '/home', '/contact', '/404' ] as $wizardUri )
			$read[$wizardLocale. $wizardUri] = \Nino\Html::renderTextfill( $wizard, '/_nino/webpage'. $wizardUri. '/uri' );
	}
	$wizard['./nino/locales/current'] = 'de_DE';
	return $read;
};
$wizardRead = $wizardFills();
check( 'the starter pages have their address as the reader gives it: "/" for the home page, "/contact", "/404", in both languages', $wizardRead === [ 'de_DE/home' => '/', 'de_DE/contact' => '/contact', 'de_DE/404' => '/404', 'en_US/home' => '/', 'en_US/contact' => '/contact', 'en_US/404' => '/404' ]
	&& isset( \Nino\Filesystem::getFileContent( $wizard, '/text/de_DE.php', [] )['[[/_nino/webpage/contact/uri]]'] ) === false && ( \Nino\Filesystem::getFileContent( $wizard, '/text/global.php', [] )['[[/_nino/webpage/contact/uri]]'] ?? '' ) === '/contact' );
foreach( [ '/home', '/contact', '/404' ] as $wizardUri ) {
	$wizardAged();
	$held = $wizardTree();
	[ $status ] = $wizardSave( $wizardPage( $wizardUri ) );
	check( 'a save of the starter page '. $wizardUri. ' that changes nothing is 200 and writes no file - not a byte, not a mtime, not an inode', $status === 200 && $writeDiff( $held, $wizardTree() ) === [ [], [], [] ] );
}
$wizardAged();
$held = $wizardTree();
[ $status ] = $wizardSave( [ 'statusCode' => 203 ] + $wizardPage( '/contact' ) );
check( 'a status of the starter page is config.php alone', $status === 200 && $writeDiff( $held, $wizardTree() ) === [ [ 'config.php' ], [], [] ] );
$wizardAged();
$held = $wizardTree();
$wizardForm = $wizardPage( '/contact' );
$wizardForm['text']['en_US']['name'] = 'Get in touch';
[ $status ] = $wizardSave( $wizardForm );
check( 'a name in one language of the starter page is the file of that language alone', $status === 200 && $writeDiff( $held, $wizardTree() ) === [ [ 'text/en_US.php' ], [], [] ] );
check( '...and the site reads the same addresses as before: no language file has a key that global.php did not give', $wizardFills() === $wizardRead && isset( \Nino\Filesystem::getFileContent( $wizard, '/text/en_US.php', [] )['[[/_nino/webpage/contact/uri]]'] ) === false );
$wizardForm = $wizardPage( '/contact' );
$wizardForm['httpUris'] = [ '' => '/kontakt' ];
$wizardSave( $wizardForm );
$wizardChanged = $wizardFills();
check( 'a new address for every language is the one global.php says, and the reader gives it in both languages', $wizardChanged['de_DE/contact'] === '/kontakt' && $wizardChanged['en_US/contact'] === '/kontakt' );
$wizardForm = $wizardPage( '/contact' );
$wizardForm['httpUris'] = [ 'de_DE' => '/kontakt', 'en_US' => '/contact-us' ];
$wizardSave( $wizardForm );
$wizardChanged = $wizardFills();
check( 'an address for each language is in the file of each, and the reader gives each its own', $wizardChanged['de_DE/contact'] === '/kontakt' && $wizardChanged['en_US/contact'] === '/contact-us' );
// A language that has no address of its own where another language's file has one gets that one from the reader, not global.php's: such a file is given its key
\Nino\Filesystem::mutate( $wizard, '/text/en_US.php', static function( array $content ): array { unset( $content['[[/_nino/webpage/contact/uri]]'] ); return $content; } );
\Nino\Filesystem::mutate( $wizard, '/text/global.php', static function( array $content ): array { unset( $content['[[/_nino/webpage/contact/uri]]'] ); return $content; } );
$wizardForm = $wizardPage( '/contact' );
$wizardForm['httpUris'] = [ 'de_DE' => '/kontakt', '' => '/contact' ];
$wizardSave( $wizardForm );
$wizardChanged = $wizardFills();
check( 'one language with an address of its own and the other with the shared one: the file of the shared one is given its key, since the reader would take the other language\'s', $wizardChanged['en_US/contact'] === '/contact' && $wizardChanged['de_DE/contact'] === '/kontakt'
	&& ( \Nino\Filesystem::getFileContent( $wizard, '/text/en_US.php', [] )['[[/_nino/webpage/contact/uri]]'] ?? '' ) === '/contact' );

// A route somebody wrote by hand in another but valid shape: a save that changes nothing leaves config.php as it is; one that changes something may write it in the shape of the writer
$handRoute = static function( string $key, array $route ) use ( &$wizard ): void {
	\Nino\Filesystem::mutate( $wizard, '/config.php', static function( array $config ) use ( $key, $route ): array {
		$config['/nino/http/routes'][$key] = $route;
		return $config;
	} );
	unset( $wizard['./nino/filesystem/cache'] );
};
foreach( [
	'keys in another order' 														=> [ 'GET://404', [ 'body' => '[template /templates/page-404]', 'statusCode' => 404, 'uri' => '/404' ] ],
	'a status that is 200 written out' 									=> [ 'GET://', [ 'uri' => '/home', 'body' => '[template /templates/page-home]', 'statusCode' => 200 ] ],
	'a status as a string' 															=> [ 'GET://404', [ 'uri' => '/404', 'body' => '[template /templates/page-404]', 'statusCode' => '404' ] ],
	'status and header before the body' 								=> [ 'GET://404', [ 'uri' => '/404', 'statusCode' => 404, 'header' => [ 'X-A' => 'b' ], 'body' => '[template /templates/page-404]' ] ],
] as $handLabel => [ $handKey, $handShape ] ) {
	$handRoute( $handKey, $handShape );
	$wizardAged();
	$held = $wizardTree();
	$handBytes = file_get_contents( $wizardDir. '/private/config.php' );
	[ $status ] = $wizardSave( $wizardPage( $handShape['uri'] ) );
	check( 'a route with '. $handLabel. ': a save that changes nothing writes no file, and config.php is as it was', $status === 200 && $writeDiff( $held, $wizardTree() ) === [ [], [], [] ] && file_get_contents( $wizardDir. '/private/config.php' ) === $handBytes );
	// back to the shape of the writer, for the next
	$handRoute( $handKey, $handKey === 'GET://404' ? [ 'uri' => '/404', 'body' => '[template /templates/page-404]', 'statusCode' => 404 ] : [ 'uri' => '/home', 'body' => '[template /templates/page-home]' ] );
}
$handRoute( 'GET://404', [ 'body' => '[template /templates/page-404]', 'statusCode' => '404', 'uri' => '/404' ] );
$handForm404 = $wizardPage( '/404' );
$wizardAged();
$held = $wizardTree();
[ $status ] = $wizardSave( [ 'text' => array_replace_recursive( $handForm404['text'], [ 'de_DE' => [ 'name' => 'Nicht da' ] ] ) ] + $handForm404 );
check( 'a hand-written route and one text changed: the file of that language alone is written, the route stays as it stands', $status === 200 && $writeDiff( $held, $wizardTree() ) === [ [ 'text/de_DE.php' ], [], [] ] );
[ $status ] = $wizardSave( [ 'template' => 'page-contact' ] + $wizardPage( '/404' ) );
check( 'one thing of the route changed - the template - writes config.php, and the route is then the writer\'s: its status an integer', $status === 200 && ( \Nino\Filesystem::getFileContent( $wizard, '/config.php', [] )['/nino/http/routes']['GET://404']['statusCode'] ?? null ) === 404 );
\Nino\Filesystem::removeDir( $wizardDir );

// More of the same, each on a project of its own: what the reader gives every language where a language file holds the address key alone, where a file of a language the site does
// does not serve has a value of its own, where somebody put a number there, and a priority in a menu written as a string
$wzMake = static function() use ( $writeDiff ): array {
	$app = ninoSandbox( 'admin-pages-wizard-more' );
	$dir = ninoSandboxDir( $app );
	foreach( [ '/private/templates', '/public/images', '/private/text', '/private/assets' ] as $wzPath )
		mkdir( $dir. $wzPath, 0777, true );
	$app['/nino/html/navs'] = \Nino\AppData::DEFAULTS['/nino/html/navs'];
	\Nino\Filesystem::putFileContent( $app, '/config.php', [ '/nino/locales/native' => 'de_DE', '/nino/locales/available' => [ 'de_DE', 'en_US' ], '/nino/modules' => [], '/nino/html/assets' => [], '/nino/http/routes' => [], '/nino/error/log' => false ] );
	ninoCall( $app, [ \Nino\Install\Setup::class, 'apiApply' ], [ 'locales' => [ 'de_DE', 'en_US' ], 'native' => 'de_DE', 'modules' => [] ] );
	\Nino\Install\StarterPages::apply( $app, false );
	ninoUser( $app, 'wizard2@example.com' );
	ninoCall( $app, [ \Nino\Modules\Routes\Admin::class, 'apiList' ] );
	return [ $app, $dir ];
};
$wzPage = static function( array &$app, string $uri ): array {
	unset( $app['./nino/filesystem/cache'] );
	[ , $listed ] = ninoCall( $app, [ \Nino\Modules\Routes\Admin::class, 'apiList' ] );
	$page = array_column( $listed['pages'], null, 'uri' )[$uri];
	return [ 'uri' => $uri, 'originalUri' => $uri, 'httpUris' => $page['httpUris'], 'template' => $page['template'], 'text' => $page['text'], 'navs' => $page['navs'], 'statusCode' => $page['statusCode'], 'stamp' => $page['stamp'] ];
};
$wzSave = static function( array &$app, array $form ): array {
	unset( $app['./nino/filesystem/cache'] );
	return ninoCall( $app, [ \Nino\Modules\Routes\Admin::class, 'apiSave' ], $form );
};
// What each language of the site reads for the address of the page: the fills as the reader makes them
$wzReads = static function( array &$app, string $uri = '/contact' ): array {
	$read = [];
	foreach( \Nino\Locales::getAvailableLocales( $app ) as $wzLocale ) {
		unset( $app['./nino/filesystem/cache'], $app['./nino/html/filecache'], $app['./nino/locales/text'] );
		$read[$wzLocale] = \Nino\Html::getFills( $app, $wzLocale )['[[/_nino/webpage'. $uri. '/uri]]'] ?? null;
	}
	return $read;
};
$wzFile = static fn( array &$app, string $locale ): array => ( static function() use ( &$app, $locale ): array { unset( $app['./nino/filesystem/cache'] ); return \Nino\Filesystem::getFileContent( $app, '/text/'. $locale. '.php', [] ); } )();
$wzKey = '[[/_nino/webpage/contact/uri]]';

// A language file that holds the address key alone: the address changed for every language is read by every language, and the file that held the key holds the new one
[ $wz, $wzDir ] = $wzMake();
\Nino\Filesystem::mutate( $wz, '/text/en_US.php', static function( array $content ) use ( $wzKey ): array { $content[$wzKey] = '/contact'; return $content; } );
$wzForm = $wzPage( $wz, '/contact' );
$wzForm['httpUris'] = [ '' => '/x' ];
[ $status ] = $wzSave( $wz, $wzForm );
check( 'a language file that holds the address alone is given the new address when the address of every language changes: both languages read "/x" and the file that held the key holds it',
	$status === 200 && $wzReads( $wz ) === [ 'de_DE' => '/x', 'en_US' => '/x' ] && ( $wzFile( $wz, 'en_US' )[$wzKey] ?? null ) === '/x' );
\Nino\Filesystem::removeDir( $wzDir );

// A file of a language the site does not serve that has a value of its own for the address: the reader hands it to a language that has none, so the keys are written, and the site reads the address the page has
[ $wz, $wzDir ] = $wzMake();
file_put_contents( $wzDir. '/private/text/fr_FR.php', "<?php return [ '[[/_nino/webpage/contact/uri]]' => '/fr-old' ];" );
unset( $wz['./nino/filesystem/cache'] );
check( 'a text file of a language that is not served has a value of its own for the address: a language with none of its own reads it (the state the wizard and a hand edit make)', $wzReads( $wz ) === [ 'de_DE' => '/fr-old', 'en_US' => '/fr-old' ] );
[ $status ] = $wzSave( $wz, $wzPage( $wz, '/contact' ) );
check( 'a save of that page writes the key into the files of the languages, and the site reads the address of the page - "/contact" - in both', $status === 200 && $wzReads( $wz ) === [ 'de_DE' => '/contact', 'en_US' => '/contact' ]
	&& ( $wzFile( $wz, 'de_DE' )[$wzKey] ?? null ) === '/contact' && ( $wzFile( $wz, 'en_US' )[$wzKey] ?? null ) === '/contact' );
\Nino\Filesystem::removeDir( $wzDir );
// ...and the same where the other file is of a language that is served: it holds its own value, so a language with none is not left to read it
[ $wz, $wzDir ] = $wzMake();
\Nino\Filesystem::mutate( $wz, '/text/en_US.php', static function( array $content ) use ( $wzKey ): array { $content[$wzKey] = '/en-own'; return $content; } );
$wzForm = $wzPage( $wz, '/contact' );
[ $status ] = $wzSave( $wz, $wzForm );
check( 'another served language holds a value of its own: a save of the page that has one address for every language writes the address into the file that had none, so that the site reads it in both', $status === 200 && $wzReads( $wz ) === [ 'de_DE' => '/contact', 'en_US' => '/contact' ] && ( $wzFile( $wz, 'de_DE' )[$wzKey] ?? null ) === '/contact' );
\Nino\Filesystem::removeDir( $wzDir );

// A number somebody put into another file is a text for the reader as well
[ $wz, $wzDir ] = $wzMake();
\Nino\Filesystem::mutate( $wz, '/text/en_US.php', static function( array $content ) use ( $wzKey ): array { $content[$wzKey] = 5; return $content; } );
$wzForm = $wzPage( $wz, '/contact' );
$wzForm['httpUris'] = [ '' => '/kontakt' ];
[ $status ] = $wzSave( $wz, $wzForm );
check( 'a number in the file of another language is a text the reader takes: the file that has none is given the address, and the site reads it in both', $status === 200 && $wzReads( $wz ) === [ 'de_DE' => '/kontakt', 'en_US' => '/kontakt' ] && ( $wzFile( $wz, 'de_DE' )[$wzKey] ?? null ) === '/kontakt' );
\Nino\Filesystem::removeDir( $wzDir );
[ $wz, $wzDir ] = $wzMake();
\Nino\Filesystem::mutate( $wz, '/text/en_US.php', static function( array $content ) use ( $wzKey ): array { $content[$wzKey] = "  \t"; return $content; } );
$wzForm = $wzPage( $wz, '/contact' );
$wzForm['httpUris'] = [ '' => '/kontakt' ];
[ $status ] = $wzSave( $wz, $wzForm );
check( 'blanks in the file of another language are no text for the reader: the file that has none stays without the key where the address is the one of global.php', $status === 200 && $wzReads( $wz ) === [ 'de_DE' => '/kontakt', 'en_US' => '/kontakt' ] && array_key_exists( $wzKey, $wzFile( $wz, 'de_DE' ) ) === false );
\Nino\Filesystem::removeDir( $wzDir );

// A priority in a menu that was written as a string is the priority the writer makes: a save that changes nothing leaves the route, and unticking the menu is a change
[ $wz, $wzDir ] = $wzMake();
$wz['/nino/modules'] = [ '\\Nino\\Modules\\Navigation' ];
$wzMenu = \Nino\Pages::navKeys( $wz )[0];
\Nino\Filesystem::mutate( $wz, '/config.php', static function( array $config ) use ( $wzMenu ): array { $config['/nino/http/routes']['GET://contact']['navs'] = [ $wzMenu => '5' ]; return $config; } );
unset( $wz['./nino/filesystem/cache'] );
$wzBytes = (string) file_get_contents( $wzDir. '/private/config.php' );
$wzForm = $wzPage( $wz, '/contact' );
[ $status ] = $wzSave( $wz, $wzForm );
check( 'a menu with its priority written as a string: a save that changes nothing leaves config.php as it is, bytes and all', $status === 200 && $wzForm['navs'] === [ $wzMenu ] && (string) file_get_contents( $wzDir. '/private/config.php' ) === $wzBytes );
[ $status ] = $wzSave( $wz, [ 'navs' => [] ] + $wzPage( $wz, '/contact' ) );
check( '...and unticking the menu is written', $status === 200 && (string) file_get_contents( $wzDir. '/private/config.php' ) !== $wzBytes && isset( \Nino\Filesystem::getFileContent( $wz, '/config.php', [] )['/nino/http/routes']['GET://contact']['navs'] ) === false );
\Nino\Filesystem::removeDir( $wzDir );

echo "\n";

/*	The search of the workbench: the pages of the Routes list - their names, titles, descriptions and paths in every language, the
	working language first -, by the door of the panel as its list. Asked as the palette asks it	*/
echo "admin/find - pages\n";

$fnApp = ninoSandbox( 'pages-find' );
ninoUser( $fnApp, 'dev@example.com' );
callDev( $fnApp, \Nino\Modules\Language\Admin::class, 'apiSave', [ 'fields' => [ '/nino/locales/available' => [ 'de_DE', 'en_US', 'fr_FR' ], '/nino/locales/native' => 'de_DE' ] ] );
mkdir( ninoSandboxDir( $fnApp ). '/private/templates', 0777, true );
file_put_contents( ninoSandboxDir( $fnApp ). '/private/templates/page-plain.tpl', '<h1>Plain</h1>' );

$fnPage = static function( string $uri, array $paths, array $names, string $description = '' ) use ( &$fnApp ): void {
	$text = [];
	foreach( $names as $locale => $name )
		$text[$locale] = [ 'name' => $name, 'title' => 'Titel '. $name, 'description' => $locale === 'de_DE' ? $description : '' ];
	$made = \Nino\Pages::put( $fnApp, [ 'uri' => $uri, 'httpUris' => $paths, 'template' => 'page-plain', 'navs' => [], 'text' => $text ] );
	check( 'made the page '. $uri, isset( $made['error'] ) === false );
};
$fnPage( '/kontakt', [ 'de_DE' => '/kontakt', 'en_US' => '/contact', 'fr_FR' => '/contactez' ], [ 'de_DE' => 'Kontakt', 'en_US' => 'Contact', 'fr_FR' => 'Contacter' ], 'Schreiben Sie uns kontaktnadel' );
$fnPage( '/team', [ '' => '/team' ], [ 'de_DE' => 'Mannschaft', 'en_US' => 'Quartznadel team', 'fr_FR' => 'Equipe' ] );
$fnPage( '/crew', [ '' => '/crew' ], [ 'de_DE' => 'Quartznadel crew', 'en_US' => 'Crew', 'fr_FR' => 'Equipage' ] );
$fnPage( '/squad', [ '' => '/squad' ], [ 'de_DE' => 'Trupp', 'en_US' => 'Quartznadel squad', 'fr_FR' => 'Troupe' ] );
$fnPage( '/shadow', [ '' => '/shadow-path' ], [ 'de_DE' => 'Schatten', 'en_US' => 'Shadow', 'fr_FR' => 'Ombre' ] );
$fnPage( '/tagpage', [ '' => '/tagpage' ], [ 'de_DE' => 'a < b & "c" [[/x/y/z]] scriptnadel', 'en_US' => 'Tag', 'fr_FR' => 'Tag' ] );
for( $i = 1; $i <= 12; $i++ )
	$fnPage( '/other-'. $i, [ '' => '/other-'. $i ], [ 'de_DE' => 'Fremd '. $i, 'en_US' => 'othernadel '. $i, 'fr_FR' => 'Autre '. $i ] );
for( $i = 1; $i <= 10; $i++ )
	$fnPage( '/many-'. $i, [ '' => '/many-'. $i ], [ 'de_DE' => 'manynadel '. $i, 'en_US' => 'many '. $i, 'fr_FR' => 'many '. $i ] );

// A name that is nowhere is the path; a name in another language only is that name, as the table shows it
\Nino\Filesystem::mutate( $fnApp, '/text/de_DE.php', static function( array $content ): array {
	$content['[[/_nino/webpage/shadow/name]]'] = '';
	$content['[[/_nino/webpage/kontakt/name]]'] = '';
	return $content;
} );
\Nino\Filesystem::mutate( $fnApp, '/text/en_US.php', static function( array $content ): array { $content['[[/_nino/webpage/shadow/name]]'] = ''; return $content; } );
\Nino\Filesystem::mutate( $fnApp, '/text/fr_FR.php', static function( array $content ): array { $content['[[/_nino/webpage/shadow/name]]'] = ''; return $content; } );
unset( $fnApp['./nino/filesystem/cache'], $fnApp['./nino/html/filecache'], $fnApp['./nino/locales/text'] );

$fnFind = static function( array &$app, string $query, string $locale = 'de_DE' ): array {
	[ $status, $body ] = ninoCall( $app, [ \Nino\Admin\Admin::class, 'handlePost' ], [ 'q' => $query, 'locale' => $locale ], 'admin/find' );
	return [ $status, array_column( $body['groups'] ?? [], null, 'screen' ) ];
};
$fnOf = static fn( array $groups ): array => $groups['routes']['hits'] ?? [];

[ , $listed ] = callDev( $fnApp, \Nino\Modules\Routes\Admin::class, 'apiList' );
check( 'the pages of the sandbox are the pages of the list', count( $listed['pages'] ) === 6 + 12 + 10 );

[ , $groups ] = $fnFind( $fnApp, 'mannschaft' );
check( 'a word in the name of a page finds it: the label is the name, the hint the path, the tab the Routes panel, the parts the Element-URI', $fnOf( $groups ) === [ [ 'label' => 'Mannschaft', 'hint' => '/team', 'tab' => 'routes', 'parts' => [ '/team' ], 'locale' => '' ] ] );
[ , $groups ] = $fnFind( $fnApp, 'kontaktnadel' );
check( 'a word in the description of a page finds it', array_column( $fnOf( $groups ), 'parts' ) === [ [ '/kontakt' ] ] );
[ , $groups ] = $fnFind( $fnApp, 'titel mannschaft' );
check( '...as one in its title does, every word being in the page together', array_column( $fnOf( $groups ), 'parts' ) === [ [ '/team' ] ] );
[ , $groups ] = $fnFind( $fnApp, 'contactez' );
check( 'a path of another language finds the page: the path of a language is part of the page whatever the language the search is in', array_column( $fnOf( $groups ), 'parts' ) === [ [ '/kontakt' ] ] && array_column( $fnOf( $groups ), 'locale' ) === [ '' ] );
[ , $groups ] = $fnFind( $fnApp, 'schatten' );
check( 'a page that has no name in the working language nor in any other is called by its path, a page with the name of another language only by that name', array_column( $fnOf( $groups ), 'label' ) === [ '/shadow-path' ]
	&& array_column( $fnOf( $fnFind( $fnApp, 'kontakt' )[1] ), 'label' ) === [ 'Contact' ] );

// The working language first
[ , $groups ] = $fnFind( $fnApp, 'quartznadel' );
check( 'a page found in the working language comes before the ones that only another language says, whatever the order of the routes', array_column( $fnOf( $groups ), 'parts' ) === [ [ '/crew' ], [ '/team' ], [ '/squad' ] ] && array_column( $fnOf( $groups ), 'locale' ) === [ '', 'en_US', 'en_US' ] );
check( '...the label of the others is the name the table shows in the working language', array_column( $fnOf( $groups ), 'label' ) === [ 'Quartznadel crew', 'Mannschaft', 'Trupp' ] );
check( '...and the ones of the working language and then the others make up the most asked for and no more', array_column( \Nino\Modules\Routes\Admin::find( $fnApp, 'quartznadel', 2 ), 'parts' ) === [ [ '/crew' ], [ '/team' ] ] );
[ , $groups ] = $fnFind( $fnApp, 'quartznadel', 'en_US' );
check( '...the working language being the one posted', array_column( $fnOf( $groups ), 'parts' ) === [ [ '/team' ], [ '/squad' ], [ '/crew' ] ] && array_column( $fnOf( $groups ), 'locale' ) === [ '', '', 'de_DE' ] && array_column( $fnOf( $groups ), 'label' ) === [ 'Quartznadel team', 'Quartznadel squad', 'Crew' ] );

// A text is text
[ , $groups ] = $fnFind( $fnApp, 'scriptnadel' );
check( 'a name with a sign of markup, a quote and a reference in it goes out as the characters it is - the reference is not resolved - and the Element-URI is the one part', array_column( $fnOf( $groups ), 'label' ) === [ 'a < b & "c" [[/x/y/z]] scriptnadel' ] && array_column( $fnOf( $groups ), 'parts' ) === [ [ '/tagpage' ] ] && json_encode( $groups ) !== false );

// The most a group shows
[ , $groups ] = $fnFind( $fnApp, 'manynadel' );
check( 'more than eight pages are eight hits and "more"', count( $fnOf( $groups ) ) === \Nino\Admin\Admin::FIND_MOST && ( $groups['routes']['more'] ?? false ) === true );
check( '...and the panel is asked for one more than is shown, and for no more', count( \Nino\Modules\Routes\Admin::find( $fnApp, 'manynadel', 9 ) ) === 9 && count( \Nino\Modules\Routes\Admin::find( $fnApp, 'manynadel', 3 ) ) === 3 );
$fnTime = new ReflectionProperty( \Nino\Admin\Admin::class, '_findDeadline' );
$fnTime->setValue( null, hrtime( true ) - 1 );
check( 'a panel whose time is up gives back what it has found so far - nothing, where it has not begun', \Nino\Modules\Routes\Admin::find( $fnApp, 'manynadel', 9 ) === [] );
$fnTime->setValue( null, null );
check( '...and the same asked within its time finds them', count( \Nino\Modules\Routes\Admin::find( $fnApp, 'manynadel', 9 ) ) === 9 );

// Hits that only another language says are no more than the list shows
[ , $groups ] = $fnFind( $fnApp, 'othernadel' );
check( 'twelve pages that only English names are eight hits with the code of that language and "more"', count( $fnOf( $groups ) ) === \Nino\Admin\Admin::FIND_MOST && ( $groups['routes']['more'] ?? false ) === true && array_unique( array_column( $fnOf( $groups ), 'locale' ) ) === [ 'en_US' ] );
check( '...and the panel gives no more than it is asked for', count( \Nino\Modules\Routes\Admin::find( $fnApp, 'othernadel', 9 ) ) === 9 );

// By the rights of the account: the door of the panel, which the shipped role of an editor does not hold
$fnFinder = static function( array $app, string $mail, array $perms ): array {
	\Nino\Auth::logoutUser( $app );
	ninoUser( $app, $mail, $perms );
	return $app;
};
$fnEditor = $fnFinder( $fnApp, 'editorfind@example.com', \Nino\Modules\Users\Roles::defaults( $fnApp )['editor']['perms'] );
$fnRoutes = $fnFinder( $fnApp, 'routesfind@example.com', [ \Nino\Modules\Routes\Admin::MANAGE_PERM ] );
check( 'an account with the right of the Routes panel gets the group of pages; the shipped role of an editor holds none and gets none', array_keys( $fnFind( $fnRoutes, 'mannschaft' )[1] ) === [ 'routes' ] && in_array( 'routes', array_keys( $fnFind( $fnEditor, 'mannschaft' )[1] ), true ) === false );

// Nothing is written, nothing is logged
$fnFind( $fnApp, 'mannschaft' );
$fnTree = static function( array &$app ): string {
	$hash = [];
	foreach( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( ninoSandboxDir( $app ). '/private', FilesystemIterator::SKIP_DOTS ) ) as $file )
		if( $file->isFile() === true )
			$hash[$file->getPathname()] = md5_file( $file->getPathname() ). filemtime( $file->getPathname() );
	ksort( $hash );
	return md5( (string) json_encode( $hash ) );
};
$fnLogged = count( \Nino\Modules\Logs\Admin::recentLines( $fnApp, 500 ) );
$fnBefore = $fnTree( $fnApp );
$fnFind( $fnApp, 'mannschaft' );
$fnFind( $fnApp, 'manynadel' );
check( 'a search writes nothing: not a file of the project, not a line of the log', $fnTree( $fnApp ) === $fnBefore && count( \Nino\Modules\Logs\Admin::recentLines( $fnApp, 500 ) ) === $fnLogged && $fnLogged > 0 );

echo "\n";

ninoDone( $appData );
