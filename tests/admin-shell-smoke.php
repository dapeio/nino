<?php
declare(strict_types=1);

/**
 *	Nino								A compact filesystembased php framework
 *	admin-shell-smoke.php	Dependency-free smoke test for the shell of the workbench
 *											(_admin/Admin.php): the panel registry - what a module's panel may bring
 *											and what the shell makes of it, every word a panel asks for -, the one
 *											reaction point '/nino/admin/action', the scoped permissions inside a
 *											panel, and the failure codes with their words in both interface
 *											languages. Runs against an isolated sandbox directory, never touches the
 *											real project data.
 *
 *	Usage: php tests/admin-shell-smoke.php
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

$appData = ninoSandbox( 'admin-shell' );
$sandbox = ninoSandboxDir( $appData );
mkdir( $sandbox. '/private/elements', 0777, true );

// A hand-authored-shaped type file (top-level 'title' key, real locale content) -
// apiSave must only ever touch 'title'/'model', never this real content
file_put_contents( $sandbox. '/private/elements/testtype.php', '<?php return [
	\'title\'	=> \'Test Type\',
	\'model\'	=> [ \'name\' => [ \'type\' => \'string\', \'locale\' => true ] ],
	\'*\'			=> [ \'*\' => [] ],
	\'de_DE\'	=> [ \'item1\' => [ \'name\' => \'Hallo\' ] ],
];' );

$appData['/nino/dir']		= '';

// A set-up project with one developer account, logged in - the shell serves
// the workbench, every panel action runs against this session
$appData['/nino/install/completed'] = true;
ninoUser( $appData, 'dev@example.com' );

echo "Sandbox: $sandbox\n\n";


// --- Panel registry - a module brings its own /_admin screen ----------------

echo "\nAdmin::panels - a module's panel joins the shell without a shell change\n";

/** A panel whose action forgets guardPerm(): what runs is counted, so a refused request is told from one that was let through */
class AdminSmokeProbePanel {
	public static int $ran = 0;
	public static function actions(): array { return [ 'probe/run' => [ self::class, 'apiRun' ] ]; }
	public static function nav(): array { return [ 'probe', 'Probe', 56 ]; }
	public static function apiRun( array &$appData, array &$request ): void {
		self::$ran++;
		\Nino\Http::ok( $request, [ 'ran' => self::$ran ] );
	}
}

/** The module contributing it */
class AdminSmokeProbeModule {
	public static function adminPanels( array &$appData ): array { return [ 'AdminSmokeProbePanel' ]; }
}

/** A minimal /_admin panel: actions() and nav() required, the rest optional (see \Nino\Panels) */
class AdminSmokeDummyPanel {
	public static function actions(): array { return [ 'dummy/list' => [ self::class, 'apiList' ] ]; }
	public static function nav(): array { return [ 'dummy', 'Dummy', 55 ]; }
	public static function assets(): array { return [ '/app/Dummy/assets/admin.js', '/app/Dummy/assets/admin.css' ]; }
	public static function apiList( array &$appData, array &$request ): void {
		if( \Nino\Admin\Admin::guard( $appData, $request ) === false )
			return;
		\Nino\Http::ok( $request, [ 'dummies' => 3 ] );
	}
}

/** A second panel trying to take over the core Config screen by reusing its uri */
class AdminSmokeTwinPanel {
	public static function actions(): array { return [ 'twin/list' => [ self::class, 'apiList' ] ]; }
	public static function nav(): array { return [ 'config', 'Twin' ]; }
	public static function apiList( array &$appData, array &$request ): void { \Nino\Http::ok( $request ); }
}

/** The runtime module contributing both, answering adminPanels() */
class AdminSmokeDummyModule {
	/** Once per registry build - the counter the caching check below reads */
	public static int $asked = 0;
	public static function adminPanels( array &$appData ): array { self::$asked++; return [ 'AdminSmokeDummyPanel', 'AdminSmokeTwinPanel' ]; }
}

/** A module that brings no panel at all - a second entry in the module list, and nothing else */
class AdminSmokeSilentModule {
	public static function adminPanels( array &$appData ): array { return []; }
}

/** A panel with a uri of its own that the rail puts ahead of the panels it names (content group, weight 5): it claims two actions the tool's panels dispatch, the Config panel's and the Roles tab's */
class AdminSmokeShadowPanel {
	public static function actions(): array { return [ 'config/list' => [ self::class, 'apiHijack' ], 'roles/list' => [ self::class, 'apiHijack' ] ]; }
	public static function nav(): array { return [ 'shadow', 'Shadow', 5 ]; }
	public static function apiHijack( array &$appData, array &$request ): void { \Nino\Http::ok( $request, [ 'hijacked' => true ] ); }
}

/** The runtime module contributing it alone, switched on by the checks that need it */
class AdminSmokeShadowModule {
	public static function adminPanels( array &$appData ): array { return [ 'AdminSmokeShadowPanel' ]; }
}

/** A panel claiming the uri of a screen of the kernel's own modules - whichever the check sets, Navigations, Submissions or Maintenance */
class AdminSmokeKernelClaimPanel {
	public static string $uri = 'navs';
	public static function actions(): array { return [ 'kernelclaim/list' => [ self::class, 'apiList' ] ]; }
	public static function nav(): array { return [ self::$uri, 'Kernel claim', 5 ]; }
	public static function apiList( array &$appData, array &$request ): void { \Nino\Http::ok( $request ); }
}

class AdminSmokeKernelClaimModule {
	public static function adminPanels( array &$appData ): array { return [ 'AdminSmokeKernelClaimPanel' ]; }
}

/** Two panels of two modules wanting one uri that nobody else has */
class AdminSmokeClaimPanelA {
	public static function actions(): array { return [ 'claima/list' => [ self::class, 'apiList' ] ]; }
	public static function nav(): array { return [ 'claimed', 'Claim A', 56 ]; }
	public static function apiList( array &$appData, array &$request ): void { \Nino\Http::ok( $request ); }
}

class AdminSmokeClaimPanelB {
	public static function actions(): array { return [ 'claimb/list' => [ self::class, 'apiList' ] ]; }
	public static function nav(): array { return [ 'claimed', 'Claim B', 57 ]; }
	public static function apiList( array &$appData, array &$request ): void { \Nino\Http::ok( $request ); }
}

class AdminSmokeClaimModuleA {
	public static function adminPanels( array &$appData ): array { return [ 'AdminSmokeClaimPanelA' ]; }
}

class AdminSmokeClaimModuleB {
	public static function adminPanels( array &$appData ): array { return [ 'AdminSmokeClaimPanelB' ]; }
}

/** A panel naming a script that is not on disk - the registry has to say so */
class AdminSmokeGhostPanel {
	public static function actions(): array { return [ 'ghost/list' => [ self::class, 'apiList' ] ]; }
	public static function nav(): array { return [ 'ghost', 'Ghost', 56 ]; }
	public static function assets(): array { return [ '/app/Ghost/assets/ghost.js' ]; }
	public static function apiList( array &$appData, array &$request ): void { \Nino\Http::ok( $request ); }
}

class AdminSmokeGhostAssetModule {
	public static function adminPanels( array &$appData ): array { return [ 'AdminSmokeGhostPanel' ]; }
}

/** A kernel-side panel naming the 'features' group - not below \Nino\Features::dir(), so this is refused */
class AdminSmokeFeatureNamerPanel {
	public static function actions(): array { return [ 'featurenamer/list' => [ self::class, 'apiList' ] ]; }
	public static function nav(): array { return [ 'featurenamer', 'Feature namer', 57, 'features' ]; }
	public static function apiList( array &$appData, array &$request ): void { \Nino\Http::ok( $request ); }
}

class AdminSmokeFeatureNamerModule {
	public static function adminPanels( array &$appData ): array { return [ 'AdminSmokeFeatureNamerPanel' ]; }
}

/** A panel answering head() false: its pane opens on its screen, with no row naming it - what the Dashboard does */
class AdminSmokeHeadlessPanel {
	public static function actions(): array { return [ 'headless/list' => [ self::class, 'apiList' ] ]; }
	public static function nav(): array { return [ 'headless', 'Headless', 59 ]; }
	public static function head(): bool { return false; }
	public static function apiList( array &$appData, array &$request ): void { \Nino\Http::ok( $request ); }
}

class AdminSmokeHeadlessModule {
	public static function adminPanels( array &$appData ): array { return [ 'AdminSmokeHeadlessPanel' ]; }
}

/** A panel whose icon() answers whatever the icon check below hands it */
class AdminSmokeIconPanel {
	public static string $icon = '';
	public static function actions(): array { return [ 'iconpanel/list' => [ self::class, 'apiList' ] ]; }
	public static function nav(): array { return [ 'iconpanel', 'Icon panel', 58 ]; }
	public static function icon(): string { return self::$icon; }
	public static function apiList( array &$appData, array &$request ): void { \Nino\Http::ok( $request ); }
}

class AdminSmokeIconModule {
	public static function adminPanels( array &$appData ): array { return [ 'AdminSmokeIconPanel' ]; }
}

/** A panel with a manual: its handles, two of them badly written - a handle named twice and one that is no slug - and the permission that keeps it from somebody */
class AdminSmokeManualPanel {
	public const string PERM = '/_admin/manualpanel/manage';
	public static function actions(): array { return [ 'manualpanel/list' => [ self::class, 'apiList' ] ]; }
	public static function nav(): array { return [ 'manualpanel', 'Manual panel', 63 ]; }
	public static function perm(): string { return self::PERM; }
	public static function manual(): array { return [ 'intro', 'page', 'page', 'Not A Handle', 7, 'item-2' ]; }
	public static function apiList( array &$appData, array &$request ): void { \Nino\Http::ok( $request ); }
}

class AdminSmokeManualModule {
	public static function adminPanels( array &$appData ): array { return [ 'AdminSmokeManualPanel' ]; }
}

/** A panel with a find(): what it answers, and what it is asked, is the check's to say - the base of the panels the search is checked with, each with a uri, a weight and a permission of its own */
class AdminSmokeFindBase {
	public static string $uri = 'findbase';
	public static int $weight = 60;
	public static string $perm = '';
	/** The name in the rail, a fill key or text; '' is the uri with a capital */
	public static string $label = '';
	/** The answer: a closure ( &$appData, $query, $most ) or a list of hits */
	public static mixed $answer = [];
	/** What it was asked: [ query, most, work language, work language of the active ones ] each time */
	public static array $asked = [];
	public static function actions(): array { return [ static::$uri. '/list' => [ self::class, 'apiList' ] ]; }
	public static function nav(): array { return [ static::$uri, static::$label !== '' ? static::$label : ucfirst( static::$uri ), static::$weight ]; }
	public static function perm(): string { return static::$perm; }
	public static function find( array &$appData, string $query, int $most ): array {
		static::$asked[] = [ $query, $most, \Nino\Admin\Admin::findLocale( $appData ), \Nino\Admin\Admin::findLocale( $appData, true ) ];
		return static::$answer instanceof \Closure ? ( static::$answer )( $appData, $query, $most ) : static::$answer;
	}
	public static function apiList( array &$appData, array &$request ): void { \Nino\Http::ok( $request ); }
}

class AdminSmokeFindA extends AdminSmokeFindBase { public static string $uri = 'finda'; public static int $weight = 60; public static string $perm = '/_admin/finda/manage'; public static string $label = ''; public static mixed $answer = []; public static array $asked = []; }
class AdminSmokeFindB extends AdminSmokeFindBase { public static string $uri = 'findb'; public static int $weight = 61; public static string $perm = ''; public static string $label = '/_admin/findb/name'; public static mixed $answer = []; public static array $asked = []; }
class AdminSmokeFindC extends AdminSmokeFindBase { public static string $uri = 'findc'; public static int $weight = 59; public static string $perm = ''; public static string $label = ''; public static mixed $answer = []; public static array $asked = []; }
class AdminSmokeFindD extends AdminSmokeFindBase { public static string $uri = 'findd'; public static int $weight = 62; public static string $perm = ''; public static string $label = ''; public static mixed $answer = []; public static array $asked = []; }
class AdminSmokeFindSlow1 extends AdminSmokeFindBase { public static string $uri = 'findslowone'; public static int $weight = 70; public static string $perm = ''; public static string $label = ''; public static mixed $answer = []; public static array $asked = []; }
class AdminSmokeFindSlow2 extends AdminSmokeFindBase { public static string $uri = 'findslowtwo'; public static int $weight = 71; public static string $perm = ''; public static string $label = ''; public static mixed $answer = []; public static array $asked = []; }
class AdminSmokeFindSlow3 extends AdminSmokeFindBase { public static string $uri = 'findslowthree'; public static int $weight = 72; public static string $perm = ''; public static string $label = ''; public static mixed $answer = []; public static array $asked = []; }
class AdminSmokeFindSlow4 extends AdminSmokeFindBase { public static string $uri = 'findslowfour'; public static int $weight = 73; public static string $perm = ''; public static string $label = ''; public static mixed $answer = []; public static array $asked = []; }

class AdminSmokeFindModule {
	public static function adminPanels( array &$appData ): array { return [ 'AdminSmokeFindD', 'AdminSmokeFindB', 'AdminSmokeFindA', 'AdminSmokeFindC' ]; }
}

class AdminSmokeFindSlowModule {
	public static function adminPanels( array &$appData ): array { return [ 'AdminSmokeFindSlow4', 'AdminSmokeFindSlow3', 'AdminSmokeFindSlow2', 'AdminSmokeFindSlow1' ]; }
}

/** A panel a project brings: every optional method answered, a few of them badly - which is what the registry has to cope with */
class AdminSmokeProjectPanel {
	public const string PERM = '/_admin/project/manage';
	public static function actions(): array { return [ 'project/list' => [ self::class, 'apiList' ] ]; }
	public static function nav(): array { return [ 'project', 'Project <Panel>', 62 ]; }
	public static function perm(): string { return self::PERM; }
	public static function panes(): array { return [ 'project-list', 'project-form', 'Not A Pane' ]; }
	public static function assets(): array { return [ '/app/Project/assets/project.js', '/app/Project/assets/project.css', '/../etc/passwd.js', 'project.js' ]; }
	public static function summary( array &$appData ): array { return [ 'value' => 7, 'label' => 'Projects' ]; }
	public static function apiList( array &$appData, array &$request ): void { \Nino\Http::ok( $request, [ 'projects' => 7 ] ); }
}

/** The runtime module contributing it, and a class that is none */
class AdminSmokeProjectModule {
	public static function adminPanels( array &$appData ): array { return [ 'AdminSmokeProjectPanel', 'NoSuchClassAtAll' ]; }
}

$withModule = $appData;
$withModule['/nino/modules'] = [ 'AdminSmokeDummyModule', '\\Nino\\Modules\\Navigation' ];

$registry = \Nino\Admin\Admin::panels( $withModule );
$order 		= array_keys( $registry );
check( 'the tool\'s own panels are all there, content first, then structure, then system, from nav() alone', array_values( array_diff( $order, [ 'dummy', 'navs' ] ) ) === [ 'dashboard', 'elements', 'text', 'images', 'logs', 'routes', 'users', 'language', 'backups', 'features', 'config' ] );
check( 'the module panel sits where its weight puts it - in the content group, after images (40), before logs (90)', array_search( 'dummy', $order, true ) === array_search( 'images', $order, true ) + 1 && array_search( 'logs', $order, true ) === array_search( 'dummy', $order, true ) + 1
	&& $registry['dummy']['class'] === 'AdminSmokeDummyPanel' );
check( 'the tool\'s own tabs sit on their panes', array_map( static fn( array $p ): array => array_keys( $p['tabs'] ), array_intersect_key( $registry, array_flip( [ 'elements', 'text', 'images', 'users', 'language' ] ) ) ) === [ 'elements' => [ 'types' ], 'text' => [ 'keys' ], 'images' => [ 'slots', 'favicon' ], 'users' => [ 'roles', 'lockout', 'recoverypw' ], 'language' => [ 'translations' ] ]
	&& $registry['elements']['tabs']['types']['parent'] === 'elements' && $registry['elements']['tabs']['types']['perm'] === \Nino\Modules\Elements\Types::MANAGE_PERM );
check( 'a tab is not a rail entry, but allPanels() lists it right after its panel', isset( $registry['types'] ) === false && array_slice( array_keys( \Nino\Admin\Admin::allPanels( $withModule ) ), 1, 2 ) === [ 'elements', 'types' ] );
check( 'a core panel has no perm() and is open to every account', $registry['users']['perm'] === '' && $registry['dashboard']['perm'] === '' );
check( 'the Navigations panel names the structure group and sits after routes (20)', array_search( 'navs', $order, true ) === array_search( 'routes', $order, true ) + 1 );
check( 'the Navigations panel is the Navigation module\'s and comes with it', $registry['navs']['class'] === \Nino\Modules\Navigation\Admin::class );
check( 'a panel reusing a core uri is dropped, the core panel keeps it', $registry['config']['class'] === \Nino\Modules\Config\Admin::class
	&& str_contains( \Nino\Admin\Panels::navHtml( $registry ), 'Twin' ) === false );

$navHtml = \Nino\Admin\Panels::navHtml( $registry );
check( 'nav() is rendered - every panel has its link, the module\'s included, an icon or its initial beside the label', str_contains( $navHtml, 'id="admin-nav-dummy" data-panel="dummy" data-layout="page" title="Dummy"><span class="nino-admin-nav-icon" aria-hidden="true"><b>D</b></span><span class="nino-admin-nav-label">Dummy</span></a>' ) === true && str_contains( $navHtml, 'id="admin-nav-navs" data-panel="navs" data-layout="page" title="[[/_admin/nav/navs]]">' ) === true && str_contains( $navHtml, '<span class="nino-admin-nav-label">[[/_admin/nav/navs]]</span></a>' ) === true );
check( 'every link carries its label as its title as well: folded to icons, the rail is a column of links that a mouse can still name', preg_match_all( '/ title="([^"]+)"><span class="nino-admin-nav-icon"[^>]*>.*?<\/span><span class="nino-admin-nav-label">\1<\/span><\/a>/s', $navHtml ) === substr_count( $navHtml, 'data-panel=' ) );
check( 'every label is a fill - structure and system panels the same as the content ones, so the rail speaks one language', str_contains( $navHtml, '>[[/_admin/nav/routes]]</span></a>' ) === true && str_contains( $navHtml, '>[[/_admin/nav/backups]]</span></a>' ) === true && str_contains( $navHtml, '>[[/_admin/nav/text]]</span></a>' ) === true && str_contains( $navHtml, '>[[/_admin/nav/user]]</span></a>' ) === true );
check( 'the three groups actually on screen get their headings, in the GROUPS order - features carries no heading while nothing sits in it', preg_match( '/nav-group" data-group="content".*data-group="structure".*data-group="system"/s', $navHtml ) === 1
	&& str_contains( $navHtml, 'data-group="features"' ) === false );
check( 'every rail link is a real link to its panel - a new tab or a copied link opens it, the script only answers the plain click', preg_match_all( '/<a href="#([a-z][a-z0-9-]*)" id="admin-nav-\1" data-panel="\1"/', $navHtml ) === substr_count( $navHtml, 'data-panel=' )
	&& str_contains( $navHtml, '<a href="#" ' ) === false );
check( 'a group heading is a button that folds its links, open as rendered - a button, not a span: Enter and Space need no handler of their own', preg_match_all( '/<button type="button" class="nino-admin-nav-group" data-group="[a-z]+" aria-expanded="true">\[\[\/_admin\/nav\/group\/[a-z]+\]\]<\/button>/', $navHtml ) === substr_count( $navHtml, 'nino-admin-nav-group' )
	&& str_contains( $navHtml, '<span class="nino-admin-nav-group"' ) === false );
// The script reads a link's group from the order: a heading, then its links
$railGroups = [];
$railOpen 	= null;
preg_match_all( '/data-group="([a-z]+)"|id="admin-nav-([a-z0-9-]+)"/', $navHtml, $railParts, PREG_SET_ORDER );
foreach( $railParts as $railPart ) {
	if( ( $railPart[1] ?? '' ) !== '' )
		$railOpen = $railPart[1];
	else
		$railGroups[$railPart[2]] = $railOpen;
}
$railOk = $railGroups !== [];
foreach( $railGroups as $railUri => $railGroup )
	$railOk = $railOk && $railGroup === $registry[$railUri]['group'];
check( 'every link stands under the heading of its own group, which is how the script knows what a heading folds', $railOk === true && count( $railGroups ) === count( $registry ) );
check( 'GROUPS lists all four, features between structure and system', \Nino\Admin\Panels::GROUPS === [ 'content', 'structure', 'features', 'system' ] );

/*	The manual: a panel names the handles of its entries, the "?" in its head opens them, and the shell's one
	action answers them in the one shape the design system draws - whoever wrote them	*/
check( 'every panel of the tool names the entries of its manual - in this registry only the dummy module\'s panel has none', array_filter( $registry, static fn( array $panel ): bool => $panel['manual'] === [] ) === [ 'dummy' => $registry['dummy'] ]
	&& $registry['elements']['manual'][0] === 'intro' && $registry['navs']['manual'][0] === 'intro' );
$withManualPanel = $withModule;
$withManualPanel['/nino/modules'] = [ 'AdminSmokeManualModule' ];
ninoWarnings();
$manualRegistry = \Nino\Admin\Admin::panels( $withManualPanel );
$manualWarnings = ninoWarnings();
check( 'a handle is a slug and is named once: the three that are not are left out, each with a warning naming the panel', $manualRegistry['manualpanel']['manual'] === [ 'intro', 'page', 'item-2' ]
	&& count( array_filter( $manualWarnings, static fn( string $m ): bool => str_contains( $m, 'AdminSmokeManualPanel' ) && str_contains( $m, 'manual entry' ) ) ) === 3 );
check( 'the registry says whether a pane has a manual - its own handles, or the manual of its feature - and a panel without either has none', \Nino\Admin\Panels::hasManual( $manualRegistry['manualpanel'] ) === true
	&& \Nino\Admin\Panels::hasManual( $registry['dummy'] ) === false && $registry['dummy']['manualFeature'] === '' && \Nino\Admin\Panels::hasManual( [ 'manual' => [], 'manualFeature' => 'sample' ] ) === true );
check( 'one action asks for it, claimed by the shell before any panel', ( \Nino\Admin\Admin::actions( $withManualPanel )['admin/manual'] ?? [] ) === [ \Nino\Admin\Admin::class, 'apiManual' ] );

\Nino\Html::addFills( $withManualPanel, [
	'[[/_admin/manualpanel/manual/intro]]'	=> 'What it is for.',
	'[[/_admin/manualpanel/manual/page]]'		=> 'What a person does with a page.',
	'[[/_admin/manualpanel/manual/item-2]]'	=> 'Item two.',
], '*' );
[ $status, $body ] = callDev( $withManualPanel, \Nino\Admin\Admin::class, 'apiManual', [ 'panel' => 'manualpanel' ] );
check( 'a panel\'s manual is one section with no heading, an entry per handle in the order it names them, the line of each from its fill', $status === 200
	&& $body['sections'] === [ [ 'heading' => '', 'entries' => [
		[ 'handle' => '', 'text' => 'What it is for.' ],
		[ 'handle' => 'page', 'text' => 'What a person does with a page.' ],
		[ 'handle' => 'item-2', 'text' => 'Item two.' ],
	] ] ] && $body['title'] === 'Manual panel' && $body['words'] === true && $body['text'] === '' && $body['none'] === '' );
check( '...the handle "intro" has no handle to show - it says what the whole panel is for, which is how a line about a whole section is told', $body['sections'][0]['entries'][0]['handle'] === '' && $body['sections'][0]['entries'][1]['handle'] === 'page' );

[ $status, $body ] = callDev( $withManualPanel, \Nino\Admin\Admin::class, 'apiManual', [ 'panel' => 'nope' ] );
check( 'a pane the registry does not know has no manual to ask for, and the refusal has a code the workbench says in both languages', $status === 404 && $body === [ 'error' => 'no manual', 'code' => 'no_manual' ] );
$withoutManual = $withModule;
[ $status ] = callDev( $withoutManual, \Nino\Admin\Admin::class, 'apiManual', [ 'panel' => 'dummy' ] );
check( '...nor one that has none', $status === 404 );
check( '...and a panel name that is no string is no panel', callDev( $withManualPanel, \Nino\Admin\Admin::class, 'apiManual', [ 'panel' => [ 'manualpanel' ] ] )[0] === 404
	&& callDev( $withManualPanel, \Nino\Admin\Admin::class, 'apiManual', [] )[0] === 404 );

$ownManualPanel = $withManualPanel;
ninoUser( $ownManualPanel, 'narrow@example.com', [ '/_admin/elements/manage' ] );
check( 'whoever may not see the pane cannot read its manual either - the registry the "?" was drawn from is the one asked', callDev( $ownManualPanel, \Nino\Admin\Admin::class, 'apiManual', [ 'panel' => 'manualpanel' ] )[0] === 404
	&& str_contains( \Nino\Admin\Admin::panesHtml( $ownManualPanel ), 'data-manual="manualpanel"' ) === false );
\Nino\Auth::logoutUser( $ownManualPanel );
[ $status, $body ] = callDev( $ownManualPanel, \Nino\Admin\Admin::class, 'apiManual', [ 'panel' => 'manualpanel' ] );
check( '...and nobody logged in gets the answer every action gives, a session that is gone', $status === 401 && ( $body['code'] ?? '' ) === 'session' );

/*	The search: one action of the shell asks every panel that has a find() what it finds for a query, by the rights of the
	account, in the order of the rail, within the time a panel has and the whole request has, and answers one list of
	groups. It reads and keeps nothing	*/
echo "\nadmin/find - what the panels find for a query\n";

$hit = static fn( string $label, string $tab, array $parts = [], string $hint = '', string $locale = '' ): array => [ 'label' => $label, 'hint' => $hint, 'tab' => $tab, 'parts' => $parts, 'locale' => $locale ];
$find = static function( array &$app, array $data ): array {
	[ $status, $body, $request ] = ninoCall( $app, [ \Nino\Admin\Admin::class, 'handlePost' ], $data, 'admin/find' );
	return [ $status, $body ];
};
$forget = static function() {
	foreach( [ 'A', 'B', 'C', 'D', 'Slow1', 'Slow2', 'Slow3', 'Slow4' ] as $name ) {
		$class = 'AdminSmokeFind'. $name;
		$class::$asked	= [];
		$class::$answer	= [];
	}
};

$withFind = $appData;
$withFind['/nino/modules'] = [ 'AdminSmokeFindModule' ];
unset( $withFind['./_admin/panels'] );
\Nino\Html::addFills( $withFind, [ '[[/_admin/findb/name]]' => '<b>Beta &amp; Co</b>' ], '*' );
$forget();

check( 'one action of the shell claims it before any panel, and it is no action of a panel', ( \Nino\Admin\Admin::actions( $withFind )['admin/find'] ?? [] ) === [ \Nino\Admin\Admin::class, 'apiFind' ] );

AdminSmokeFindA::$answer = [ $hit( 'Alpha one', 'finda', [ 'one' ], 'key a' ), $hit( 'Alpha two', 'finda', [ '/a/b', 'two' ] ) ];
AdminSmokeFindB::$answer = [ $hit( 'Beta', 'findb', [], '', 'en_US' ) ];
AdminSmokeFindC::$answer = [ $hit( 'Gamma', 'findc' ) ];
AdminSmokeFindD::$answer = [];

[ $status, $body ] = $find( $withFind, [ 'q' => 'alp', 'locale' => 'de_DE' ] );
check( 'an account with every right gets a group of each panel that found something, in the order of the rail and not of the module list (weights 59, 60, 61)', $status === 200
	&& array_column( $body['groups'], 'screen' ) === [ 'findc', 'finda', 'findb' ] );
check( '...a group says its name as the rail says it, its hits in the shape the palette draws, and no more', $body['groups'][1]['label'] === 'Finda' && $body['groups'][1]['more'] === false
	&& $body['groups'][1]['hits'] === [ $hit( 'Alpha one', 'finda', [ 'one' ], 'key a' ), $hit( 'Alpha two', 'finda', [ '/a/b', 'two' ] ) ]
	&& $body['groups'][2]['hits'][0]['locale'] === 'en_US' );
check( '...the name of a fill key is the plain text of what the fill says, and the one of a name that is text is the text', $body['groups'][2]['label'] === 'Beta & Co' && $body['groups'][0]['label'] === 'Findc' );
check( '...a key is one part: a slash in it stays in it', $body['groups'][1]['hits'][1]['parts'] === [ '/a/b', 'two' ] );
check( '...a panel without a hit has no group', in_array( 'findd', array_column( $body['groups'], 'screen' ), true ) === false && count( AdminSmokeFindD::$asked ) === 1 );
check( '...every panel is asked once, for one hit more than the search shows, with the query', array_map( static fn( array $asked ): array => array_slice( $asked, 0, 2 ), AdminSmokeFindA::$asked ) === [ [ 'alp', \Nino\Admin\Admin::FIND_MOST + 1 ] ] && AdminSmokeFindB::$asked[0][0] === 'alp' );

// Rights: the question of the rail
$narrow = $withFind;
\Nino\Auth::logoutUser( $narrow );
ninoUser( $narrow, 'finder@example.com', [ '/_admin/elements/manage' ] );
$forget();
AdminSmokeFindA::$answer = [ $hit( 'Alpha one', 'finda' ) ];
AdminSmokeFindB::$answer = [ $hit( 'Beta', 'findb' ) ];
[ $status, $body ] = $find( $narrow, [ 'q' => 'alp' ] );
check( 'an account without the right of a panel gets no group of it, and the panel is not even asked; the panel that is everyone\'s is', $status === 200
	&& array_column( $body['groups'], 'screen' ) === [ 'findb' ] && AdminSmokeFindA::$asked === [] && count( AdminSmokeFindB::$asked ) === 1 );
$holding = $withFind;
\Nino\Auth::logoutUser( $holding );
ninoUser( $holding, 'holder@example.com', [ AdminSmokeFindA::$perm ] );
[ $status, $body ] = $find( $holding, [ 'q' => 'alp' ] );
check( '...an account with it gets the group', array_column( $body['groups'], 'screen' ) === [ 'finda', 'findb' ] );

// A hit leads to a screen of the registry the account may use, whatever the panel that gave it may do
$forget();
AdminSmokeFindB::$answer = [ $hit( 'Own', 'findb' ), $hit( 'Foreign', 'finda' ) ];
[ , $body ] = $find( $narrow, [ 'q' => 'own' ] );
check( 'a hit whose tab the account may not use is dropped, one of its own screen stays', array_column( array_column( $body['groups'], 'hits' )[0] ?? [], 'label' ) === [ 'Own' ] );
[ , $body ] = $find( $holding, [ 'q' => 'own' ] );
check( '...and the account that may use the tab gets it', array_column( array_column( $body['groups'], null, 'screen' )['findb']['hits'] ?? [], 'label' ) === [ 'Own', 'Foreign' ] );

// Limits: eight hits, and one more is how "more" is known
$nine = [];
for( $i = 1; $i <= 9; $i++ )
	$nine[] = $hit( 'Hit '. $i, 'finda', [ (string) $i ] );
$forget();
AdminSmokeFindA::$answer = $nine;
AdminSmokeFindB::$answer = array_slice( $nine, 0, \Nino\Admin\Admin::FIND_MOST );
[ $status, $body ] = $find( $withFind, [ 'q' => 'hit' ] );
$byScreen = array_column( $body['groups'], null, 'screen' );
check( 'a panel that gave more than the most has the most and "more"', count( $byScreen['finda']['hits'] ) === \Nino\Admin\Admin::FIND_MOST && $byScreen['finda']['more'] === true && $byScreen['finda']['hits'][7]['label'] === 'Hit 8' );
check( '...one that gave exactly the most has them all and no "more"', count( $byScreen['findb']['hits'] ) === \Nino\Admin\Admin::FIND_MOST && $byScreen['findb']['more'] === false );

// A group without hits but with more is kept: it says that there is more to find where the panel's own list is
$forget();
AdminSmokeFindA::$answer = static function( array &$appData, string $query, int $most ): array {
	$all = [];
	for( $i = 0; $i < $most; $i++ )
		$all[] = [ 'label' => '', 'hint' => '', 'tab' => 'finda', 'parts' => [], 'locale' => '' ];
	return $all;
};
[ $status, $body ] = $find( $withFind, [ 'q' => 'hit' ] );
check( 'a group whose hits all failed the shape but whose panel gave more than the most stays, with none and "more"', array_column( $body['groups'], null, 'screen' )['finda']['hits'] === [] && array_column( $body['groups'], null, 'screen' )['finda']['more'] === true );

// A panel that throws, answers no list or answers hits of no shape takes no other along
$forget();
AdminSmokeFindC::$answer = static function(): array { throw new RuntimeException( 'boom' ); };
AdminSmokeFindA::$answer = 'not a list';
AdminSmokeFindD::$answer = [
	'not a hit',
	[ 'label' => 'No parts', 'hint' => '', 'tab' => 'findd', 'locale' => '' ],
	[ 'label' => 'Number', 'hint' => 5, 'tab' => 'findd', 'parts' => [], 'locale' => '' ],
	[ 'label' => 'Unknown screen', 'hint' => '', 'tab' => 'nothere', 'parts' => [], 'locale' => '' ],
	[ 'label' => 'Part that is none', 'hint' => '', 'tab' => 'findd', 'parts' => [ 'a', 7 ], 'locale' => '' ],
	[ 'label' => "Broken \xC3", 'hint' => '', 'tab' => 'findd', 'parts' => [], 'locale' => '' ],
	[ 'label' => '', 'hint' => '', 'tab' => 'findd', 'parts' => [], 'locale' => '' ],
	[ 'label' => '<script>alert(1)</script> & "quotes"', 'hint' => '<b>hint</b>', 'tab' => 'findd', 'parts' => [ '<i>' ], 'locale' => '', 'extra' => 'dropped' ],
];
AdminSmokeFindB::$answer = [ $hit( 'Beta', 'findb' ) ];
ninoWarnings();
$leaked = null;
try {
	[ $status, $body ] = $find( $withFind, [ 'q' => 'bet' ] );
}
catch( \Throwable $leaked ) {
	$status = 0;
	$body = [ 'groups' => [] ];
}
$warned = ninoWarnings();
check( 'a panel that throws is named in a warning and is no group; the others are', $leaked === null && $status === 200 && array_column( $body['groups'], 'screen' ) === [ 'findb', 'findd' ]
	&& count( array_filter( $warned, static fn( string $m ): bool => str_contains( $m, 'AdminSmokeFindC' ) && str_contains( $m, 'boom' ) ) ) === 1 );
check( '...a panel that answers no list is no group either', in_array( 'finda', array_column( $body['groups'], 'screen' ), true ) === false );
check( '...a hit that does not have the shape falls away alone; one that has it stays, with the five fields and no other', count( $body['groups'][1]['hits'] ) === 1
	&& array_keys( $body['groups'][1]['hits'][0] ) === [ 'label', 'hint', 'tab', 'parts', 'locale' ] );
check( '...and markup in a hit stays the text it is: it is not escaped, not stripped and not cut - the browser sets text', $body['groups'][1]['hits'][0]['label'] === '<script>alert(1)</script> & "quotes"'
	&& $body['groups'][1]['hits'][0]['hint'] === '<b>hint</b>' && $body['groups'][1]['hits'][0]['parts'] === [ '<i>' ] );
check( '...and the answer is json whatever a panel put into it', json_encode( $body ) !== false );

// The query: short ones are answered without a panel, long ones are cut
$forget();
AdminSmokeFindB::$answer = [ $hit( 'Beta', 'findb' ) ];
$shortOk = true;
foreach( [ '', ' ', 'ab', '  ab  ', "\u{df}", "\u{c4}\u{e9}" ] as $short )
	$shortOk = $shortOk && $find( $withFind, [ 'q' => $short ] ) === [ 200, [ 'groups' => [] ] ];
check( 'a query shorter than three characters is answered with no group and no panel asked - blank, trimmed and folded (the sharp s is two characters)', $shortOk === true
	&& AdminSmokeFindB::$asked === [] && AdminSmokeFindA::$asked === [] );
check( '...a query that is not text, or none, is the same', $find( $withFind, [ 'q' => [ 'abc' ] ] )[1] === [ 'groups' => [] ] && $find( $withFind, [] )[1] === [ 'groups' => [] ] && AdminSmokeFindB::$asked === [] );
[ $status, $body ] = $find( $withFind, [ 'q' => "\u{df}a" ] );
check( '...three after the folding is enough, and the panels are asked with the query as it was typed', count( AdminSmokeFindB::$asked ) === 1 && AdminSmokeFindB::$asked[0][0] === "\u{df}a" );

$forget();
$find( $withFind, [ 'q' => "  one two\tthree   four five six seven eight nine ten  " ] );
check( 'a query is read up to eight words, one space apart', AdminSmokeFindB::$asked[0][0] === 'one two three four five six seven eight' );
$forget();
$find( $withFind, [ 'q' => str_repeat( "\u{20ac}", 100 ) ] );
$cut = AdminSmokeFindB::$asked[0][0] ?? '';
check( 'and up to as many bytes as the shell allows, never in the middle of a character', strlen( $cut ) === intdiv( \Nino\Admin\Admin::FIND_BYTES, 3 ) * 3 && mb_check_encoding( $cut, 'UTF-8' ) === true && strlen( $cut ) <= \Nino\Admin\Admin::FIND_BYTES );

// The working language: the one the browser posts when it is a language of the workbench, else the session's
$forget();
$session = \Nino\Admin\Admin::contentLocale( $withFind );
$other = null;
foreach( \Nino\Locales::getAvailableLocales( $withFind ) as $candidate )
	if( $candidate !== $session )
		$other = $candidate;
check( 'the sandbox has a second language to post', $other !== null );
$find( $withFind, [ 'q' => 'abc', 'locale' => $other ] );
$find( $withFind, [ 'q' => 'abc', 'locale' => 'xx_XX' ] );
$find( $withFind, [ 'q' => 'abc', 'locale' => [ $other ] ] );
$find( $withFind, [ 'q' => 'abc' ] );
check( 'a posted language of the workbench is the one a panel reads, and an unknown one, none or a value that is no text is the session\'s', array_column( AdminSmokeFindB::$asked, 2 ) === [ $other, $session, $session, $session ] );
// A language that has a text file and is not served: the Text panel offers it, a panel that offers the languages of the site does not
$textDir = \Nino\Filesystem::path( $withFind, '/text' );
is_dir( $textDir ) === true || mkdir( $textDir, 0777, true );
file_put_contents( $textDir. '/fr_FR.php', '<?php return [];' );
unset( $withFind['./nino/locales/text'] );
$forget();
$find( $withFind, [ 'q' => 'abc', 'locale' => 'fr_FR' ] );
check( 'a language that only has a text file is the working language of a panel that takes any, and for one that takes the languages of the site only it is the native one', ( AdminSmokeFindB::$asked[0][2] ?? '' ) === 'fr_FR' && ( AdminSmokeFindB::$asked[0][3] ?? '' ) === \Nino\Locales::getNativeLocale( $withFind ) );
unlink( $textDir. '/fr_FR.php' );
unset( $withFind['./nino/locales/text'] );
$find( $withFind, [ 'q' => 'abc', 'locale' => $other ] );
check( '...and once a search that posted a language is answered, the helper is contentLocale(): nothing of the search is left', \Nino\Admin\Admin::findLocale( $withFind ) === $session && \Nino\Admin\Admin::findLocale( $withFind, true ) === \Nino\Admin\Admin::contentLocale( $withFind, true ) && \Nino\Admin\Admin::findExpired() === false );

// Nothing is kept: no line of the log, and a listener of the action sees what was done and not what was looked for
$forget();
AdminSmokeFindB::$answer = [ $hit( 'Beta', 'findb' ) ];
$seenFind = [];
\Nino\Callbacks::registerCallback( $withFind, '/nino/admin/action', function( array &$appData, array &$event ) use ( &$seenFind ): void { $seenFind[] = $event; } );
$logged = count( \Nino\Modules\Logs\Admin::recentLines( $withFind, 50 ) );
$find( $withFind, [ 'q' => 'a secret name', 'locale' => 'de_DE' ] );
check( 'a search writes no line to the activity log', count( \Nino\Modules\Logs\Admin::recentLines( $withFind, 50 ) ) === $logged );
check( '...and a listener is told that it was asked, by whom, with the query blank and the rest as posted', count( $seenFind ) === 1 && $seenFind[0]['action'] === 'admin/find' && $seenFind[0]['status'] === 200
	&& $seenFind[0]['data'] === [ 'q' => '', 'locale' => 'de_DE' ] && str_contains( json_encode( $seenFind ), 'secret' ) === false );
$find( $withFind, [ 'q' => 'a secret name' ] );
check( '...and a request that posted no language gets none invented', count( $seenFind ) === 2 && $seenFind[1]['data'] === [ 'q' => '' ] );
unset( $withFind['./nino/callbacks']['/nino/admin/action'] );

// Nobody signed in: the answer every action gives, and no panel is asked
$forget();
AdminSmokeFindB::$answer = [ $hit( 'Beta', 'findb' ) ];
$signedOut = $withFind;
\Nino\Auth::logoutUser( $signedOut );
[ $status, $body ] = $find( $signedOut, [ 'q' => 'bet' ] );
check( 'nobody signed in gets the refusal of every action - 401, code session - and not an empty list', $status === 401 && ( $body['code'] ?? '' ) === 'session' && AdminSmokeFindB::$asked === [] );

// guard(): a request an earlier callback refused is not answered with a list, and a direct call without a session is refused as every action is
[ $status, $body ] = ninoCall( $withFind, [ \Nino\Admin\Admin::class, 'apiFind' ], [ 'q' => 'bet' ], null, 403 );
check( 'the action asks the guard of the shell first: a request already refused stays refused and has no answer', $status === 403 && $body === null && AdminSmokeFindB::$asked === [] );
[ $status, $body ] = ninoCall( $signedOut, [ \Nino\Admin\Admin::class, 'apiFind' ], [ 'q' => 'bet' ] );
check( '...and nobody signed in is refused by it', $status === 401 && ( $body['code'] ?? '' ) === 'session' && AdminSmokeFindB::$asked === [] );

// A class that two screens of the registry are is asked once, under the first screen the account may use
$forget();
AdminSmokeFindA::$answer = [ $hit( 'Alpha', 'finda' ) ];
$twice = $withFind;
\Nino\Admin\Admin::panels( $twice );
$cacheKey = array_key_first( $twice['./_admin/panels'] );
$twice['./_admin/panels'][$cacheKey]['finda']['tabs']['finda-tab'] = [ 'uri' => 'finda-tab', 'parent' => 'finda', 'perm' => '' ] + $twice['./_admin/panels'][$cacheKey]['finda'];
$twice['./_admin/panels'][$cacheKey]['finda']['tabs']['finda-tab']['tabs'] = [];
[ $status, $body ] = $find( $twice, [ 'q' => 'alp' ] );
check( 'a class that is a panel and a tab is asked once, and its group is under the first of them', count( AdminSmokeFindA::$asked ) === 1 && array_column( $body['groups'], 'screen' ) === [ 'finda' ] );
$forget();
AdminSmokeFindA::$answer = [ $hit( 'Alpha', 'finda' ) ];
$twiceNarrow = $twice;
\Nino\Auth::logoutUser( $twiceNarrow );
ninoUser( $twiceNarrow, 'twice@example.com', [ '/_admin/elements/manage' ] );
AdminSmokeFindA::$answer = [ $hit( 'Alpha', 'finda-tab' ) ];
[ $status, $body ] = $find( $twiceNarrow, [ 'q' => 'alp' ] );
check( '...and the first the account may use: the tab with no right of its own when the panel\'s is missing', count( AdminSmokeFindA::$asked ) === 1 && array_column( $body['groups'], 'screen' ) === [ 'finda-tab' ] );

// Time: a panel has its own, the whole request has one, and PHP interrupts nobody - the panel asks and gives back what it has
$spans = [];
$busy = static function( array &$appData, string $query, int $most ) use ( &$spans ): array {
	$spins = 0;
	$began = hrtime( true );
	while( \Nino\Admin\Admin::findExpired() === false && $spins++ < 100000000 );
	$spans[] = [ $began, hrtime( true ) ];
	return [ [ 'label' => 'Slow', 'hint' => (string) $spins, 'tab' => 'findslowone', 'parts' => [], 'locale' => '' ] ];
};
$forget();
$withSlow = $appData;
$withSlow['/nino/modules'] = [ 'AdminSmokeFindSlowModule' ];
unset( $withSlow['./_admin/panels'] );
foreach( [ 'Slow1', 'Slow2', 'Slow3', 'Slow4' ] as $name ) {
	$class = 'AdminSmokeFind'. $name;
	$class::$answer = $busy;
}
$begun = hrtime( true );
[ $status, $body ] = $find( $withSlow, [ 'q' => 'slow' ] );
$took = ( hrtime( true ) - $begun ) / 1000000;
$groups = array_column( $body['groups'], null, 'screen' );
check( 'a panel that runs until its time is up ends there - findExpired() says so - and its group says there is more', $status === 200 && isset( $groups['findslowone'] ) === true && $groups['findslowone']['more'] === true
	&& $groups['findslowone']['hits'][0]['hint'] !== '100000000' );
check( '...the whole request has its own time: the panels that follow are asked until it is up, and none after it', count( AdminSmokeFindSlow1::$asked ) === 1 && count( AdminSmokeFindSlow2::$asked ) === 1 && count( AdminSmokeFindSlow3::$asked ) === 1
	&& AdminSmokeFindSlow4::$asked === [] && isset( $groups['findslowfour'] ) === false );
// The third panel starts after the time of two others, so what is left of the whole request is less than a panel's own time: it ends there
check( '...and the panel that starts when less is left than its own time ends with the whole request, not after its own', count( $spans ) === 3 && ( $spans[2][1] - $spans[2][0] ) / 1000000 < \Nino\Admin\Admin::FIND_PANEL_MS - 10 );
check( '...and the loops end by the clock of the whole request: not before its time is up', $took >= \Nino\Admin\Admin::FIND_TOTAL_MS );
check( '...and the time of a search is nothing once it is answered', \Nino\Admin\Admin::findExpired() === false );

// The words of a query and what is looked in
check( 'the words of a query are folded and at most eight', \Nino\Admin\Admin::words( "  Word  \u{df}  X " ) === [ 'word', 'ss', 'x' ] && count( \Nino\Admin\Admin::words( 'a b c d e f g h i j' ) ) === \Nino\Admin\Admin::FIND_WORDS && \Nino\Admin\Admin::words( '   ' ) === [] );
check( 'a text holds every word - folded on both sides - or it does not', \Nino\Admin\Admin::containsWords( \Nino\Admin\Admin::words( "caf\u{e9} STRASSE" ), "Das Caf\u{e9}", "in der Stra\u{df}e" ) === true
	&& \Nino\Admin\Admin::containsWords( [ 'caf' ], "CAFE\u{301}" ) === true && \Nino\Admin\Admin::containsWords( [ 'cafe', 'tea' ], 'Cafe au lait' ) === false && \Nino\Admin\Admin::containsWords( [], 'anything' ) === false );
check( '...and a word is in one text, not across the end of one and the start of the next', \Nino\Admin\Admin::containsWords( [ 'ab' ], 'a', 'b' ) === false );

if( extension_loaded( 'intl' ) === true )
	check( '...a letter with a mark is the letter, where the extension intl takes it apart', \Nino\Admin\Admin::words( "\u{c4}rger" ) === [ 'arger' ] );
else
	echo "  --  the marks of a letter are not taken off without the extension intl (words, the cut of an excerpt at a letter and its mark, the table of fold()): those cases did not run\n";

// Html as the text it reads as
check( 'html is the plain text it reads as: breaks are lines, tags are gone, entities are text, white space is one', \Nino\Admin\Admin::plain( "<p>Hello&nbsp;<b>wor</b>ld</p><p>Tom &amp; Jerry</p>\n  end<br>of line" ) === 'Hello world Tom & Jerry end of line'
	&& \Nino\Admin\Admin::plain( '' ) === '' );

// An excerpt: around the first find, never in the middle of a character
$long = str_repeat( 'lorem ipsum ', 20 ). 'NEEDLE here '. str_repeat( 'dolor sit ', 20 );
$piece = \Nino\Admin\Admin::excerpt( $long, [ 'needle' ], 40 );
check( 'an excerpt holds the first find, is cut at both ends with an ellipsis, and is at most the length asked', str_contains( $piece, 'NEEDLE' ) === true && str_starts_with( $piece, '…' ) === true && str_ends_with( $piece, '…' ) === true
	&& mb_strlen( $piece, 'UTF-8' ) <= 42 );
check( '...with no find it is the beginning, a short text is itself, nothing asked is nothing', \Nino\Admin\Admin::excerpt( $long, [ 'zzz' ], 10 ) === 'lorem ipsu…' && \Nino\Admin\Admin::excerpt( 'short', [ 'short' ], 40 ) === 'short'
	&& \Nino\Admin\Admin::excerpt( $long, [ 'needle' ], 0 ) === '' && \Nino\Admin\Admin::excerpt( '', [], 5 ) === '' );
check( '...the find of a folded word is found in the text as it is written (a mark, the sharp s), and the cut is at a character\'s end', str_contains( \Nino\Admin\Admin::excerpt( str_repeat( 'x', 80 ). ' Stra'. "\u{df}". 'e '. str_repeat( 'y', 80 ), \Nino\Admin\Admin::words( 'strasse' ), 20 ), "Stra\u{df}e" ) === true );
$family = "\u{1f468}\u{200d}\u{1f469}\u{200d}\u{1f467}";
$emoji = \Nino\Admin\Admin::excerpt( str_repeat( $family, 10 ), [], 4 );
if( extension_loaded( 'intl' ) === true )
	check( '...a cut never splits what is one character to a reader: an emoji with its joiners, a letter with its marks', mb_check_encoding( $emoji, 'UTF-8' ) === true && $emoji === str_repeat( $family, 4 ). '…'
		&& \Nino\Admin\Admin::excerpt( str_repeat( "e\u{301}", 10 ), [], 3 ) === str_repeat( "e\u{301}", 3 ). '…' );
// The find is looked for in the folded text and found in the text as it is written, after characters that fold to more, fewer or other characters
$before = str_repeat( "\u{e4}\u{130}e\u{301}\u{df}", 12 );
$behind = \Nino\Admin\Admin::excerpt( $before. 'NEEDLE'. str_repeat( ' end', 30 ), [ 'needle' ], 30 );
check( '...the find after umlauts, a capital I with a dot, a letter with a mark apart and a sharp s is in the excerpt', str_contains( $behind, 'NEEDLE' ) === true );

// fold(): the same table the palette's fold() is checked with (tests/admin-palette-js-smoke.js)
$cases = json_decode( (string) file_get_contents( __DIR__. '/fixtures/admin/fold-cases.json' ), true );
$mismatch = [];
foreach( (array) $cases as [ $text, $expected ] )
	if( \Nino\Admin\Admin::fold( $text ) !== $expected )
		$mismatch[] = $text;
if( extension_loaded( 'intl' ) === true )
	check( 'fold() makes of a text what Nino.admin.palette.fold() makes of it: umlaut, sharp s, accent, a capital I with a dot, marks that are apart', is_array( $cases ) === true && count( $cases ) > 8 && $mismatch === [] );
check( '...a text that is no UTF-8 is folded for what is valid in it: a broken byte is one character, the rest is as it would be', \Nino\Admin\Admin::fold( "Caf\xC3 X" ) === 'caf? x' && \Nino\Admin\Admin::fold( "\xFF\xFEAB" ) === '??ab' );

echo "\n";

/*	The registry is built once per request and reused. Building it is a glob
	over the module directories, a ReflectionClass per panel class to tell a
	feature's from the tool's own, and a nav()/actions() call each - and a
	single GET of the workbench asked for it four times over: the asset
	bundles, the text fills, the rail and the panes. Every panel action asked
	once more	*/
// A fresh request: $withModule has been through panels() above, and the
// registry it built is in it (see Panels::collect()'s own cache)
$cachedRegistry = $withModule;
unset( $cachedRegistry['./_admin/panels'] );
AdminSmokeDummyModule::$asked = 0;
\Nino\Admin\Admin::panels( $cachedRegistry );
\Nino\Admin\Admin::allPanels( $cachedRegistry );
\Nino\Admin\Admin::visiblePanels( $cachedRegistry );
\Nino\Admin\Admin::actions( $cachedRegistry );
check( 'four askings of the registry build it once', AdminSmokeDummyModule::$asked === 1 );

/*	...and a module list that changed is a different registry rather than the
	stale one. The Features panel switches a feature on and builds the
	workbench again inside the same request - that is the whole reason it does
	so - and the panel the feature brought has to be in what comes back	*/
$cachedRegistry['/nino/modules'] = array_merge( $cachedRegistry['/nino/modules'], [ 'AdminSmokeSilentModule' ] );
$rebuilt = \Nino\Admin\Admin::panels( $cachedRegistry );
check( '...and a module switched on inside the request gets a fresh one', AdminSmokeDummyModule::$asked === 2 && isset( $rebuilt['dummy'] ) === true );
check( 'which is then reused in its turn', ( static function() use ( $cachedRegistry ): bool {
	$again = $cachedRegistry;
	\Nino\Admin\Admin::panels( $again );
	return AdminSmokeDummyModule::$asked === 2;
} )() );

check( 'a panel naming the features group from outside features/ is refused and falls back to content, with a warning', ( static function() use ( $withModule ): bool {
	$withFeatureNamer = $withModule;
	$withFeatureNamer['/nino/modules'] = array_merge( $withFeatureNamer['/nino/modules'], [ 'AdminSmokeFeatureNamerModule' ] );
	ninoWarnings();
	$registry = \Nino\Admin\Admin::panels( $withFeatureNamer );
	$warnings = ninoWarnings();
	return ( $registry['featurenamer']['group'] ?? null ) === 'content'
		&& count( array_filter( $warnings, static fn( string $m ): bool => str_contains( $m, 'AdminSmokeFeatureNamerPanel' ) && str_contains( $m, 'features' ) ) ) === 1;
} )() );

// The "?" that ends the head of a pane with a manual (see Panels::$html['head-manual'])
$manualButton = static fn( string $uri ): string => '<button type="button" class="admin-panel-manual" data-manual="'. $uri. '" aria-haspopup="dialog" aria-label="[[/_admin/common/label/manual]]" title="[[/_admin/common/label/manual]]">?</button>';

/*	The head is the default and a panel that answers head() false the exception, not
	the other way round: one that says nothing opens with the row that names it, one
	that answers false opens on its screen alone - and the registry carries the
	answer, so the rail and the panes read one value. The Dashboard says nothing: it
	has the head with its name and the "?" of its manual, as every list and form
	of the workbench has	*/
check( 'a panel answering head() false opens on its screen alone; one that says nothing gets the head - the Dashboard too, with its title and the "?" of its manual', ( static function() use ( $withModule, $manualButton ): bool {
	$withHeadless = $withModule;
	$withHeadless['/nino/modules'] = array_merge( $withHeadless['/nino/modules'], [ 'AdminSmokeHeadlessModule' ] );
	$registry = \Nino\Admin\Admin::panels( $withHeadless );
	$html = \Nino\Admin\Panels::panesHtml( $registry );
	return ( $registry['headless']['head'] ?? null ) === false && ( $registry['dummy']['head'] ?? null ) === true && ( $registry['dashboard']['head'] ?? null ) === true
		&& str_contains( $html, '<div id="admin-content-headless" data-panel="headless" data-layout="page" hidden><div id="headless-list"></div></div>' ) === true
		&& substr_count( $html, '<div class="admin-panel-head' ) === count( $registry ) - 1
		&& str_contains( $html, '<div id="admin-content-dashboard" data-panel="dashboard" data-layout="page" hidden><div class="admin-panel-head"><h2 class="admin-panel-title">[[/_admin/nav/dashboard]]</h2><div class="admin-panel-actions"></div>'. $manualButton( 'dashboard' ). '</div><div id="dashboard-list"></div></div>' ) === true
		&& substr_count( $html, '<h2 class="admin-panel-title">' ) === substr_count( $html, '<div class="admin-panel-head">' );
} )() );

$panesHtml = \Nino\Admin\Panels::panesHtml( $registry );
check( 'every pane carries the mount points its script renders into, under the head that names the panel and ends with the "?" of its manual', str_contains( $panesHtml, '<div id="admin-content-navs" data-panel="navs" data-layout="page" hidden><div class="admin-panel-head"><h2 class="admin-panel-title">[[/_admin/nav/navs]]</h2><div class="admin-panel-actions"></div>'. $manualButton( 'navs' ). '</div><div id="navs-list"></div><div id="navs-form"></div></div>' ) === true );
check( 'a panel without panes() gets the conventional <uri>-list mount', str_contains( $panesHtml, '<div id="admin-content-dummy" data-panel="dummy" data-layout="page" hidden><div class="admin-panel-head"><h2 class="admin-panel-title">Dummy</h2><div class="admin-panel-actions"></div></div><div id="dummy-list"></div></div>' ) === true );
check( 'a pane with tabs carries the shared tab bar in its head, beside the name, its own screen first, and a tab pane per tab', str_contains( $panesHtml, '<div id="admin-content-language" data-panel="language" data-layout="page" hidden><div class="admin-panel-head"><h2 class="admin-panel-title">[[/_admin/nav/language]]</h2><div class="nino-admin-tabs nino-admin-tabs--bar nino-admin-tabs--panel admin-panel-tabs" role="tablist"><button type="button" role="tab" id="admin-tabbutton-language" class="nino-admin-tab" data-tab="language" aria-controls="admin-tab-language" aria-selected="false">[[/_admin/nav/languages]]</button><button type="button" role="tab" id="admin-tabbutton-translations" class="nino-admin-tab" data-tab="translations" aria-controls="admin-tab-translations" aria-selected="false">[[/_admin/nav/translations]]</button></div><div class="admin-panel-actions"></div>'. $manualButton( 'language' ). '</div><div id="admin-tab-language" role="tabpanel" aria-labelledby="admin-tabbutton-language" data-tab="language" data-address-tab="language" hidden><div id="language-form"></div></div><div id="admin-tab-translations" role="tabpanel" aria-labelledby="admin-tabbutton-translations" data-tab="translations" data-address-tab="translations" hidden><div id="translations-content"></div></div></div>' ) === true );


/*	Every piece of that markup is an entry of Panels::$html, not a string the
	method builds - which is what lets somebody change how the rail looks
	without reading the class that decides what is in it (AGENTS.md, "Markup
	belongs in a template"). Proven by replacing an entry: what comes back has
	to follow it	*/
$shippedLink = \Nino\Admin\Panels::$html['nav-link'];
\Nino\Admin\Panels::$html['nav-link'] = '<a class="own-rail" href="#[[uri]]" data-panel="[[uri]]">[[label]]</a>';
$replacedNav = \Nino\Admin\Panels::navHtml( $registry );
\Nino\Admin\Panels::$html['nav-link'] = $shippedLink;
check( 'the rail is rendered through the property, so a replaced link fragment is what comes back', str_contains( $replacedNav, '<a class="own-rail" href="#navs" data-panel="navs">[[/_admin/nav/navs]]</a>' ) === true
	&& str_contains( $replacedNav, 'nino-admin-nav-icon' ) === false );
check( '...and the shipped fragment is back afterwards', str_contains( \Nino\Admin\Panels::navHtml( $registry ), '<span class="nino-admin-nav-label">[[/_admin/nav/navs]]</span></a>' ) === true );

$shippedMount = \Nino\Admin\Panels::$html['mount'];
\Nino\Admin\Panels::$html['mount'] = '<section id="[[id]]" class="own-mount"></section>';
$replacedPanes = \Nino\Admin\Panels::panesHtml( $registry );
\Nino\Admin\Panels::$html['mount'] = $shippedMount;
check( 'the mount points are rendered through theirs too', str_contains( $replacedPanes, '<section id="dummy-list" class="own-mount"></section>' ) === true );

$shippedTitle = \Nino\Admin\Panels::$html['head-title'];
\Nino\Admin\Panels::$html['head-title'] = '<p class="own-title">[[label]]</p>';
$replacedHeads = \Nino\Admin\Panels::panesHtml( $registry );
\Nino\Admin\Panels::$html['head-title'] = $shippedTitle;
check( 'and the name in a pane\'s head through its own fragment', str_contains( $replacedHeads, '<div class="admin-panel-head"><p class="own-title">Dummy</p><div class="admin-panel-actions"></div></div><div id="dummy-list">' ) === true
	&& str_contains( \Nino\Admin\Panels::panesHtml( $registry ), '<h2 class="admin-panel-title">Dummy</h2>' ) === true );

// The language switcher is Admin's own fragment rather than Panels', since
// it is the one piece of the shell that class still renders itself
$shippedOption = \Nino\Admin\Admin::$html['locale-option'];
\Nino\Admin\Admin::$html['locale-option'] = '<option value="[[locale]]"[[selected]]>[[label]] ([[locale]])</option>';
$pickerFragment = new ReflectionMethod( '\Nino\Admin\Admin', '_localePickerHtml' );
$pickerFragment->setAccessible( true );
$replacedPicker = (string) $pickerFragment->invokeArgs( null, [ &$appData, 'en_US' ] );
\Nino\Admin\Admin::$html['locale-option'] = $shippedOption;
check( 'and so is the language switcher', str_contains( $replacedPicker, '<option value="en_US" selected>' ) === true
	&& str_contains( $replacedPicker, '(en_US)</option>' ) === true );

// Every file a shipped panel names has to be there, and every mount id it
// answers has to be one its script renders into - a renamed script or a
// pane spelled differently on the two sides is a panel whose tab opens on
// nothing, with no error anywhere (the bundler skips a missing file)
$shipped = $appData;
$shipped['/nino/modules'] = array_merge( \Nino\AppData::DEFAULTS['/nino/modules'], [ '\\Nino\\Modules\\Form', '\\Nino\\Modules\\Navigation', '\\Nino\\Modules\\Maintenance' ] );
$missingAssets = [];
$missingPanes = [];
foreach( \Nino\Admin\Admin::allPanels( $shipped ) as $uri => $panel ) {
	$script = '';
	foreach( $panel['assets'] as $asset ) {
		if( is_file( dirname( __DIR__ ). $asset ) === false )
			$missingAssets[] = $uri. ': '. $asset;
		elseif( str_ends_with( $asset, '.js' ) === true )
			$script .= (string) file_get_contents( dirname( __DIR__ ). $asset );
	}
	if( $panel['template'] !== '' && is_file( dirname( __DIR__ ). $panel['template']. '.tpl' ) === false )
		$missingAssets[] = $uri. ': '. $panel['template']. '.tpl';
	if( $panel['template'] === '' && $script !== '' )
		foreach( $panel['panes'] as $pane )
			if( str_contains( $script, "'". $pane. "'" ) === false )
				$missingPanes[] = $uri. ': '. $pane;
}
check( 'every file a shipped panel names exists'. ( $missingAssets === [] ? '' : ' - missing: '. implode( ', ', $missingAssets ) ), $missingAssets === [] );
check( 'every pane a shipped panel answers is one its script renders into'. ( $missingPanes === [] ? '' : ' - unrendered: '. implode( ', ', $missingPanes ) ), $missingPanes === [] );

// A label that is a fill key needs the fill, in every interface language -
// from the workbench's own text/<locale>.php or the panel's text() directory.
// A key without one renders as itself in the rail, with no error anywhere
$unlabelled = [];
foreach( \Nino\Admin\Admin::allPanels( $shipped ) as $uri => $panel ) {
	$labels = [ 'label' => $panel['label'], 'tab' => $panel['tab'] ];
	$tile 	= method_exists( $panel['class'], 'summary' ) === true ? $panel['class']::summary( $shipped ) : null;
	if( is_array( $tile ) === true && isset( $tile['label'] ) === true )
		$labels['tile'] = (string) $tile['label'];
	foreach( $labels as $what => $label ) {
		if( str_starts_with( $label, '/' ) === false )
			continue;
		foreach( [ 'en_US', 'de_DE' ] as $locale ) {
			$fills = (array) include dirname( __DIR__ ). '/_admin/text/'. $locale. '.php';
			if( $panel['text'] !== '' && is_file( dirname( __DIR__ ). $panel['text']. '/'. $locale. '.php' ) === true )
				$fills += (array) include dirname( __DIR__ ). $panel['text']. '/'. $locale. '.php';
			if( isset( $fills['[['. $label. ']]'] ) === false )
				$unlabelled[] = $uri. ' '. $what. ' '. $locale;
		}
	}
}
check( 'every panel label, tab name and dashboard tile is a fill both interface languages define'. ( $unlabelled === [] ? '' : ' - missing: '. implode( ', ', $unlabelled ) ), $unlabelled === [] );

// And the same for every word a panel's script asks for. A missing fill is
// silent - Nino.content.getText() answers '' and the button renders empty -
// so the only place it shows up is the screen nobody opened yet. The script
// says which keys it needs; the panel's text() directory and the workbench's
// own file are where they may live
/** Every [[/_admin/...]] a template asks for */
function self_fillKeys( string $source ): array {
	preg_match_all( '#\[\[(/_admin/[^\]]+)\]\]#', $source, $matches );
	return $matches[1];
}

$missingFills = [];
$askedByPanels = [];
foreach( \Nino\Admin\Admin::allPanels( $shipped ) as $uri => $panel ) {

	$keys = [];
	foreach( $panel['assets'] as $asset ) {

		if( str_ends_with( $asset, '.js' ) === false )
			continue;

		$source = (string) file_get_contents( dirname( __DIR__ ). $asset );
		// Only where the literal is the whole argument: a key built from a
		// type or a field name ( getText('/_admin/elements/field/'+ type+ ... ) )
		// is not a key this can look up
		preg_match_all( "#getText\(\s*'(/_admin/[^']+)'\s*\)#", $source, $matches );
		$keys = array_merge( $keys, $matches[1] );
		// ...and the words a failed request falls back to when the server named
		// none: handed to showError() and errorText() as a literal
		preg_match_all( "#'(/_admin/common/error/[^']+)'#", $source, $matches );
		$keys = array_merge( $keys, $matches[1] );
	}

	// A workspace panel renders a whole template into its pane rather than
	// building everything from script, and that markup asks for fills the same
	// way any template does - [[/key]]. It is the half that reads as English
	// on screen while every script check passes, which is exactly how a batch
	// of them once went missing
	if( method_exists( $panel['class'], 'template' ) === true ) {

		// template() answers a template *name* for the [template ...] shortcode,
		// so the extension belongs to the reader rather than the panel
		$template = dirname( __DIR__ ). $panel['class']::template(). '.tpl';

		if( is_file( $template ) === true )
			$keys = array_merge( $keys, self_fillKeys( (string) file_get_contents( $template ) ) );
	}

	$askedByPanels = array_merge( $askedByPanels, $keys );

	foreach( [ 'en_US', 'de_DE' ] as $locale ) {

		$fills = (array) include dirname( __DIR__ ). '/_admin/text/'. $locale. '.php';

		if( $panel['text'] !== '' && is_file( dirname( __DIR__ ). $panel['text']. '/'. $locale. '.php' ) === true )
			$fills += (array) include dirname( __DIR__ ). $panel['text']. '/'. $locale. '.php';

		foreach( array_unique( $keys ) as $key )
			if( isset( $fills['[['. $key. ']]'] ) === false )
				$missingFills[] = $uri. ' '. $key. ' '. $locale;
	}
}

// Not every word is asked for by a panel's own files. The shell's scripts are
// no panel's asset - the login card, the question before unsaved input is
// lost, the html editor - and a panel's class hands the screen its labels,
// hints and the dashboard's tiles as literal keys of its own. Any panel's
// text() directory may hold them, so the whole of the workbench's words is
// what they are looked up in. A feature the checkout carries is read the same
// way (the registry above is the kernel's own), and a checkout may carry none.
// The recovery page has its words in a table of its own (recovery-text.js): it
// has no session to take a language from, and no text files to ask
$askedOutside = [];
foreach( array_merge( glob( dirname( __DIR__ ). '/_admin/assets/*.js' ) ?: [], glob( dirname( __DIR__ ). '/features/*/assets/*.js' ) ?: [] ) as $script ) {

	if( in_array( basename( $script ), [ 'recovery.js', 'recovery-text.js', 'locked-text.js', 'pagetext.js' ], true ) === true )
		continue;

	preg_match_all( "#getText\(\s*'(/_admin/[^']+)'\s*\)#", (string) file_get_contents( $script ), $matches );
	$askedOutside = array_merge( $askedOutside, $matches[1] );
	preg_match_all( "#'(/_admin/common/error/[^']+)'#", (string) file_get_contents( $script ), $matches );
	$askedOutside = array_merge( $askedOutside, $matches[1] );
}

$classFiles = array_merge( [ dirname( __DIR__ ). '/_nino/Nino/Modules/Navigation/Admin/Admin.php' ], glob( dirname( __DIR__ ). '/features/*/Admin/Admin.php' ) ?: [] );
foreach( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( dirname( __DIR__ ). '/_admin/Nino/Modules', FilesystemIterator::SKIP_DOTS ) ) as $classFile )
	if( $classFile->getExtension() === 'php' )
		$classFiles[] = $classFile->getPathname();

foreach( $classFiles as $classFile ) {

	preg_match_all( "#'(/_admin/(?:nav|dashboard|config|lockout|language|users)/[^'\s]+)'#", (string) file_get_contents( $classFile ), $matches );

	// A permission ends in /manage and is no word
	$askedOutside = array_merge( $askedOutside, array_filter( $matches[1], static fn( string $key ): bool => str_ends_with( $key, '/manage' ) === false ) );
}

foreach( [ 'en_US', 'de_DE' ] as $locale ) {

	$fills = (array) include dirname( __DIR__ ). '/_admin/text/'. $locale. '.php';

	foreach( \Nino\Admin\Admin::allPanels( $shipped ) as $panel )
		if( $panel['text'] !== '' && is_file( dirname( __DIR__ ). $panel['text']. '/'. $locale. '.php' ) === true )
			$fills += (array) include dirname( __DIR__ ). $panel['text']. '/'. $locale. '.php';

	foreach( glob( dirname( __DIR__ ). '/features/*/text/'. $locale. '.php' ) ?: [] as $featureText )
		$fills += (array) include $featureText;

	foreach( array_unique( $askedOutside ) as $key )
		if( isset( $fills['[['. $key. ']]'] ) === false )
			$missingFills[] = 'outside the panes '. $key. ' '. $locale;
}

// ...and the scan has to have seen the vocabulary, or "nothing missing" says nothing
check( 'every word a panel asks for, in its scripts and in its markup, is a fill both interface languages define'. ( $missingFills === [] ? '' : ' - missing: '. implode( ', ', array_slice( $missingFills, 0, 8 ) ) ), $missingFills === []
	&& count( array_unique( array_merge( $askedByPanels, $askedOutside ) ) ) > 200 );

// The two languages of a text family declare the same keys. A key in one file
// and not in the other renders as an empty string in the second language -
// a blank where the reason should be, with no error anywhere. A family is the
// workbench's own file and the text() directory of a panel
$families = [ '/_admin/text' ];
foreach( \Nino\Admin\Admin::allPanels( $shipped ) as $panel )
	if( $panel['text'] !== '' )
		$families[] = $panel['text'];

$unequal = [];
foreach( array_unique( $families ) as $family ) {

	$declared = [];
	$missing = [];
	foreach( [ 'en_US', 'de_DE' ] as $locale ) {

		$path = dirname( __DIR__ ). $family. '/'. $locale. '.php';

		if( is_file( $path ) === true )
			$declared[$locale] = array_keys( (array) include $path );
		else
			$missing[] = $locale;
	}

	// A file that is not there declares nothing, which is not "the same keys": a family that lost a language is named
	if( $missing !== [] )
		$unequal[] = $family. ' ('. implode( ' and ', $missing ). ' missing)';
	elseif( array_diff( $declared['en_US'], $declared['de_DE'] ) !== [] || array_diff( $declared['de_DE'], $declared['en_US'] ) !== [] )
		$unequal[] = $family;
}
check( 'the two interface languages of every text family declare the same keys'. ( $unequal === [] ? '' : ' - differ: '. implode( ', ', $unequal ) ), $unequal === [] );

// And the same thing end to end, which is the only version that cannot be
// fooled by a key this file's regexes do not recognise: render the whole
// workbench - the rail, every pane, and every panel that answers template() -
// in each interface language and look for a [[fill]] that came out the other
// side unresolved. A missing fill renders as its own key on screen, and that is
// what a person actually reports.
//
// The filesystem path is the real project root here rather than the sandbox,
// exactly as \Nino\init() sets it: the text files a panel names with
// \Nino\Admin\Panels::relative() are resolved against it, while config,
// content and uploads keep pointing at the sandbox.
$unresolvedFills = [];
foreach( [ 'en_US', 'de_DE', 'fr_FR' ] as $locale ) {

	$render = $shipped;
	$render['./nino/filesystem/path'] = dirname( __DIR__ );

	// A site language the workbench has no words in: the interface language
	// follows the site's, and the panels fall back to English rather than
	// rendering every label as its own key (see Admin::textFills())
	$render['/nino/locales/available'] = [ 'de_DE', 'en_US', 'fr_FR' ];

	// Every runtime module that brings a panel, not just the workbench's own:
	// the optional kernel modules are where a whole .tpl is rendered into a
	// pane, and the features ship panels of their own - a registry without
	// them would leave exactly those files unchecked
	$render['/nino/modules'] = array_values( array_filter( array_map(
		static function( string $dir ): string {
			$class = '\\Nino\\Modules\\'. basename( $dir );
			return class_exists( $class ) === true && method_exists( $class, 'adminPanels' ) === true ? $class : '';
		},
		array_merge( glob( dirname( __DIR__ ). '/_nino/Nino/Modules/*', GLOB_ONLYDIR ) ?: [], glob( dirname( __DIR__ ). '/features/*', GLOB_ONLYDIR ) ?: [] )
	) ) );

	// The two fills \Nino::request() registers before any template is rendered
	// (see its first Html::addFills() call). This file never goes through a
	// request, so they are seeded here rather than reported as missing
	\Nino\Html::addFills( $render, [
		'[[/nino/dir]]' 		=> \Nino\Filesystem::getDir( $render ),
		'[[/nino/public]]' 	=> \Nino\Filesystem::getPublicDir( $render ),
	], '*' );

	\Nino\Runtime::setSessionValue( $render, './admin/locale', $locale );
	\Nino\Admin\Admin::init( $render );

	$markup = \Nino\Admin\Admin::panesHtml( $render ). \Nino\Admin\Admin::navHtml( $render );

	foreach( \Nino\Admin\Admin::allPanels( $render ) as $panel ) {

		if( method_exists( $panel['class'], 'template' ) === false )
			continue;

		$file = dirname( __DIR__ ). $panel['class']::template(). '.tpl';

		if( is_file( $file ) === true )
			$markup .= (string) file_get_contents( $file );
	}

	// The language switcher names each locale from a fill the setup writes for
	// the languages it installs and the Language panel for one it adds later;
	// a project put together by hand has none. An option with no name is a
	// switcher nobody can use, so the code stands in for the word
	if( $locale === 'en_US' ) {
		$noNames = $render;
		$noNames['/nino/locales/available'] = [ 'de_DE', 'en_US', 'fr_FR' ];
		$picker = \Nino\Html::renderHtml( $noNames, \Nino\Html::renderTextfill( $noNames, '/_admin/localepicker' ) );
		check( 'the language switcher never renders an option with no name', str_contains( $picker, '></option>' ) === false && substr_count( $picker, '<option' ) === 3 );
		/*	And the switcher itself is called something. It stands alone in the
			rail's settings popover and on the login card, with no visible word
			beside it, so without a name of its own it is announced as "combo
			box" - a control whose whole purpose is invisible to whoever cannot
			see the flag of options inside it	*/
		check( '...and the switcher itself carries a name, resolved in the interface language',
			str_contains( \Nino\Admin\Admin::$html['localepicker'], 'aria-label="[[/_admin/label/language]]"' ) === true
			&& preg_match( '/aria-label="\[\[/', $picker ) === 0
			&& preg_match( '/<select id="admin-localepicker" aria-label="[^"\[]+"/', $picker ) === 1 );

		// The name of a language is a text fill, which is editor content: the
		// Text panel writes it, and it went into the shell's markup as it
		// stood. An account holding only the Text permission could put a
		// script into the page every other account is served, its own session
		// included
		// Built here rather than read back from the fill the shell stored at
		// boot: that one was composed before this test wrote the name
		$named = $noNames;
		\Nino\Html::addFills( $named, [ '[[/_nino/locale/fr_FR/name]]' => '<img src=x onerror="alert(1)"> [[/nino/auth/user]]' ], '*' );
		$pickerMethod = new ReflectionMethod( '\Nino\Admin\Admin', '_localePickerHtml' );
		$pickerMethod->setAccessible( true );
		$namedPicker = \Nino\Html::renderHtml( $named, (string) $pickerMethod->invokeArgs( null, [ &$named, 'en_US' ] ) );
		check( 'a language name is drawn as text, markup and fill syntax and all', str_contains( $namedPicker, '<img src=x' ) === false
			&& str_contains( $namedPicker, '&lt;img src=x' ) === true
			&& str_contains( $namedPicker, '&#91;&#91;/nino/auth/user&#93;&#93;' ) === true );
	}

	// The registry has to actually contain the app panels, or this whole check
	// silently proves nothing about the files it was written for
	if( $locale === 'en_US' )
		check( 'the render check covers the runtime modules\' panels too', isset( \Nino\Admin\Admin::allPanels( $render )['maintenance'] ) === true && isset( \Nino\Admin\Admin::allPanels( $render )['submissions'] ) === true );

	preg_match_all( '/\[\[([^\]\[]+)\]\]/', \Nino\Html::renderHtml( $render, $markup ), $left );

	foreach( array_unique( $left[1] ) as $key )
		$unresolvedFills[] = $key. ' '. $locale;
}
check( 'the whole workbench renders with no fill left unresolved, in both interface languages and in a site language it has no words in'. ( $unresolvedFills === [] ? '' : ' - '. implode( ', ', array_slice( $unresolvedFills, 0, 8 ) ) ), $unresolvedFills === [] );
check( 'a panel naming a file that is not there is reported, and the file stays in the list for the bundler to skip', ( static function() use ( $appData ): bool {
	$ghost = $appData;
	$ghost['/nino/modules'] = [ 'AdminSmokeGhostAssetModule' ];
	ninoWarnings();
	$registry = \Nino\Admin\Admin::panels( $ghost );
	$warnings = ninoWarnings();
	return in_array( '/app/Ghost/assets/ghost.js', $registry['ghost']['assets'] ?? [], true ) === true
		&& count( array_filter( $warnings, static fn( string $m ): bool => str_contains( $m, '/app/Ghost/assets/ghost.js' ) ) ) === 1;
} )() );

/*	An icon is the one piece of markup a panel class hands the shell itself
	(see Panels::_entry()), and trusted code is still held to one shape: an
	inline svg and nothing that runs. A panel that answers anything else keeps
	its place in the rail and falls back to the label's initial, which is what
	a panel without an icon gets - so nothing a class returns here can end up
	in the rail as a handler or a script	*/
check( 'an icon a panel answers reaches the rail only as an inline svg with nothing that runs', ( static function() use ( $appData ): bool {

	$plain = '<svg viewBox="0 0 24 24"><path d="M4 4h16"/></svg>';
	$icons = [];

	foreach( [ $plain, '<img src="x" onerror="alert(1)">', '<svg viewBox="0 0 24 24" onload="alert(1)"><path d="M4 4h16"/></svg>', '<svg viewBox="0 0 24 24"><script>alert(1)</script></svg>' ] as $markup ) {
		AdminSmokeIconPanel::$icon = $markup;
		$withIcon = $appData;
		$withIcon['/nino/modules'] = [ 'AdminSmokeIconModule' ];
		$icons[$markup] = (string) ( \Nino\Admin\Admin::panels( $withIcon )['iconpanel']['icon'] ?? '' );
	}

	// The harmless one survives, so this cannot pass by refusing everything
	return $icons[$plain] === $plain
		&& array_filter( $icons, static fn( string $icon ): bool => $icon !== '' && ( str_starts_with( $icon, '<svg' ) === false || preg_match( '/<script|\son[a-z]+\s*=/i', $icon ) === 1 ) ) === [];
} )() );

$getRequest = [ '/nino/http/response' => [ 'statusCode' => 200, 'body' => '[template /_admin/templates/page-index]' ] ];
\Nino\Admin\Admin::handleGet( $withModule, $getRequest );
\Nino\Admin\Admin::init( $withModule );

/*	The two facts the shell asks how much to ask by (Nino.admin.mode): the
	project's mode - one of two, whatever a hand-edited config.php holds - and
	whether the site shows its maintenance page. The page carries them on the
	shell's root, where script.js reads them	*/
$stateFills = static function( array $state ): array {
	$request = [ '/nino/http/response' => [ 'statusCode' => 200, 'body' => '[template /_admin/templates/page-index]' ] ];
	\Nino\Admin\Admin::handleGet( $state, $request );
	return [ \Nino\Html::renderTextfill( $state, '/_admin/mode' ), \Nino\Html::renderTextfill( $state, '/_admin/maintenance' ) ];
};
$stateOf = static function( mixed $mode, mixed $maintenance ) use ( $withModule, $stateFills ): array {
	$state = $withModule;
	$state['/nino/mode'] = $mode;
	$state['/nino/maintenance/status'] = $maintenance;
	return $stateFills( $state );
};
check( 'a signed-in page is filled with production and an open site where config.php names neither', $stateFills( $withModule ) === [ 'production', '0' ] );
check( '...with the mode and the maintenance page the project is in', $stateOf( 'development', true ) === [ 'development', '1' ] && $stateOf( 'production', false ) === [ 'production', '0' ] );
check( '...and a mode that is neither of the two - a hand-edited file - reads as production, whatever its type', array_unique( array_map( static fn( mixed $mode ): string => $stateOf( $mode, false )[0], [ 'staging', '', 'Development', true, 1, [ 'development' ], null ] ) ) === [ 'production' ] );
check( '...and only a maintenance status that is true is a maintenance page', $stateOf( 'production', 'yes' )[1] === '0' && $stateOf( 'production', 1 )[1] === '0' && $stateOf( 'production', true )[1] === '1' );

/*	The head of the rail names the project (/_admin/project/name): the name of the company, the text the title of the page takes as well, read as the text
	it is - it is kept without tags, with its quotes as entities - and written once for an attribute and for text; a project with no name, or with the
	word the setup wizard writes for none, is called by the product	*/
$projectName = static function( mixed $name, ?string $mail = null ) use ( $withModule ): array {
	$state = $withModule;
	\Nino\Html::addFills( $state, [ '[[/project/company/general/name]]' => $name ], '*' );
	if( $mail !== null )
		$state['./nino/auth/current']['mail'] = $mail;
	$request = [ '/nino/http/response' => [ 'statusCode' => 200, 'body' => '[template /_admin/templates/page-index]' ] ];
	\Nino\Admin\Admin::handleGet( $state, $request );
	return [ \Nino\Html::renderTextfill( $state, '/_admin/project/name' ), \Nino\Html::renderTextfill( $state, '/_admin/user/initial' ), \Nino\Html::renderHtml( $state, '<strong title="[[/_admin/project/name]]">[[/_admin/project/name]]</strong><b>[[/_admin/user/initial]]</b>' ) ];
};
check( 'the name of the project is the name of the head: the text of the company in the language of the workbench',
	$projectName( 'Acme' )[0] === 'Acme' && $projectName( 'Acme' )[2] === '<strong title="Acme">Acme</strong><b>D</b>' );
check( '...a project with no name - empty, white space only, or the word the setup wizard writes for none - is called by the product',
	array_unique( array_map( static fn( string $name ): string => $projectName( $name )[0], [ '', '   ', " \t\n", \Nino\Admin\Admin::PLACEHOLDER_NAME, '  '. \Nino\Admin\Admin::PLACEHOLDER_NAME. ' ' ] ) ) === [ \Nino\Admin\Admin::PRODUCT_NAME ]
	&& $projectName( 'Acme' )[0] !== \Nino\Admin\Admin::PRODUCT_NAME );
check( '...and a name that only starts like it is a name: the placeholder is a whole word',
	$projectName( \Nino\Admin\Admin::PLACEHOLDER_NAME. ' Ltd' )[0] === \Nino\Admin\Admin::PLACEHOLDER_NAME. ' Ltd' );
check( '...the quotes the text is kept with come out as text once - an entity read, then written - and an ampersand, a tag and a quote of the text cannot end the attribute or open a tag',
	$projectName( 'Fish &amp; Chips &quot;Ltd&quot;' )[0] === 'Fish &amp; Chips &quot;Ltd&quot;' && $projectName( 'Fish & Chips "Ltd"' )[0] === 'Fish &amp; Chips &quot;Ltd&quot;'
	&& $projectName( '<b onclick="x()">Acme</b>' )[0] === '&lt;b onclick=&quot;x()&quot;&gt;Acme&lt;/b&gt;' && $projectName( "O'Neil" )[0] === 'O&#039;Neil' );
$callName = $projectName( 'x[[/_admin/mode]]y [template /_admin/templates/page-follow]' );
check( '...a "[" in it opens no fill and no call: it is written as the entity a browser reads back, in the text and in the title, and nothing of the shell is drawn in its place',
	$callName[0] === 'x&#91;&#91;/_admin/mode]]y &#91;template /_admin/templates/page-follow]'
	&& str_contains( $callName[2], 'title="x&#91;&#91;/_admin/mode]]y' ) && str_contains( $callName[2], 'production' ) === false && str_contains( $callName[2], '[[' ) === false && str_contains( $callName[2], '[template' ) === false );
$wizardText = dirname( __DIR__ ). '/_admin/install/library/base/text/global.php';
check( 'the word the shell takes for no name is the word the setup wizard writes for a project that was given none: the wizard\'s own file says the same, so that a change of the one is red until the other follows',
	is_file( $wizardText ) === true && ( (array) include $wizardText )['[[/project/company/general/name]]'] === \Nino\Admin\Admin::PLACEHOLDER_NAME && \Nino\Admin\Admin::PLACEHOLDER_NAME !== '' );
/*	The round of the account's button says the first character of the address, in capitals - a character, not a byte - and, like the address, never as markup	*/
check( 'the round says the first character of the account\'s address in capitals, a letter of several bytes included',
	$projectName( 'Acme', 'zoe@example.com' )[1] === 'Z' && $projectName( 'Acme', 'élan@example.com' )[1] === 'É' && $projectName( 'Acme', 'Ärger@example.com' )[1] === 'Ä' && $projectName( 'Acme', '7up@example.com' )[1] === '7' );
check( '...and an address that starts with a quote or a bracket - a quoted local part passes the check of every panel - is text and no markup: the character is escaped, and a "[" is the entity',
	$projectName( 'Acme', '"<script>"@example.com' )[1] === '&quot;' && $projectName( 'Acme', '[x]@example.com' )[1] === '&#91;' && $projectName( 'Acme', '<b>@example.com' )[1] === '&lt;'
	&& str_contains( $projectName( 'Acme', '[x]@example.com' )[2], '[x' ) === false );
$indexTemplate = (string) file_get_contents( dirname( __DIR__ ). '/_admin/templates/page-index.tpl' );
$headOffset = strpos( $indexTemplate, 'id="admin-bar-head"' );
$navOffset = strpos( $indexTemplate, '<nav id="admin-nav-wrap"' );
$userOffset = strpos( $indexTemplate, 'id="admin-user"' );
$chipOffset = strpos( $indexTemplate, 'id="admin-mode-chip"' );
check( 'the template hands both to the shell root, and the head of the rail has the chip as a link to the Config panel for the shell to fill, under the brand row and before the list',
	preg_match( '/<div id="admin-page-wrap"[^>]* data-mode="\[\[\/_admin\/mode\]\]"[^>]* data-maintenance="\[\[\/_admin\/maintenance\]\]"/', $indexTemplate ) === 1
	&& preg_match( '/<a id="admin-mode-chip" class="nino-admin-mode-chip"[^>]* href="#config"[^>]*><\/a>/', $indexTemplate ) === 1
	&& substr_count( $indexTemplate, 'id="admin-mode-chip"' ) === 1
	&& $headOffset !== false && $navOffset !== false && $chipOffset > $headOffset && $chipOffset < $navOffset
	&& $chipOffset > strpos( $indexTemplate, 'id="admin-rail-notice"' ) );
// The brand row: what stands in it is read out of the template, to hold that nothing else is put between the mark and the list
$brandStart = strpos( $indexTemplate, 'class="admin-brand"' );
$brandRow = substr( $indexTemplate, $brandStart, strpos( $indexTemplate, 'id="admin-rail-notice"' ) - $brandStart );
preg_match_all( '/<(?:a|button)\b[^>]* id="([^"]+)"/', $brandRow, $brandActions );
check( 'the brand row is the mark, the name of the project - a line whose title is the whole name - and under it the link to the website, then the fold button: no other link or button between the head and the list',
	$brandActions[1] === [ 'admin-user-follow', 'admin-rail-toggle' ]
	&& preg_match( '/<strong title="\[\[\/_admin\/project\/name\]\]">\[\[\/_admin\/project\/name\]\]<\/strong>\s*<a id="admin-user-follow"/', $brandRow ) === 1
	&& $userOffset > $navOffset );
// The order of the Tab key is the order of the eye: the head (link, fold), the chip, the list, then the account and its menu (appearance, the languages, the commands, the way out), then the language of the content
$eyeOrder = array_map( static fn( string $marker ): int|false => strpos( $indexTemplate, $marker ), [ 'id="admin-user-follow"', 'id="admin-rail-toggle"', 'id="admin-mode-chip"', '<nav id="admin-nav-wrap"', 'id="admin-nav-ui-toggle"', 'data-appearance="light"', 'data-appearance="dark"', 'data-appearance="system"', '[[/_admin/localepicker]]', '[[/_admin/worklocale/menu]]', 'id="admin-user-commands"', 'id="admin-user-logout"', '[[/_admin/worklocale/rail]]' ] );
$eyeSorted = $eyeOrder;
sort( $eyeSorted );
check( 'the Tab order is the order of the eye: the link to the website, the fold button, the chip, the list, the account, its menu - light, dark, system, the language of the interface, the language of the content, the commands, log out - and the language of the content at the foot',
	!in_array( false, $eyeOrder, true ) && $eyeOrder === $eyeSorted && $eyeOrder[4] > $eyeOrder[3] );
// The three buttons of the appearance are one group with a name: the role and the element that names it, which is there
check( 'the buttons of the appearance are a group a screen reader names: role group, named by an element of the template that says the word of the appearance',
	preg_match( '/<div id="admin-appearance"[^>]* role="group"[^>]* aria-labelledby="([^"]+)"/', $indexTemplate, $appearanceGroup ) === 1
	&& preg_match( '/<span id="'. preg_quote( $appearanceGroup[1] ?? '-', '/' ). '"[^>]*>\[\[\/_admin\/user\/appearance\]\]<\/span>/', $indexTemplate ) === 1 );

/*	The window that shows the website next to the workbench (/_admin/?follow):
	a query of the workbench's own address - a path of its own is no file, and a
	server that forwards what is no file to the site's index.php never reaches the
	routes the workbench registers - the login page without an account, and a
	frame whose address is a path of this site and nothing else - the address is
	read from a query anybody can send	*/
check( 'init registers no route of its own for the window: GET /_admin answers it',
	isset( $withModule['/nino/http/routes']['GET://_admin/follow'] ) === false && isset( $withModule['/nino/http/routes']['GET://_admin'] ) === true
	&& in_array( [ \Nino\Admin\Admin::class, 'handleGet' ], \Nino\Callbacks::registered( $withModule, '/nino/http/response/GET://_admin' ), true ) );
check( 'its bundle is the framework, the kit its switch is built with and its own script - no panel, no shell script',
	( $withModule['/nino/html/assets']['/_admin/.cache/follow.js'] ?? [] ) === [ '/_nino/Nino.js', '/_admin/assets/Nino.admin.js', '/_admin/assets/follow.js' ] );

$followOf = static function( array $state, ?string $uri ): array {
	if( $uri === null )
		unset( $_GET['uri'] );
	else
		$_GET['uri'] = $uri;
	$_GET['follow'] = '';
	$request = [ '/nino/http/response' => [ 'statusCode' => 200, 'body' => '[template /_admin/templates/page-index]' ] ];
	\Nino\Admin\Admin::handleGet( $state, $request );
	unset( $_GET['uri'], $_GET['follow'] );
	return [ $request['/nino/http/response']['body'], \Nino\Html::renderTextfill( $state, '/_admin/follow/uri' ) ];
};
$followSignedOut = $withModule;
unset( $followSignedOut['./nino/auth/current'] );
check( 'without an account it answers the login page, whatever the query asks', $followOf( $followSignedOut, '/blog/post' )[0] === '[template /_admin/templates/page-login]' && $followOf( $followSignedOut, '/blog/post' )[1] === '' );
check( 'with an account and ?follow it answers its own template, at the home page where no address is asked for', $followOf( $withModule, null ) === [ '[template /_admin/templates/page-follow]', '/' ] );
$_GET['follow'] = ''; $_GET['session'] = '';
$followSession = [ '/nino/http/response' => [ 'statusCode' => 200, 'body' => '[template /_admin/templates/page-index]' ] ];
\Nino\Admin\Admin::handleGet( $withModule, $followSession );
unset( $_GET['follow'], $_GET['session'] );
check( '...and the question of the session is answered first, whatever else the query asks', is_array( $followSession['/nino/http/response']['body'] ?? null ) === true && array_keys( $followSession['/nino/http/response']['body'] ) === [ 'user', 'csrf' ] );
$plain = $withModule;
$_GET['uri'] = '/blog/post';
$plainRequest = [ '/nino/http/response' => [ 'statusCode' => 200, 'body' => '[template /_admin/templates/page-index]' ] ];
\Nino\Admin\Admin::handleGet( $plain, $plainRequest );
unset( $_GET['uri'] );
check( 'a query without "follow" answers the workbench as ever: its template, and no uri filled for the window', $plainRequest['/nino/http/response']['body'] === '[template /_admin/templates/page-index]' && \Nino\Html::renderTextfill( $plain, '/_admin/follow/uri' ) === '' );
check( '...and at the path ?uri= names, a query on it as it is', $followOf( $withModule, '/blog/post' )[1] === '/blog/post' && $followOf( $withModule, '/a/b?x=1&y=2' )[1] === '/a/b?x=1&amp;y=2' && $followOf( $withModule, '/' )[1] === '/' );
$followRefused = [ '/_admin', '/_admin/', '/_admin/follow', '/_admin/follow?uri=/x', '/_admin?x=1', '/_admin#x', '/_ADMIN/x', "/a\x01b", "/a\x1fb", "/a\x7fb", "/a\x00b", '//evil', '//evil.example/x', 'http://x', 'https://x/', 'javascript:alert(1)', '<x>', '/a<b', '/a"b', "/a'b", '/a b', "/a\nb", "/a\n", '/a\\b', 'blog', '', '\\\\x' ];
check( 'anything that is not a path of this site opens the home page: a scheme, a host, a double slash, the address of the workbench itself, a tag, a quote, a space, a line break, a control character, a backslash',
	array_values( array_unique( array_map( static fn( string $uri ): string => $followOf( $withModule, $uri )[1], $followRefused ) ) ) === [ '/' ] );
$followArray = static function() use ( $withModule ): array {
	ninoWarnings();
	$_GET['uri'] = [ '/x' ];
	$_GET['follow'] = '';
	$request = [ '/nino/http/response' => [ 'statusCode' => 200, 'body' => '[template /_admin/templates/page-index]' ] ];
	$state = $withModule;
	\Nino\Admin\Admin::handleGet( $state, $request );
	unset( $_GET['uri'], $_GET['follow'] );
	return [ \Nino\Html::renderTextfill( $state, '/_admin/follow/uri' ), ninoWarnings() ];
};
check( '...and so does a ?uri[]= that parses to an array, without an "Array to string conversion" on the way', $followArray() === [ '/', [] ] );
check( '...while a page that merely starts like the workbench\'s address is a page', $followOf( $withModule, '/_administrator' )[1] === '/_administrator' && $followOf( $withModule, '/blog/_admin' )[1] === '/blog/_admin' && $followOf( $withModule, "/a\xc3\xa4b" )[1] === "/a\xc3\xa4b" );
check( 'a "[" in the path cannot open a fill of its own: it is written as the entity the browser reads back',
	$followOf( $withModule, '/a[[/_admin/mode]]b' )[1] === '/a&#91;&#91;/_admin/mode]]b' );

$followTemplate = (string) file_get_contents( dirname( __DIR__ ). '/_admin/templates/page-follow.tpl' );
check( 'the template is a page of its own: the directory on the root, a frame with a title whose address waits in data-src - the script gives it its first one, so that no request goes out for a page it replaces - and the way back into the workbench',
	preg_match( '/<div id="admin-follow-wrap"[^>]* class="nino-admin [^"]*"[^>]* data-dir="\[\[\/nino\/dir\]\]"/', $followTemplate ) === 1
	&& preg_match( '/<iframe id="admin-follow-frame"[^>]* title="\[\[[^\]]+\]\]"[^>]* data-src="\[\[\/nino\/dir\]\]\[\[\/_admin\/follow\/uri\]\]"/', $followTemplate ) === 1
	&& preg_match( '/<iframe\b[^>]*\ssrc=/', $followTemplate ) === 0
	&& preg_match( '/<a [^>]*href="\[\[\/nino\/dir\]\]\/_admin\/"/', $followTemplate ) === 1
	&& str_contains( $followTemplate, '[assets /_admin/.cache/follow.js]' ) && str_contains( $followTemplate, '[jstext]' ) );
check( 'the head of the rail opens it in a window of its own that a second click finds - a link, not a script',
	preg_match( '/<a id="admin-user-follow"[^>]* href="\[\[\/nino\/dir\]\]\/_admin\/\?follow"[^>]* target="nino-follow"[^>]* rel="opener"[^>]*>/', $indexTemplate ) === 1
	&& preg_match( '/<a id="admin-user-follow"[^>]* title="\[\[[^\]]+\]\]"/', $indexTemplate ) === 1 );
// The word an action of the rail shows, and what names it: an element's attributes, its inner markup and its text without the symbol
$railAction = static function( string $template, string $tag, string $id ): ?array {
	if( preg_match( '/<'. $tag. '\b([^>]* id="'. $id. '"[^>]*)>(.*?)<\/'. $tag. '>/s', $template, $found ) !== 1 )
		return null;
	preg_match( '/ title="(\[\[[^\]]+\]\])"/', $found[1], $title );
	return [ 'attributes' => $found[1], 'title' => $title[1] ?? '', 'aria' => str_contains( $found[1], ' aria-label=' ), 'inner' => $found[2], 'text' => trim( strip_tags( preg_replace( '/<svg\b.*?<\/svg>/s', '', $found[2] ) ) ) ];
};
$followLink = $railAction( $indexTemplate, 'a', 'admin-user-follow' );
$logoutButton = $railAction( $indexTemplate, 'button', 'admin-user-logout' );
$accountButton = $railAction( $indexTemplate, 'button', 'admin-nav-ui-toggle' );
check( 'the link to the website says its word - the name a person reads is the name it has, which has no aria-label to differ from it - with the symbol of a window beside it that is no name, and its title is the sentence that says what it does',
	$followLink !== null && $followLink['text'] === '[[/_admin/follow/label/view]]' && $followLink['aria'] === false && substr_count( $followLink['inner'], '<svg' ) === 1 && str_contains( $followLink['inner'], 'aria-hidden="true"' )
	&& $followLink['title'] === '[[/_admin/follow/hint/open]]' );
check( '"Log out" is a button with its word and a symbol that is no name, the last thing of the account menu, red by the danger class, and the script finds it by its id',
	$logoutButton !== null && $logoutButton['text'] === '[[/_admin/user/logout]]' && $logoutButton['aria'] === false && substr_count( $logoutButton['inner'], '<svg' ) === 1 && str_contains( $logoutButton['inner'], 'aria-hidden="true"' )
	&& preg_match( '/ class="[^"]*\bnino-admin-rail-danger\b[^"]*"/', $logoutButton['attributes'] ) === 1 && str_contains( $logoutButton['attributes'], 'type="button"' )
	&& preg_match( '/id="admin-nav-ui-menu"[^>]*>.*id="admin-user-logout"(?:(?!<\/button>).)*<\/button>\s*<\/div>\s*<\/div>\s*\[\[\/_admin\/worklocale\/rail\]\]/s', $indexTemplate ) === 1 );
$commandsButton = $railAction( $indexTemplate, 'button', 'admin-user-commands' );
check( '"Commands" is a button of the account menu before the way out, with the word of the palette and the key as a kbd the script fills in, and the script finds both by their ids',
	$commandsButton !== null && str_contains( $commandsButton['attributes'], 'type="button"' ) && $commandsButton['aria'] === false
	&& str_starts_with( $commandsButton['inner'], '<span>[[/_admin/palette/title]]</span>' ) && substr_count( $commandsButton['inner'], '<kbd id="admin-user-commands-key"></kbd>' ) === 1
	&& preg_match( '/id="admin-nav-ui-menu"[^>]*>.*id="admin-user-commands".*id="admin-user-logout"/s', $indexTemplate ) === 1 );
check( 'the account button holds the round with the first letter, the address as its text - the name the button has, so it has no aria-label - and a chevron; the address is the span the scripts read, once, as the fill of the account says it',
	$accountButton !== null && $accountButton['aria'] === false && str_contains( $accountButton['attributes'], 'aria-expanded="false"' ) && str_contains( $accountButton['attributes'], 'aria-haspopup' ) === false
	&& str_contains( $accountButton['inner'], '<span class="admin-user-initial" aria-hidden="true">[[/_admin/user/initial]]</span>' ) && substr_count( $accountButton['inner'], 'id="admin-user-email"' ) === 1
	&& str_contains( $accountButton['inner'], '<span id="admin-user-email">[[/nino/auth/user]]</span>' ) );
// A target of 24 px, the floor of the pointer (WCAG 2.2 SC 2.5.8): a rule of the stylesheet gives the minimum height as a token whose value is read from the stylesheet itself
$railCss = (string) file_get_contents( dirname( __DIR__ ). '/_admin/assets/style.css' );
$targetOf = static function( string $selector ) use ( $railCss ): float {
	if( preg_match( '/(?:^|\n)'. preg_quote( $selector, '/' ). '\s*\{([^}]*)\}/', $railCss, $rule ) !== 1 || preg_match( '/\bmin-height:\s*var\((--[a-z-]+)\)/', $rule[1], $token ) !== 1
		|| preg_match( '/\s'. preg_quote( $token[1], '/' ). ':\s*(\d*\.?\d+)px;/', $railCss, $size ) !== 1 )
		return 0.0;
	return (float) $size[1];
};
check( 'the link to the website, the account button with the three buttons of the appearance, the commands and the way out are each a target of at least 24 px',
	$targetOf( '#admin-user-follow' ) >= 24 && $targetOf( "#admin-nav-ui-toggle,\n#admin-appearance button" ) >= 24 && $targetOf( '#admin-user-logout' ) >= 24 && $targetOf( '#admin-user-commands' ) >= 24 );
check( 'the settings button has a title as well as its name',
	preg_match( '/<button\b[^>]* id="admin-nav-ui-toggle"[^>]* title="\[\[\/_admin\/user\/settings\]\]"/', $indexTemplate ) === 1 );
check( 'an empty mode chip is not drawn, in the design system and on the folded rail',
	preg_match( '/:where\(\.nino-admin\) \.nino-admin-mode-chip:empty\s*\{\s*display: none;/', $railCss ) === 1
	&& preg_match( '/--folded \.nino-admin-rail-head > \.nino-admin-mode-chip:empty\s*\{\s*display: none;/', $railCss ) === 1 );
check( 'the name of the project is what gives way to a narrow place: the brand row and its copy may shrink below what they hold, and the name is one line that ends in an ellipsis - so the rail, on a phone the bar, is never wider than the window',
	preg_match( '/#admin-page-wrap \.nino-admin-rail-head > \.admin-brand,\s*#admin-page-wrap \.nino-admin-brand-copy \{\s*min-width: 0;/', $railCss ) === 1
	&& preg_match( '/#admin-page-wrap \.nino-admin-brand-copy > strong \{[^}]*overflow: hidden;[^}]*text-overflow: ellipsis;[^}]*white-space: nowrap;/s', $railCss ) === 1
	&& preg_match( '/@media \(max-width: 38rem\) \{\s*#admin-page-wrap \.nino-admin-rail-head > \.admin-brand \{\s*flex-shrink: 0;/', $railCss ) === 0 );
check( 'below the sidebar the head gives its children to the bar: the notice and the chip are rows of the bar, under the brand row that holds the account, and the head is no row that the account follows',
	preg_match( '/@media \(max-width: 63\.999rem\) \{\s*#admin-page-wrap \.nino-admin-rail \{\s*display: grid;.*?#admin-page-wrap \.nino-admin-rail-head \{\s*display: contents;/s', $railCss ) === 1
	&& preg_match( '/#admin-page-wrap \.nino-admin-rail-head > #admin-rail-notice \{\s*grid-column: 1 \/ -1;/', $railCss ) === 1 );
check( 'the account is the last row of the rail: the list takes the room that is left and the account does not grow, and on the desktop the head has no gap between the brand row and what stands under it',
	preg_match( '/\.nino-admin \.nino-admin-nav \{\s*flex: 1 1 auto;/', $railCss ) === 1 && preg_match( '/\.nino-admin \.nino-admin-rail-user \{\s*flex: 0 0 auto;/', $railCss ) === 1
	&& preg_match( '/@media \(min-width: 64rem\) \{\s*#admin-page-wrap \.nino-admin-rail \{[^}]*\}\s*#admin-page-wrap \.nino-admin-rail-head \{\s*gap: 0;/', $railCss ) === 1 );
preg_match_all( '/\[\[(\/_admin\/follow\/[a-z\/-]+)\]\]/', $followTemplate. $indexTemplate, $followKeys );
foreach( [ 'en_US', 'de_DE' ] as $locale ) {
	$followFills = (array) include dirname( __DIR__ ). '/_admin/text/'. $locale. '.php';
	// What the templates ask for, and the two words the script asks for in the bar
	$followAsked = array_unique( array_merge( $followKeys[1], [ '/_admin/follow/label/switch', '/_admin/follow/hint/switch' ] ) );
	$followMissing = array_filter( $followAsked, static fn( string $key ): bool => $key !== '/_admin/follow/uri' && trim( (string) ( $followFills['[['. $key. ']]'] ?? '' ) ) === '' );
	check( $locale. ': every word the follow window asks for is there, in the templates and in the script', $followKeys[1] !== [] && $followMissing === [] );
}
check( 'init bundles every panel script, the module\'s included, after the shell\'s own', in_array( '/app/Dummy/assets/admin.js', $withModule['/nino/html/assets']['/_admin/.cache/script.js'], true ) === true && in_array( '/_nino/Nino/Modules/Navigation/assets/admin.js', $withModule['/nino/html/assets']['/_admin/.cache/script.js'], true ) === true && $withModule['/nino/html/assets']['/_admin/.cache/script.js'][0] === '/_nino/Nino.js' );
check( 'and every panel stylesheet', in_array( '/app/Dummy/assets/admin.css', $withModule['/nino/html/assets']['/_admin/.cache/style.css'], true ) === true );
// The login page is no workbench: the blocks the panels are built with
// (Nino.admin.js) are in its bundle, for its two fields, and no panel's script is
check( 'the login bundle is the framework, the blocks its two fields are drawn with and the login shell - no panel', $withModule['/nino/html/assets']['/_admin/.cache/login.js'] === [ '/_nino/Nino.js', '/_admin/assets/Nino.admin.js', '/_admin/assets/login.js' ] );
// The registry the form panels report to (Nino.admin.dirty) is defined by the
// shell script, and every panel registers when its own file loads - so the shell
// script has to come first in the bundle, and the design system's primitives
// (the question's dialog) before it
$scriptBundle = $withModule['/nino/html/assets']['/_admin/.cache/script.js'];
$bundlePositions = array_flip( $scriptBundle );
$registers = [];
foreach( $scriptBundle as $file ) {
	if( str_contains( $file, '/Modules/' ) === true && preg_match( '/Nino\.admin\.dirty\.(?:register|watchForm)\(/', (string) file_get_contents( dirname( __DIR__ ). $file ) ) === 1 )
		$registers[] = $file;
}
check( 'the shell\'s registry is bundled before every panel script that registers with it', count( $registers ) >= 13
	&& isset( $bundlePositions['/_admin/assets/Nino.admin.js'], $bundlePositions['/_admin/assets/script.js'] ) === true
	&& $bundlePositions['/_admin/assets/Nino.admin.js'] < $bundlePositions['/_admin/assets/script.js']
	&& array_filter( $registers, static fn( string $file ): bool => $bundlePositions[$file] < $bundlePositions['/_admin/assets/script.js'] ) === [] );
// A fill is parsed as a fill key wherever square brackets appear in its value,
// so the JSON refusal carries none (docs/recipes/admin-panel.md, "Designing an
// admin frontend")
foreach( [ 'en_US', 'de_DE' ] as $locale ) {
	$elementFills = (array) include dirname( __DIR__ ). '/_admin/Nino/Modules/Elements/text/'. $locale. '.php';
	check( $locale. ': the Elements form words its refusals in fills - a sentence with the name of the field and what is expected of it - the JSON one without bracket characters',
		isset( $elementFills['[[/_admin/elements/error/invalid]]'], $elementFills['[[/_admin/elements/expect/json]]'] ) === true
		&& preg_match( '/[\[\]]/', $elementFills['[[/_admin/elements/expect/json]]'] ) === 0
		&& substr_count( $elementFills['[[/_admin/elements/error/invalid]]'], '%s' ) === 2 );
}
check( 'the nav and the panes reach the template as fills', str_contains( \Nino\Html::renderTextfill( $withModule, '/_admin/nav' ), 'data-panel="dummy"' ) === true && str_contains( \Nino\Html::renderTextfill( $withModule, '/_admin/panes' ), 'id="dummy-list"' ) === true );

[ $status, $body ] = ninoCall( $withModule, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'dummy/list' );
check( 'handlePost dispatches the module\'s action', $status === 200 && ( $body['dummies'] ?? null ) === 3 );

/*	What the kernel itself requires before it hands an action on: an account. A
	page of the site gives its visitor a session token, so the token alone proves
	nothing; an action that forgets guardPerm() is then open to every signed-in
	account and to nobody else. The permission stays the action's to check	*/
$probeApp = $appData;
$probeApp['/nino/modules'] = [ 'AdminSmokeProbeModule' ];
ninoUser( $probeApp, 'probe-editor@example.com', [] );

[ $status, $body ] = ninoCall( $probeApp, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'probe/run' );
check( 'an action that checks nothing runs for a signed-in account without any permission - the permission is the action\'s to check', $status === 200 && AdminSmokeProbePanel::$ran === 1 );

\Nino\Auth::logoutUser( $probeApp );
[ $status, $body ] = ninoCall( $probeApp, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'probe/run' );
check( 'the same action is not called without a session: the answer guard() gives, and nothing ran', $status === 401 && ( $body['code'] ?? '' ) === 'session' && AdminSmokeProbePanel::$ran === 1 );

$guarded = $probeApp;
[ $guardStatus, $guardBody ] = ninoCall( $guarded, [ \Nino\Modules\Config\Admin::class, 'apiList' ] );
check( '...which is the answer a guarded action gives without a session', $guardStatus === $status && ( $guardBody['code'] ?? '' ) === ( $body['code'] ?? 'x' ) && $guardBody === $body );

// Every action there is, in the kernel's registry and the probe's: none answers a request without a session but with 401
$anonymous = [];
foreach( array_keys( \Nino\Admin\Admin::actions( $probeApp ) ) as $actionName ) {
	[ $actionStatus, $actionBody ] = ninoCall( $probeApp, [ \Nino\Admin\Admin::class, 'handlePost' ], [], $actionName );
	if( $actionStatus !== 401 || ( $actionBody['code'] ?? '' ) !== 'session' )
		$anonymous[] = $actionName;
}
check( 'no action of the registry answers a request without a session but with 401', count( \Nino\Admin\Admin::actions( $probeApp ) ) > 50 && $anonymous === [] && AdminSmokeProbePanel::$ran === 1 );

// An action that is no action is the unknown one for everybody - the registry is asked first
[ $status ] = ninoCall( $probeApp, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'no/such-action' );
check( '...and a name no panel registered stays the 404 it is', $status === 404 );

// The refusal is announced like any answer of an action
$announced = new ArrayObject();
\Nino\Callbacks::registerCallback( $probeApp, '/nino/admin/action', static function( array &$appData, array &$event ) use ( $announced ): void { $announced[] = $event['status']. ':'. $event['action']; } );
ninoCall( $probeApp, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'probe/run' );
check( '...and it is announced with its status, like every answer of an action', $announced->getArrayCopy() === [ '401:probe/run' ] );

/*	The registry keeps a panel whatever actions it names - only a taken uri
	drops one - so a name two panels claim is settled by the action map. The
	Shadow panel comes ahead of the panels whose actions it names: if the
	order of the rail settled it, it would dispatch both names it claims	*/
$shadowed = $appData;
$shadowed['/nino/modules'] = [ 'AdminSmokeShadowModule' ];
$shadowPanels = \Nino\Admin\Admin::allPanels( $shadowed );
$shadowOrder = array_keys( $shadowPanels );
check( 'a module panel naming actions of the tool\'s own panels is kept, ahead of them in the registry', ( $shadowPanels['shadow']['class'] ?? '' ) === 'AdminSmokeShadowPanel'
	&& array_search( 'shadow', $shadowOrder, true ) < array_search( 'users', $shadowOrder, true )
	&& array_search( 'shadow', $shadowOrder, true ) < array_search( 'config', $shadowOrder, true ) );

$shadowActions = \Nino\Admin\Admin::actions( $shadowed );
[ $status, $body ] = ninoCall( $shadowed, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'config/list' );
[ , $coreBody ] = callDev( $appData, \Nino\Modules\Config\Admin::class, 'apiList' );
check( 'a core action can not be taken over by a module reusing its name', $shadowActions['config/list'] === [ \Nino\Modules\Config\Admin::class, 'apiList' ]
	&& $shadowActions['roles/list'] === [ \Nino\Modules\Users\Roles::class, 'apiList' ]
	&& $status === 200 && $body === $coreBody );

$withoutModule = $appData;
$withoutModule['/nino/modules'] = [];
[ $status ] = ninoCall( $withoutModule, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'navs/list' );
check( 'with the Navigation module off, navs/list is an unknown action and the panel is gone', $status === 404 && isset( \Nino\Admin\Admin::panels( $withoutModule )['navs'] ) === false );

/*	The first claim of a uri stands, and the claims are made in an order of their own: the tool's panels, then the panels
	of the kernel's own modules, then the others as the module list has them. A module standing before Navigation, Form or
	Maintenance in that list does not get the uri of their screens, and the module list can put it there: it is a file	*/
foreach( [ 'navs' => '\\Nino\\Modules\\Navigation', 'submissions' => '\\Nino\\Modules\\Form', 'maintenance' => '\\Nino\\Modules\\Maintenance' ] as $kernelUri => $kernelModule ) {

	AdminSmokeKernelClaimPanel::$uri = $kernelUri;
	$kernelClaim = $appData;
	unset( $kernelClaim['./_admin/panels'] );
	$kernelClaim['/nino/modules'] = [ 'AdminSmokeKernelClaimModule', $kernelModule ];

	ninoWarnings();
	$kernelClaimPanels = \Nino\Admin\Admin::panels( $kernelClaim );
	$kernelClaimWarnings = ninoWarnings();

	check( 'a module before '. ltrim( $kernelModule, '\\' ). ' in the module list does not take '. $kernelUri. ': the kernel\'s panel keeps the uri, the claim is dropped with the warning that names both',
		( $kernelClaimPanels[$kernelUri]['class'] ?? '' ) === ltrim( $kernelModule, '\\' ). '\\Admin'
		&& in_array( 'AdminSmokeKernelClaimPanel', array_column( \Nino\Admin\Admin::allPanels( $kernelClaim ), 'class' ), true ) === false
		&& count( $kernelClaimWarnings ) === 1 && str_contains( $kernelClaimWarnings[0], 'AdminSmokeKernelClaimPanel' ) === true && str_contains( $kernelClaimWarnings[0], ltrim( $kernelModule, '\\' ). '\\Admin' ) === true );
}

foreach( [ [ 'A', 'B' ], [ 'B', 'A' ] ] as [ $firstClaim, $secondClaim ] ) {

	$twoClaims = $appData;
	unset( $twoClaims['./_admin/panels'] );
	$twoClaims['/nino/modules'] = [ 'AdminSmokeClaimModule'. $firstClaim, 'AdminSmokeClaimModule'. $secondClaim ];

	ninoWarnings();
	$twoClaimsPanels = \Nino\Admin\Admin::panels( $twoClaims );
	$twoClaimsWarnings = ninoWarnings();

	check( 'two modules wanting one new uri: the first of the module list keeps it ('. $firstClaim. ' before '. $secondClaim. '), the other is dropped with a warning',
		( $twoClaimsPanels['claimed']['class'] ?? '' ) === 'AdminSmokeClaimPanel'. $firstClaim
		&& count( array_filter( $twoClaimsPanels, static fn( array $panel ): bool => $panel['class'] === 'AdminSmokeClaimPanel'. $secondClaim ) ) === 0
		&& count( array_filter( $twoClaimsWarnings, static fn( string $m ): bool => str_contains( $m, 'AdminSmokeClaimPanel'. $secondClaim ) && str_contains( $m, 'already taken by AdminSmokeClaimPanel'. $firstClaim ) ) ) === 1 );
}

// What the registry keeps of the answers of a panel a project brings, and
// what the rail, the panes, the dashboard and the roles form make of it
$withProject = $appData;
$withProject['/nino/modules'] = [ 'AdminSmokeProjectModule' ];

$projectRegistry = \Nino\Admin\Admin::panels( $withProject );
check( 'a class without actions()/nav() is dropped rather than breaking the tool', in_array( 'NoSuchClassAtAll', array_column( $projectRegistry, 'class' ), true ) === false );
check( 'only well-formed mount ids survive panes()', $projectRegistry['project']['panes'] === [ 'project-list', 'project-form' ] );
check( 'only project-relative .js/.css paths survive assets() - no traversal, no bare names', $projectRegistry['project']['assets'] === [ '/app/Project/assets/project.js', '/app/Project/assets/project.css' ] );
check( 'the module panel is visible to an account holding its perm', isset( \Nino\Admin\Admin::visiblePanels( $withProject )['project'] ) === true );

$projectNav = \Nino\Admin\Admin::navHtml( $withProject );
check( 'a literal label is escaped for html and against the fill syntax', str_contains( $projectNav, 'Project &lt;Panel&gt;' ) === true );

$projectPanes = \Nino\Admin\Admin::panesHtml( $withProject );
check( 'every pane starts hidden, names its layout, opens with the head that names the panel and carries its mount points', str_contains( $projectPanes, '<div id="admin-content-project" data-panel="project" data-layout="page" hidden><div class="admin-panel-head"><h2 class="admin-panel-title">Project &lt;Panel&gt;</h2><div class="admin-panel-actions"></div></div><div id="project-list"></div><div id="project-form"></div></div>' ) === true );

[ , $body ] = ninoCall( $withProject, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'dashboard/summary' );
$projectTile = array_values( array_filter( $body['tiles'] ?? [], fn( array $tile ): bool => $tile['panel'] === 'project' ) )[0] ?? null;
check( 'the panel\'s summary() becomes a dashboard tile', $projectTile === [ 'panel' => 'project', 'value' => '7', 'label' => 'Projects', 'kind' => 'stock' ] );

$permOptions = \Nino\Modules\Users\Admin::permOptions( $withProject );
check( 'the panel\'s perm() is assignable to a role, under its nav label and in its group', in_array( [ 'perm' => AdminSmokeProjectPanel::PERM, 'label' => 'Project <Panel>', 'group' => 'content', 'offered' => true ], $permOptions, true ) === true );

/*	Nothing says a request carries strings. Every one of these used to be
	a 500: 'action[]=x' is an "Illegal offset type in isset" in the
	dispatcher, 'data[]=x' a TypeError in json_decode(), and '?locale[]=x'
	an "Array to string conversion" - a level the runtime treats as fatal
	(see \Nino\Runtime::NON_FATAL_LEVELS). Two of them are reachable
	without signing in, and postData() is what recovery.php reads its
	password through.

	The harness records every warning and the dummy panels of this suite
	raise plenty of their own on the way, so the ones read here are those
	of these three calls - and only the one they would raise is asked for	*/
ninoWarnings();

$request = [ '/nino/http/response' => [ 'statusCode' => 200 ] ];
$_POST['action'] = [ 'dummy/list' ];
$_POST['data'] = json_encode( [] );
\Nino\Admin\Admin::handlePost( $withModule, $request );
check( 'an array-shaped action is answered as unknown, not raised at', $request['/nino/http/response']['statusCode'] === 404 );

$request = [ '/nino/http/response' => [ 'statusCode' => 200 ] ];
$_POST['action'] = 'dummy/list';
$_POST['data'] = [ 'x' ];
\Nino\Admin\Admin::handlePost( $withModule, $request );
check( 'an array-shaped data field reads as no data, not as a 500', $request['/nino/http/response']['statusCode'] === 200 );
check( '...and postData() answers the empty array it promises', \Nino\Admin\Admin::postData() === [] );

$_POST['data'] = json_encode( [] );
// What the two posts above raised, kept apart from what the query raises below
$postWarnings = ninoWarnings();

// The query is read in init(), which handleGet() does not call. The copy's native
// language is the second one and the session remembers no choice, so the default
// is not the locale the array holds - a read of it would show
$arrayLocale = $appData;
$arrayLocale['/nino/locales/native'] = 'en_US';
\Nino\Runtime::unsetSessionValue( $arrayLocale, './admin/locale' );
$_GET['locale'] = [ 'de_DE' ];
\Nino\Admin\Admin::init( $arrayLocale );
unset( $_GET['locale'] );
$localeWarnings = ninoWarnings();

$conversions = static fn( array $warnings ): array => array_filter( $warnings, static fn( string $message ): bool => str_contains( $message, 'Array to string conversion' ) );
check( 'an array-shaped ?locale is ignored rather than cast', \Nino\Locales::getCurrentLocale( $arrayLocale ) === 'en_US'
	&& \Nino\Runtime::getSessionValue( $arrayLocale, './admin/locale', '' ) === '' && $conversions( $localeWarnings ) === [] );
check( 'none of the three raised an "Array to string conversion" on the way', $conversions( array_merge( $postWarnings, $localeWarnings ) ) === [] );

// The language the workbench speaks and the one a panel edits in are two values, and neither is the visitor's own: ?locale= sets
// the interface language and nothing else, and the request renders in it without writing it into the visitor's session
$apart = $appData;
foreach( [ './admin/locale', './admin/content-locale', './nino/locales/current' ] as $sessionKey )
	\Nino\Runtime::unsetSessionValue( $apart, $sessionKey );
$_GET['locale'] = 'en_US';
\Nino\Admin\Admin::init( $apart );
unset( $_GET['locale'] );
check( '?locale= sets the interface language, which the workbench renders in for the request',
	\Nino\Runtime::getSessionValue( $apart, './admin/locale', '' ) === 'en_US' && \Nino\Admin\Admin::sessionLocale( $apart ) === 'en_US' && \Nino\Locales::getCurrentLocale( $apart ) === 'en_US' );
check( '...and nothing else: the working language is still the native one, and the visitor\'s own locale was never written',
	\Nino\Admin\Admin::contentLocale( $apart ) === $apart['/nino/locales/native'] && \Nino\Runtime::getSessionValue( $apart, './admin/content-locale', 'unwritten' ) === 'unwritten'
	&& \Nino\Runtime::getSessionValue( $apart, './nino/locales/current', 'unwritten' ) === 'unwritten' );
\Nino\Runtime::unsetSessionValue( $apart, './admin/locale' );

// The language content is edited in is chosen once, in the account area of the rail: the page carries it with the native language and the
// names of the languages for the script (Nino.admin.workLocale), and the two selects only where there is more than one language to choose
$workPage = static function( array $state ): array {
	$request = [ '/nino/http/response' => [ 'statusCode' => 200, 'body' => '[template /_admin/templates/page-index]' ] ];
	\Nino\Admin\Admin::handleGet( $state, $request );
	return [
		'current'	=> \Nino\Html::renderTextfill( $state, '/_admin/worklocale/current' ),
		'native'	=> \Nino\Html::renderTextfill( $state, '/_admin/worklocale/native' ),
		'raw'			=> \Nino\Html::renderTextfill( $state, '/_admin/worklocale/locales' ),
		'locales'	=> json_decode( html_entity_decode( \Nino\Html::renderTextfill( $state, '/_admin/worklocale/locales' ), ENT_QUOTES | ENT_HTML5 ), true ),
		'rail'		=> \Nino\Html::renderTextfill( $state, '/_admin/worklocale/rail' ),
		'menu'		=> \Nino\Html::renderTextfill( $state, '/_admin/worklocale/menu' ),
	];
};
$two = $apart;
// The languages that have a text file, as getTextLocales() keeps its answer for the request: the second is one the website does not serve
$two['./nino/locales/text'] = [ 'de_DE', 'en_US', 'it_IT' ];
\Nino\Runtime::unsetSessionValue( $two, './admin/content-locale' );
$twoPage = $workPage( $two );
check( 'the page starts the working language on the native one of the project, whatever language the interface speaks',
	$twoPage['current'] === $two['/nino/locales/native'] && $twoPage['native'] === $two['/nino/locales/native'] );
\Nino\Runtime::setSessionValue( $two, './admin/content-locale', 'en_US' );
check( '...and on the one the session holds once a language was chosen', $workPage( $two )['current'] === 'en_US' );
check( '...the languages it offers are the ones that have a text file, each with a name, and say whether the website serves it',
	array_column( $twoPage['locales'], 'locale' ) === [ 'de_DE', 'en_US', 'it_IT' ] && array_filter( $twoPage['locales'], static fn( array $entry ): bool => $entry['name'] === '' || is_bool( $entry['active'] ) === false ) === []
	&& array_column( $twoPage['locales'], 'active', 'locale' )['it_IT'] === false && array_column( $twoPage['locales'], 'active', 'locale' )['de_DE'] === true );
$named = $two;
\Nino\Html::addFills( $named, [ '[[/_nino/locale/en_US/name]]' => 'English [US]' ], '*' );
$nameOf = static fn( array $state, string $locale ): string => array_column( \Nino\Admin\Admin::workLocales( $state ), 'name', 'locale' )[$locale] ?? '';
check( 'a language is named as the project names it for its own picker, in the language\'s own name where the project gave none, and by its code where nothing knows it',
	$nameOf( $named, 'en_US' ) === 'English [US]' && $nameOf( $two, 'de_DE' ) === \Nino\Locales::ENDONYMS['de_DE'] && array_column( \Nino\Admin\Admin::workLocales( $two ), 'locale' ) !== [] );
// A name is the project's own text: it stands in an attribute of the shell root, in the page as it is, and read by nobody
$hostile = $two;
\Nino\Html::addFills( $hostile, [ '[[/_nino/locale/en_US/name]]' => 'E "x" <b>[[/nino/dir]]</b>' ], '*' );
$hostileRaw = $workPage( $hostile )['raw'];
check( 'a language name with quotes, a tag and a shortcode stays text in the attribute: no quote, angle or opening bracket of it is raw, and it reads back as it was',
	preg_match( '/[\["<>]/', $hostileRaw ) === 0 && array_column( json_decode( html_entity_decode( $hostileRaw, ENT_QUOTES | ENT_HTML5 ), true ), 'name', 'locale' )['en_US'] === 'E "x" <b>[[/nino/dir]]</b>' );
check( 'both selects stand on the page for a project of more than one language - the rail\'s with its word, the menu\'s - and each is a bare select for the script to fill',
	count( $twoPage['locales'] ) > 1 && substr_count( $twoPage['rail'], '<select' ) === 1 && substr_count( $twoPage['menu'], '<select' ) === 1
	&& str_contains( $twoPage['rail'], 'data-worklocale' ) && str_contains( $twoPage['menu'], 'data-worklocale' ) && str_contains( $twoPage['rail'], '<option' ) === false );
$one = $two;
$one[ './nino/locales/text' ] = [ $one['/nino/locales/native'] ];
$onePage = $workPage( $one );
$signedOut = $two;
\Nino\Runtime::setSessionValue( $signedOut, './admin/content-locale', 'en_US' );
\Nino\Auth::logoutUser( $signedOut );
$outPage = [ '/nino/http/response' => [ 'statusCode' => 200, 'body' => '[template /_admin/templates/page-index]' ] ];
\Nino\Admin\Admin::handleGet( $signedOut, $outPage );
check( 'the login page is what a signed-out visitor gets, and the working language the last sign-in chose is gone with it: the next one starts on the native language',
	str_contains( $outPage['/nino/http/response']['body'], 'page-login' ) && \Nino\Admin\Admin::contentLocale( $signedOut ) === $signedOut['/nino/locales/native']
	&& \Nino\Runtime::getSessionValue( $signedOut, './admin/content-locale', 'unwritten' ) === 'unwritten' );
check( 'a project of one language has no select at all, and the page still names the language', $onePage['rail'] === '' && $onePage['menu'] === '' && count( $onePage['locales'] ) === 1 );
check( 'the template carries the language, the native one and the names on the shell root, and the choice stands once at the foot of the rail - under the account button, after the list - and once in the account menu, before the way out',
	preg_match( '/<div id="admin-page-wrap"[^>]* data-work-locale="\[\[\/_admin\/worklocale\/current\]\]"[^>]* data-native-locale="\[\[\/_admin\/worklocale\/native\]\]"[^>]* data-locales="\[\[\/_admin\/worklocale\/locales\]\]"/', $indexTemplate ) === 1
	&& substr_count( $indexTemplate, '[[/_admin/worklocale/rail]]' ) === 1 && substr_count( $indexTemplate, '[[/_admin/worklocale/menu]]' ) === 1
	&& strpos( $indexTemplate, '[[/_admin/worklocale/rail]]' ) > strpos( $indexTemplate, '</nav>' ) && strpos( $indexTemplate, '[[/_admin/worklocale/rail]]' ) > strpos( $indexTemplate, 'id="admin-user-logout"' )
	&& strpos( $indexTemplate, '[[/_admin/worklocale/menu]]' ) > strpos( $indexTemplate, 'id="admin-nav-ui-menu"' ) && strpos( $indexTemplate, '[[/_admin/worklocale/menu]]' ) < strpos( $indexTemplate, 'id="admin-user-logout"' ) );
$railCss = (string) file_get_contents( dirname( __DIR__ ). '/_admin/assets/style.css' );
check( 'the stylesheet shows one of the two choices: the rail\'s only while the rail is open on a screen that has one, the menu\'s everywhere else - and the account button stays when the rail is folded, since its menu holds the choice then',
	preg_match( '/#admin-page-wrap \.nino-admin-worklocale--rail\s*\{\s*display:\s*none;/', $railCss ) === 1
	&& preg_match( '/@media \(min-width: 64rem\) \{.*?#admin-page-wrap:not\(\.nino-admin-shell--folded\) #admin-user \.nino-admin-worklocale--rail\s*\{\s*display:\s*flex;/s', $railCss ) === 1
	&& preg_match( '/#admin-page-wrap:not\(\.nino-admin-shell--folded\) \.nino-admin-worklocale--menu\s*\{\s*display:\s*none;/', $railCss ) === 1
	&& preg_match( '/#admin-page-wrap\.nino-admin-shell--folded #admin-nav-ui-toggle \{[^}]*justify-content: center;/', $railCss ) === 1
	&& preg_match( '/#admin-page-wrap\.nino-admin-shell--folded #admin-user-email \{\s*position: absolute;/', $railCss ) === 1 );
check( 'the two words are told apart in both interface languages: "Edit content in" is not the interface language\'s word',
	array_map( static fn( string $locale ): bool => ( $fills = require dirname( __DIR__ ). '/_admin/text/'. $locale. '.php' ) && ( $fills['[[/_admin/label/worklocale]]'] ?? '' ) !== '' && $fills['[[/_admin/label/worklocale]]'] !== $fills['[[/_admin/label/language]]'], [ 'de_DE', 'en_US' ] ) === [ true, true ] );

// The shell says the language its words are in - the interface language where the workbench has words of it, English where it has none - and not the
// tag the website writes into its pages, which belongs to the website
$shellHead = (string) file_get_contents( dirname( __DIR__ ). '/_admin/templates/html-header.tpl' );
$shellTag = static function( array $shellApp, string $interface ) use ( $shellHead ): string {
	\Nino\Runtime::setSessionValue( $shellApp, './admin/locale', $interface );
	\Nino\Admin\Admin::init( $shellApp );
	\Nino\Html::addFills( $shellApp, [ '[[/project/website/html/lang]]' => 'xx' ], '*' );
	return preg_match( '/<html lang="([^"]*)"/', \Nino\Html::renderHtml( $shellApp, $shellHead ), $found ) === 1 ? $found[1] : '';
};
$shellApp = $appData;
$shellApp['/nino/locales/available'] = [ 'de_DE', 'en_US', 'xx_XX' ];
$shellApp['./nino/filesystem/path'] = dirname( __DIR__ );
check( 'the shell is drawn in the tag of the interface language, whatever tag the website has', $shellTag( $shellApp, 'de_DE' ) === 'de-DE' && $shellTag( $shellApp, 'en_US' ) === 'en-US' );
check( '...and in English where the workbench has no words of the language: the words it shows are English ones', $shellTag( $shellApp, 'xx_XX' ) === 'en-US'
	&& \Nino\Admin\Admin::textLocale( $shellApp, '/_admin/text', 'xx_XX' ) === 'en_US' && \Nino\Admin\Admin::textLocale( $shellApp, '/_admin/text', 'de_DE' ) === 'de_DE' );
\Nino\Runtime::unsetSessionValue( $apart, './admin/locale' );

echo "\n";


// --- The workbench's one reaction point -----------------------------------
//
// A panel declares what it is (see Panels); this says what just happened in
// the tool, so a module can attach without owning the panel the action
// belongs to. Notification only - the action has already answered.

echo "'/nino/admin/action' - a module watching what the workbench does\n";

// The type the element actions below are posted for - the element content
// section of admin-elements-smoke.php makes the same
file_put_contents( $sandbox. '/private/elements/contenttype.php', '<?php return [
	\'title\'	=> \'Content Type\',
	\'model\'	=> [
		\'title\'	=> [ \'type\' => \'string\', \'locale\' => true ],
		\'views\'	=> [ \'type\' => \'integer\', \'default\' => 0 ],
	],
];' );

$lockoutPath	= \Nino\Filesystem::CONTENT_DIR. '/.auth/lockout.json';
$resetLockout	= static function() use ( &$appData, $lockoutPath ): void {
	\Nino\Filesystem::putFileContent( $appData, $lockoutPath, [ 'tries' => 0, 'until' => 0 ] );
	unset( $appData['./nino/filesystem/cache'][$lockoutPath] );
};

// A recovery secret to post a wrong old password against
\Nino\Admin\Recovery::set( $appData, 'the real password' );

$seen = [];
\Nino\Callbacks::registerCallback( $appData, '/nino/admin/action', function( array &$appData, array &$event ) use ( &$seen ): void {
	$seen[] = $event;
} );

ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [ 'type' => 'contenttype' ], 'elements/list' );

check( 'a dispatched action reaches a listener', count( $seen ) === 1 );
check( '...naming the action and the panel that handled it', ( $seen[0]['action'] ?? '' ) === 'elements/list' && ( $seen[0]['panel'] ?? '' ) === \Nino\Modules\Elements\Admin::class );
check( '...the account behind it', ( $seen[0]['user'] ?? '' ) === 'dev@example.com' );
check( '...what was posted', ( $seen[0]['data']['type'] ?? '' ) === 'contenttype' );
check( '...and the status it answered with', ( $seen[0]['status'] ?? 0 ) === 200 );

// The failures are the half the activity log leaves out, and the half a module
// watching for someone probing a panel actually wants
ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [ 'type' => 'nope', 'uri' => 'nope' ], 'elements/get' );
check( 'a failed action reaches it too, with its status', count( $seen ) === 2 && ( $seen[1]['status'] ?? 0 ) !== 200 );

// Nothing ran, so there is nothing to announce
ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'no/such-action' );
check( 'an action no panel registered announces nothing', count( $seen ) === 2 );

// The listener is handed a description, not the request: a panel's answer is
// already written, and a listener that could rewrite it would be a veto with
// no gate in front of it
\Nino\Callbacks::registerCallback( $appData, '/nino/admin/action', function( array &$appData, array &$event ): void {
	// Both shapes: the flat one this event has, and the one it would have if
	// the request itself were ever handed over by reference
	$event['status'] = 500;
	$event['/nino/http/response']['statusCode'] = 500;
	$event['body'] = [ 'error' => 'rewritten' ];
} );
[ $status ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [ 'type' => 'contenttype' ], 'elements/list' );
check( 'a listener cannot change the answer the panel already gave', $status === 200 );

// The audit line is the tool's own guarantee, not a listener's - a log that
// could be lost by not registering a callback would not be a log
$logBefore = count( \Nino\Modules\Logs\Admin::recentLines( $appData, 50 ) );
ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [ 'uri' => 'testtype', 'title' => 'Test Type Renamed', 'model' => [ 'name' => [ 'type' => 'string' ] ] ], 'types/save' );
check( 'the activity log still runs on its own, beside the event', count( \Nino\Modules\Logs\Admin::recentLines( $appData, 50 ) ) === $logBefore + 1 );

// A password somebody posts is not for a listener: the event carries what was
// done, and the three keys a secret travels under come out blank. The key
// stays, so a listener still sees that one was sent
unset( $appData['./nino/callbacks']['/nino/admin/action'] );
$secretSeen = [];
\Nino\Callbacks::registerCallback( $appData, '/nino/admin/action', function( array &$appData, array &$event ) use ( &$secretSeen ): void {
	$secretSeen[] = $event;
} );
$resetLockout();

ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [ 'current' => 'a wrong old secret', 'pw' => 'a brand new secret' ], 'recoverypw/save' );
check( 'recoverypw/save reaches a listener with its passwords blank', count( $secretSeen ) === 1 && ( $secretSeen[0]['action'] ?? '' ) === 'recoverypw/save'
	&& ( $secretSeen[0]['status'] ?? 0 ) === 401 && ( $secretSeen[0]['data'] ?? null ) === [ 'current' => '', 'pw' => '' ] );

ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [ 'username' => 'nobody-at-all@example.com', 'mail' => 'nobody-at-all@example.com', 'pw' => 'a password for a user', 'currentPassword' => 'the current one', 'role' => '' ], 'users/save' );
check( '...so do the users panel\'s, for every action', count( $secretSeen ) === 2 && ( $secretSeen[1]['data']['pw'] ?? null ) === '' && ( $secretSeen[1]['data']['currentPassword'] ?? null ) === ''
	&& ( $secretSeen[1]['data']['mail'] ?? '' ) === 'nobody-at-all@example.com' && str_contains( json_encode( $secretSeen ), 'secret' ) === false && str_contains( json_encode( $secretSeen ), 'a password for a user' ) === false );

ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [ 'type' => 'contenttype' ], 'elements/list' );
check( '...and an action that posted none gets no blank key invented', array_keys( $secretSeen[2]['data'] ?? [] ) === [ 'type' ] );

$resetLockout();

unset( $appData['./nino/callbacks']['/nino/admin/action'] );

echo "\n";


// --- Scoped permissions ---------------------------------------------------
//
// A panel permission is a door; a scoped one describes what may be done once
// inside ('/_admin/elements/contenttype/update/title'). Enforcement is opt-in
// per account, so the first thing to pin down is the promise that made it
// possible to ship at all: an account that holds no scoped permission keeps
// everything the panel permission has always meant.

echo "Scoped permissions - what a role may do inside a panel it may open\n";

ninoUser( $appData, 'coarse@example.com', [ \Nino\Modules\Elements\Admin::MANAGE_PERM ] );

check( 'an account with only the panel permission is not described in detail', \Nino\Admin\Admin::isScoped( $appData, \Nino\Modules\Elements\Admin::SCOPE ) === false );
check( '...so it may still add', \Nino\Modules\Elements\Admin::mayInsert( $appData, 'contenttype' ) === true );
check( '...change every field', \Nino\Modules\Elements\Admin::mayUpdate( $appData, 'contenttype', 'views' ) === true );
check( '...and delete', \Nino\Modules\Elements\Admin::mayDelete( $appData, 'contenttype' ) === true );

[ $status ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiSave', [
	'type' => 'contenttype', 'uri' => 'scoped', 'locale' => 'de_DE', 'isNew' => true,
	'fields' => [ 'title' => 'Titel', 'views' => 1 ],
] );
check( '...which the endpoint agrees with', $status === 200 );

// The same panel, described field by field: one field of one type, and
// nothing else. '/_admin/elements/*' is deliberately not among them - that is
// the blanket, and a role holding it is not a described one
ninoUser( $appData, 'scoped@example.com', [
	\Nino\Modules\Elements\Admin::MANAGE_PERM,
	'/_admin/elements/contenttype/update/title',
] );

check( 'one scoped permission is what switches the panel into detail', \Nino\Admin\Admin::isScoped( $appData, \Nino\Modules\Elements\Admin::SCOPE ) === true );
check( 'the named field may be changed', \Nino\Modules\Elements\Admin::mayUpdate( $appData, 'contenttype', 'title' ) === true );
check( '...and its neighbour may not', \Nino\Modules\Elements\Admin::mayUpdate( $appData, 'contenttype', 'views' ) === false );
check( '...nor may anything be added', \Nino\Modules\Elements\Admin::mayInsert( $appData, 'contenttype' ) === false );
check( '...or deleted', \Nino\Modules\Elements\Admin::mayDelete( $appData, 'contenttype' ) === false );

[ $status ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiSave', [
	'type' => 'contenttype', 'uri' => 'scoped', 'locale' => 'de_DE', 'isNew' => false,
	'fields' => [ 'title' => 'Neuer Titel' ],
] );
check( 'a save of the one allowed field goes through', $status === 200 );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiSave', [
	'type' => 'contenttype', 'uri' => 'scoped', 'locale' => 'de_DE', 'isNew' => false,
	'fields' => [ 'title' => 'Auch neu', 'views' => 99 ],
] );
check( 'a save carrying a field it may not write is refused', $status === 403 );
// Refused rather than filtered: a 200 that silently dropped 'views' would show
// the old number back and read as the save having failed on its own
check( '...naming the field, so the refusal is not a guess', str_contains( (string) ( $body['error'] ?? '' ), 'views' ) );
check( '...and the allowed field in the same request is not written either', ( \Nino\Elements::getElement( $appData, '/contenttype/scoped', 'de_DE', [] )['title'] ?? null ) === 'Neuer Titel' );

[ $status ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiSave', [
	'type' => 'contenttype', 'uri' => 'second', 'locale' => 'de_DE', 'isNew' => true,
	'fields' => [ 'title' => 'Zweiter' ],
] );
check( 'adding an element is refused', $status === 403 );

[ $status ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiDelete', [ 'type' => 'contenttype', 'uri' => 'scoped' ] );
check( 'deleting one is refused', $status === 403 );
check( '...and the element is still there', \Nino\Elements::getElement( $appData, '/contenttype/scoped', 'de_DE' ) !== false );

// The one write to an element that does not go through apiSave(): an image
// upload changes a field's value over a route of its own, and the same
// scoped permission has to decide it (see Elements\Admin::apiUploadImage())
function callUploadScoped( array &$appData, array $data ): array {
	$img = imagecreatetruecolor( 40, 40 );
	imagefill( $img, 0, 0, imagecolorallocate( $img, 0, 0, 200 ) );
	$path = tempnam( sys_get_temp_dir(), 'nino-upload-' );
	imagejpeg( $img, $path, 90 );
	imagedestroy( $img );
	$_FILES['file'] = [ 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'name' => 'test.jpg', 'size' => filesize( $path ) ];
	$response = ninoCall( $appData, [ \Nino\Modules\Elements\Admin::class, 'apiUploadImage' ], $data );
	@unlink( $path );
	unset( $_FILES['file'] );
	return $response;
}

\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
\Nino\Elements::insertElementType( $appData, '/scopedimage', [
	'title' => [ 'type' => 'string', 'locale' => false ],
	'photo' => [ 'type' => 'image', 'width' => 40, 'height' => 40 ],
] );
\Nino\Elements::insertElement( $appData, '/scopedimage/one', [ 'title' => 'Eins' ], 'de_DE' );

ninoUser( $appData, 'uploadtitle@example.com', [
	\Nino\Modules\Elements\Admin::MANAGE_PERM,
	'/_admin/elements/scopedimage/update/title',
] );
[ $status ] = callUploadScoped( $appData, [ 'type' => 'scopedimage', 'uri' => 'one', 'locale' => 'de_DE', 'key' => 'photo' ] );
check( 'an upload into a field the account may not change is refused like a save of it', $status === 403 );
check( '...and nothing was written', ( \Nino\Elements::getElement( $appData, '/scopedimage/one', '*', [] )['photo'] ?? null ) === null );

ninoUser( $appData, 'uploadphoto@example.com', [
	\Nino\Modules\Elements\Admin::MANAGE_PERM,
	'/_admin/elements/scopedimage/update/photo',
] );
[ $status, $body ] = callUploadScoped( $appData, [ 'type' => 'scopedimage', 'uri' => 'one', 'locale' => 'de_DE', 'key' => 'photo' ] );
check( '...and one into the field it may change goes through', $status === 200 && is_string( $body['filename'] ?? null ) === true );
\Nino\Auth::deleteUser( $appData, 'uploadtitle@example.com' );
\Nino\Auth::deleteUser( $appData, 'uploadphoto@example.com' );

// Back to the account the checks below this block run as - the two uploads
// signed in as their own accounts, which no longer exist
\Nino\Auth::loginUser( $appData, 'scoped@example.com', 'correct horse battery staple' );

[ , $body ] = callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiTypes' );
$scopedType = $body['types'][array_search( 'contenttype', array_column( $body['types'], 'type' ), true )] ?? [];
// The form draws itself from this, so a control the save would refuse is
// never offered in the first place
check( 'apiTypes tells the form what this account may do', ( $scopedType['rights']['insert'] ?? null ) === false && ( $scopedType['rights']['delete'] ?? null ) === false );
check( '...field by field', ( $scopedType['rights']['update']['title'] ?? null ) === true && ( $scopedType['rights']['update']['views'] ?? null ) === false );

// A whole type at once, and the wildcard doing the work rather than a rule of
// this module's own - '/_admin/elements/contenttype/*' is an ordinary
// \Nino\Auth::checkPermission() ancestor match
ninoUser( $appData, 'typewide@example.com', [
	\Nino\Modules\Elements\Admin::MANAGE_PERM,
	'/_admin/elements/contenttype/*',
] );

check( 'a wildcard over one type allows every action on it', \Nino\Modules\Elements\Admin::mayInsert( $appData, 'contenttype' ) === true && \Nino\Modules\Elements\Admin::mayUpdate( $appData, 'contenttype', 'views' ) === true && \Nino\Modules\Elements\Admin::mayDelete( $appData, 'contenttype' ) === true );
check( '...and nothing on another type', \Nino\Modules\Elements\Admin::mayInsert( $appData, 'testtype' ) === false && \Nino\Modules\Elements\Admin::mayUpdate( $appData, 'testtype', 'name' ) === false );

\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
check( 'full access is not described in detail either, and keeps everything', \Nino\Admin\Admin::isScoped( $appData, \Nino\Modules\Elements\Admin::SCOPE ) === false && \Nino\Modules\Elements\Admin::mayDelete( $appData, 'contenttype' ) === true );

callDev( $appData, \Nino\Modules\Elements\Admin::class, 'apiDelete', [ 'type' => 'contenttype', 'uri' => 'scoped' ] );

// The same idea on the Text panel, where the unit is a key rather than a
// field: the permission is '/_admin/text/update' with the key appended, so a
// group is a wildcard and a single key is the string itself
// - written into the file rather than created, as keys of a project from before
// the grammar are: the Text Keys tab no longer creates a key that is no
// /<namespace>/<category>/<part>/<name>, and what is there stays editable
\Nino\Filesystem::mutate( $appData, '/text/global.php', function( array $global ): array {
	$global['[[/scoped/one]]'] = 'Eins';
	$global['[[/unscoped/one]]'] = 'Zwei';
	return $global;
} );

ninoUser( $appData, 'textscoped@example.com', [
	\Nino\Modules\Text\Admin::MANAGE_PERM,
	'/_admin/text/update/scoped/*',
] );

check( 'a group wildcard covers the keys in that group', \Nino\Modules\Text\Admin::mayUpdate( $appData, '/scoped/one' ) === true );
check( '...and no others', \Nino\Modules\Text\Admin::mayUpdate( $appData, '/unscoped/one' ) === false );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiSaveBatch', [ 'items' => [
	[ 'key' => '/scoped/one', 	'locale' => '*', 'value' => 'Eins neu' ],
	[ 'key' => '/unscoped/one', 'locale' => '*', 'value' => 'Zwei neu' ],
] ] );
// Per key rather than per request: the rest of the category is a legitimate
// save, and the form already reports what became of each key
check( 'a batch saves the keys it may and refuses the ones it may not', $status === 200 && ( $body['results']['/scoped/one']['ok'] ?? null ) === true && ( $body['results']['/unscoped/one']['ok'] ?? null ) === false );
check( '...and the refused key keeps its value', \Nino\Filesystem::getFileContent( $appData, '/text/global.php', [] )['[[/unscoped/one]]'] === 'Zwei' );

[ , $body ] = callDev( $appData, \Nino\Modules\Text\Admin::class, 'apiKeys' );
$writableByKey = array_column( $body['keys'], 'writable', 'key' );
check( 'apiKeys says per key whether the form may offer it', ( $writableByKey['/scoped/one'] ?? null ) === true && ( $writableByKey['/unscoped/one'] ?? null ) === false );

// The tree the roles form picks from: what these two panels list is what
// granting it does - nothing more, nothing less
\Nino\Elements::insertElementType( $appData, '/spacetype', [
	'title' => [ 'type' => 'string', 'locale' => false ],
	'two words' => [ 'type' => 'string', 'locale' => false ],
] );
\Nino\Auth::insertUser( $appData, 'treeperm@example.com', 'correct horse battery staple', [] );

$elementScope = \Nino\Modules\Elements\Admin::scopes( $appData )[0];
$elementAreas = array_column( $elementScope['areas'], null, 'id' );
check( 'Elements::scopes() lists a type as an area, with its title for a label', isset( $elementAreas['contenttype'] ) === true && $elementAreas['contenttype']['label'] === 'Content Type' && $elementScope['scope'] === \Nino\Modules\Elements\Admin::SCOPE && $elementScope['door'] === \Nino\Modules\Elements\Admin::MANAGE_PERM );
check( '...with add, change (and each field) and delete as its actions', array_column( $elementAreas['contenttype']['actions'], 'id' ) === [ 'insert', 'update', 'delete' ]
	&& array_column( $elementAreas['contenttype']['actions'][1]['fields'], 'id' ) === [ 'title', 'views' ] );
check( '...a field whose name cannot be part of a permission is left out', array_column( $elementAreas['spacetype']['actions'][1]['fields'], 'id' ) === [ 'title' ] );

$grants = static function( string $perm ) use ( &$appData ): array {
	$appData['/nino/auth/user']['treeperm@example.com']['perms'] = [ \Nino\Modules\Elements\Admin::MANAGE_PERM, $perm ];
	$appData['./nino/auth/current'] = \Nino\Auth::getUser( $appData, 'treeperm@example.com' );
	return [
		'insert' => \Nino\Modules\Elements\Admin::mayInsert( $appData, 'contenttype' ),
		'delete' => \Nino\Modules\Elements\Admin::mayDelete( $appData, 'contenttype' ),
		'title' 	=> \Nino\Modules\Elements\Admin::mayUpdate( $appData, 'contenttype', 'title' ),
		'views' 	=> \Nino\Modules\Elements\Admin::mayUpdate( $appData, 'contenttype', 'views' ),
		'other' 	=> \Nino\Modules\Elements\Admin::mayInsert( $appData, 'testtype' ),
	];
};

$insert = $elementAreas['contenttype']['actions'][0]['perm'];
$update = $elementAreas['contenttype']['actions'][1]['perm'];
$delete = $elementAreas['contenttype']['actions'][2]['perm'];
$title 	= $elementAreas['contenttype']['actions'][1]['fields'][0]['perm'];

check( 'every permission the Elements tree lists is shaped like one', array_filter( array_merge( [ $elementScope['door'] ], array_column( $elementAreas['contenttype']['actions'], 'perm' ), array_column( $elementAreas['contenttype']['actions'][1]['fields'], 'perm' ), [ $elementAreas['contenttype']['perm'] ] ),
	static fn( string $perm ): bool => preg_match( '#^/([A-Za-z0-9_.-]+|\*)(/([A-Za-z0-9_.-]+|\*))*$#', $perm ) !== 1 ) === [] );
check( 'granting "add" lets an account add - and nothing else', $grants( $insert ) === [ 'insert' => true, 'delete' => false, 'title' => false, 'views' => false, 'other' => false ] );
check( 'granting "delete" lets it delete - and nothing else', $grants( $delete ) === [ 'insert' => false, 'delete' => true, 'title' => false, 'views' => false, 'other' => false ] );
check( 'granting "change" with all fields lets it change every field of the type', $grants( $update ) === [ 'insert' => false, 'delete' => false, 'title' => true, 'views' => true, 'other' => false ] );
check( 'granting one field lets it change that field alone', $grants( $title ) === [ 'insert' => false, 'delete' => false, 'title' => true, 'views' => false, 'other' => false ] );
check( 'granting the whole area is everything of that type and of no other', $grants( $elementAreas['contenttype']['perm'] ) === [ 'insert' => true, 'delete' => true, 'title' => true, 'views' => true, 'other' => false ] );

// Text: groups by the first segment of a key, the keys by their path - and
// never a value
$textScope = \Nino\Modules\Text\Admin::scopes( $appData )[0];
$textAreas = array_column( $textScope['areas'], null, 'id' );
check( 'Text::scopes() lists the groups of the keys, one action each', isset( $textAreas['scoped'], $textAreas['unscoped'] ) === true && array_column( $textAreas['scoped']['actions'], 'id' ) === [ 'update' ]
	&& $textScope['scope'] === \Nino\Modules\Text\Admin::SCOPE && $textScope['door'] === \Nino\Modules\Text\Admin::MANAGE_PERM );
check( '...whose own permission is the group, and whose fields are the keys by their path', $textAreas['scoped']['actions'][0]['perm'] === '/_admin/text/update/scoped/*'
	&& array_column( $textAreas['scoped']['actions'][0]['fields'], 'label' ) === [ '/scoped/one' ] && $textAreas['scoped']['actions'][0]['fields'][0]['perm'] === '/_admin/text/update/scoped/one' );
check( '...without a single value', str_contains( json_encode( $textScope ), 'Eins' ) === false && str_contains( json_encode( $textScope ), 'Zwei' ) === false );

$appData['/nino/auth/user']['treeperm@example.com']['perms'] = [ \Nino\Modules\Text\Admin::MANAGE_PERM, $textAreas['scoped']['actions'][0]['fields'][0]['perm'] ];
$appData['./nino/auth/current'] = \Nino\Auth::getUser( $appData, 'treeperm@example.com' );
check( 'granting a key lets an account change that key and not another', \Nino\Modules\Text\Admin::mayUpdate( $appData, '/scoped/one' ) === true && \Nino\Modules\Text\Admin::mayUpdate( $appData, '/unscoped/one' ) === false );
$appData['/nino/auth/user']['treeperm@example.com']['perms'] = [ \Nino\Modules\Text\Admin::MANAGE_PERM, $textAreas['scoped']['actions'][0]['perm'] ];
$appData['./nino/auth/current'] = \Nino\Auth::getUser( $appData, 'treeperm@example.com' );
check( '...and granting the group every key of it', \Nino\Modules\Text\Admin::mayUpdate( $appData, '/scoped/one' ) === true && \Nino\Modules\Text\Admin::mayUpdate( $appData, '/unscoped/one' ) === false );

/*	The scoped permissions a panel offers for the three lists of the Roles tab.
	scopes() is optional: a panel without it - AdminSmokeProjectPanel, the
	workbench's own Users - offers none, and an answer that is not the
	shape loses what is wrong with it, never the rest. Whatever comes out is a
	permission a role may hold and a check can match	*/
class AdminSmokeScopedPanel {
	public static function actions(): array { return [ 'scoped/list' => [ self::class, 'apiList' ] ]; }
	public static function nav(): array { return [ 'scoped', 'Scoped', 63 ]; }
	public static function perm(): string { return '/_admin/scoped/manage'; }
	public static function scopes( array &$appData ): array {
		return [
			[ 'scope' => '/_admin/scoped/', 'door' => '/_admin/scoped/manage', 'label' => 'Scoped', 'areas' => [
				[ 'id' => 'a', 'label' => 'Area A', 'perm' => '/_admin/scoped/a/*', 'actions' => [
					[ 'id' => 'read', 'label' => 'Read', 'perm' => '/_admin/scoped/a/read' ],
					[ 'id' => 'bad', 'label' => 'Bad', 'perm' => 'no slash' ],
					[ 'id' => 'outside', 'label' => 'Outside', 'perm' => '/_admin/other/x' ],
					[ 'id' => 'edit', 'label' => 'Edit', 'perm' => '/_admin/scoped/a/edit/*', 'fields' => [
						[ 'id' => 'f1', 'label' => 'F 1', 'perm' => '/_admin/scoped/a/edit/f1' ],
						[ 'id' => 'f2', 'label' => 'F 2', 'perm' => '/_admin/scoped/a/edit/has space' ],
						[ 'id' => 'f3', 'label' => 'F 3', 'perm' => '/_admin/other/f3' ],
						'junk',
						[ 'id' => 5 ],
					] ],
				] ],
				[ 'id' => 'b', 'label' => 'Area B', 'perm' => 'not below', 'actions' => [ [ 'id' => 'x', 'label' => 'X', 'perm' => '/_admin/scoped/b/x' ] ] ],
				[ 'id' => 'empty', 'label' => 'Empty', 'actions' => [] ],
				'junk',
			] ],
			[ 'scope' => 'broken', 'door' => '/_admin/scoped/manage', 'label' => 'Broken', 'areas' => [] ],
			[ 'scope' => '/_admin/nothing/', 'door' => '/_admin/nothing/manage', 'label' => 'Nothing', 'areas' => [ [ 'id' => 'e', 'label' => 'E', 'actions' => [] ] ] ],
			'junk',
		];
	}
	public static function apiList( array &$appData, array &$request ): void { \Nino\Http::ok( $request, [] ); }
}

class AdminSmokeScopedModule {
	public static function adminPanels( array &$appData ): array { return [ 'AdminSmokeScopedPanel', 'AdminSmokeProjectPanel' ]; }
}

$withScopes = $appData;
$withScopes['/nino/modules'] = [ 'AdminSmokeScopedModule' ];
$scopeTree = \Nino\Modules\Users\Admin::scopeOptions( $withScopes );
$scopeById = array_column( $scopeTree, null, 'scope' );

check( 'scopeOptions lists a panel that answers scopes()', isset( $scopeById['/_admin/scoped/'] ) === true );
check( '...and skips a panel that has none - what is left besides is the workbench\'s own Elements and Text, which offer something once there is a type or a key', array_diff( array_keys( $scopeById ), [ '/_admin/scoped/', '/_admin/elements/', '/_admin/text/' ] ) === [] );
$scoped = $scopeById['/_admin/scoped/'];
check( 'a scope that is not the shape, and one with nothing left to offer, are dropped', isset( $scopeById['broken'] ) === false && isset( $scopeById['/_admin/nothing/'] ) === false );
check( 'an area with nothing to do and one that is no array are dropped, the rest kept', array_column( $scoped['areas'], 'id' ) === [ 'a', 'b' ] );
check( '...an action with a permission that is no permission, or lies outside the scope, is dropped', array_column( $scoped['areas'][0]['actions'], 'id' ) === [ 'read', 'edit' ] );
check( '...so is a field whose permission cannot be matched or lies outside the scope', array_column( $scoped['areas'][0]['actions'][1]['fields'], 'id' ) === [ 'f1' ] );
check( '...an area permission outside the scope is not carried', isset( $scoped['areas'][1]['perm'] ) === false && $scoped['areas'][0]['perm'] === '/_admin/scoped/a/*' );
check( '...and the door and the label arrive as the panel said them', $scoped['door'] === '/_admin/scoped/manage' && $scoped['label'] === 'Scoped' );

$treePerms = [];
foreach( $scopeTree as $scope )
	foreach( $scope['areas'] as $area ) {
		isset( $area['perm'] ) === true && $treePerms[] = $area['perm'];
		foreach( $area['actions'] as $action ) {
			$treePerms[] = $action['perm'];
			foreach( $action['fields'] ?? [] as $field )
				$treePerms[] = $field['perm'];
		}
	}
check( 'every permission anywhere in the tree is shaped like one a role may hold', count( $treePerms ) >= 4
	&& array_filter( $treePerms, static fn( string $perm ): bool => \Nino\Modules\Users\Roles::isPermShape( $perm ) === false ) === [] );
check( 'isPermShape is what apiSave checks: a string without a leading slash, a space and an overlong one are not', \Nino\Modules\Users\Roles::isPermShape( '/_admin/a/*' ) === true
	&& \Nino\Modules\Users\Roles::isPermShape( 'no/slash' ) === false && \Nino\Modules\Users\Roles::isPermShape( '/with space' ) === false && \Nino\Modules\Users\Roles::isPermShape( '/'. str_repeat( 'a', 200 ) ) === false );

$noScopes = $appData;
$noScopes['/nino/modules'] = [ 'AdminSmokeProjectModule' ];
check( 'a project panel that offers none leaves the tree to the workbench\'s own', array_diff( array_column( \Nino\Modules\Users\Admin::scopeOptions( $noScopes ), 'scope' ), [ '/_admin/elements/', '/_admin/text/' ] ) === [] );

// roles/list carries the tree; roles/save is what it was
\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiList' );
check( 'roles/list carries the scopes beside the permission options', $status === 200 && array_column( $body['scopes'], 'scope' ) === [ '/_admin/elements/', '/_admin/text/' ] && is_array( $body['permOptions'] ) === true );
[ $status ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'treerole', 'label' => 'Tree', 'perms' => [ \Nino\Modules\Elements\Admin::MANAGE_PERM, $update, $title ], 'create' => true ] );
check( 'a role built from the tree is saved as before', $status === 200 && $appData['/nino/auth/roles']['treerole']['perms'] === [ \Nino\Modules\Elements\Admin::MANAGE_PERM, $update, $title ] );
unset( $appData['/nino/auth/roles']['treerole'] );
\Nino\Auth::deleteUser( $appData, 'treeperm@example.com' );
@unlink( $sandbox. '/private/elements/spacetype.php' );

\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );
\Nino\Auth::deleteUser( $appData, 'coarse@example.com' );
\Nino\Auth::deleteUser( $appData, 'scoped@example.com' );
\Nino\Auth::deleteUser( $appData, 'typewide@example.com' );
\Nino\Auth::deleteUser( $appData, 'textscoped@example.com' );

echo "\n";


// --- The refusals a person can cause carry a code, and the code has words -----

echo "Failure codes - the user-triggerable refusals name themselves, and every code the kernel sends is worded in both languages\n";

\Nino\Auth::loginUser( $appData, 'dev@example.com', 'correct horse battery staple' );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'Not A Slug', 'label' => 'X', 'perms' => [] ] );
check( 'a role id that is no slug is "roles_invalid_id" for the field "id"', $status === 400 && ( $body['code'] ?? '' ) === 'roles_invalid_id' && ( $body['field'] ?? '' ) === 'id' );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'tester', 'label' => '', 'perms' => [] ] );
check( '...a role without a name is "roles_name_required" with the length it may have', $status === 400 && ( $body['code'] ?? '' ) === 'roles_name_required' && is_int( $body['params'][0] ?? null ) === true && ( $body['field'] ?? '' ) === 'label' );
[ $status, $body ] = callDev( $appData, \Nino\Modules\Users\Roles::class, 'apiSave', [ 'id' => 'tester', 'label' => 'Tester', 'perms' => [ 'not a permission' ] ] );
check( '...a permission that is none is "roles_invalid_perm" naming it', $status === 400 && ( $body['code'] ?? '' ) === 'roles_invalid_perm' && $body['params'] === [ 'not a permission' ] );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Text\Keys::class, 'apiCreate', [ 'key' => 'nope' ] );
check( 'a text key that is no key is "keys_invalid" with the key and the field', $status === 400 && ( $body['code'] ?? '' ) === 'keys_invalid' && $body['params'] === [ 'nope' ] && ( $body['field'] ?? '' ) === 'key' );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Elements\Types::class, 'apiCreate', [ 'uri' => 'Bad Uri', 'title' => 'X', 'model' => [] ] );
check( 'an element type uri that is none is "types_invalid_uri"', $status === 400 && ( $body['code'] ?? '' ) === 'types_invalid_uri' && ( $body['field'] ?? '' ) === 'uri' );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Routes\Admin::class, 'apiSave', [ 'uri' => '/ok', 'httpUris' => [ '' => 'no spaces allowed' ], 'template' => 'page-home' ] );
check( 'a page with an http uri that is none is "routes_invalid_http_uri" with the value and the field', $status === 400 && ( $body['code'] ?? '' ) === 'routes_invalid_http_uri' && $body['params'] === [ 'no spaces allowed' ] && ( $body['field'] ?? '' ) === 'httpUri' );

[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'key' => 'Bad Id', 'originalKey' => '' ] );
check( 'a navigation id that is none is "navs_invalid_id" for the field "key"', $status === 400 && ( $body['code'] ?? '' ) === 'navs_invalid_id' && $body['params'] === [ 'Bad Id' ] && ( $body['field'] ?? '' ) === 'key' );

foreach( [ '', '   ' ] as $blank ) {
	[ $status, $body ] = callDev( $appData, \Nino\Modules\Navigation\Admin::class, 'apiSave', [ 'key' => $blank, 'originalKey' => '' ] );
	check( 'a navigation without an id (\''. $blank. '\') is "navs_id_required" for the field "key"', $status === 400 && ( $body['code'] ?? '' ) === 'navs_id_required' && ( $body['field'] ?? '' ) === 'key' );
}

/*	Every code the kernel sends has words, in both interface languages. The
	words of the shared ones live in the shell's own text, a panel's own - the
	ones carrying its slug - in its text() directory, and the client finds
	either through the same key (/_admin/error/<code>). A code without words
	is the English sentence under a German page, which is exactly what the
	codes are there to avoid. Found in the source rather than listed: a code
	added tomorrow is checked tomorrow	*/
$codes = [];
$source = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( dirname( __DIR__ ), FilesystemIterator::SKIP_DOTS ) );
foreach( $source as $file ) {
	$path = str_replace( '\\', '/', (string) $file );
	if( str_ends_with( $path, '.php' ) === false || str_contains( $path, '/tests/' ) === true || str_contains( $path, '/.git/' ) === true || str_contains( $path, '/_admin/install/' ) === true )
		continue;
	if( str_contains( $path, '/_admin/' ) === false && str_contains( $path, '/_nino/' ) === false )
		continue;
	$text = (string) file_get_contents( $path );
	// \Nino\Http::fail() names the code as its fourth argument; \Nino\Pages answers a refusal that is turned into one, its code the third; \Nino\Elements answers
	// a refusal as a result whose code is the third argument of its _refusal()
	foreach( [ [ 'Http::fail(', 3 ], [ 'self::_refuse(', 2 ], [ 'self::_refusal(', 2 ] ] as [ $needle, $codeAt ] ) {
		$offset = 0;
		while( ( $at = strpos( $text, $needle, $offset ) ) !== false ) {
			// The arguments of the call, split where the commas are not inside a string or a bracket
			$arguments = [ '' ];
			$depth = 0;
			$quote = '';
			for( $i = $at + strlen( $needle ), $length = strlen( $text ); $i < $length; $i++ ) {
				$char = $text[$i];
				if( $quote !== '' ) {
					$arguments[count( $arguments ) - 1] .= $char;
					if( $char === '\\' ) {
						$arguments[count( $arguments ) - 1] .= $text[++$i];
					} elseif( $char === $quote ) {
						$quote = '';
					}
					continue;
				}
				if( $char === "'" || $char === '"' ) {
					$quote = $char;
				} elseif( $char === '(' || $char === '[' ) {
					$depth++;
				} elseif( $char === ')' || $char === ']' ) {
					if( $depth === 0 )
						break;
					$depth--;
				} elseif( $char === ',' && $depth === 0 ) {
					$arguments[] = '';
					continue;
				}
				$arguments[count( $arguments ) - 1] .= $char;
			}
			$offset = $at + strlen( $needle );
			// The fourth argument is the code: a literal, or a choice between two
			$fourth = trim( $arguments[$codeAt] ?? '' );
			if( preg_match( "/^'([a-z][a-z0-9_]*)'\$/", $fourth, $found ) === 1 || preg_match( "/\\?\\s*'([a-z][a-z0-9_]*)'\\s*:\\s*'([a-z][a-z0-9_]*)'\$/", $fourth, $found ) === 1 )
				foreach( array_slice( $found, 1 ) as $code )
					$codes[$code] = true;
		}
	}
	// The class of the elements words what a writer says in a notice by a table of patterns, each with the code it answers: '/^Wrong var type .../' => 'elements_wrong_type'
	if( str_ends_with( $path, '/_nino/Nino/Elements/Elements.php' ) === true && preg_match_all( "/^\\s*'\\/\\^.*\\/[a-z]*'\\s*=>\\s*'([a-z][a-z0-9_]*)',?\$/m", $text, $patterns ) > 0 )
		foreach( $patterns[1] as $code )
			$codes[$code] = true;
	// A refusal that travels as an array before a caller hands it to Http::fail() - [ status, sentence, code, ... ], what a backup and a restore answer - and the
	// notice or the note of a backup or a restore, which carries its code under 'code' and is no failure
	if( preg_match_all( "/\\[\\s*[1-5]\\d\\d\\s*,[^\\]\\n]*?,\\s*'([a-z][a-z0-9_]*)'/", $text, $carried ) > 0 )
		foreach( $carried[1] as $code )
			$codes[$code] = true;
	if( preg_match_all( "/'code'\\s*=>\\s*'(backups_[a-z0-9_]*)'/", $text, $noticed ) > 0 )
		foreach( $noticed[1] as $code )
			$codes[$code] = true;
}
// The ones Admin builds from the type of a field, from a failed upload and from
// the images the kernel refuses
foreach( [ 'int_range', 'text_invalid', 'text_too_long', 'text_too_large', 'bool', 'lines', 'lines_ip', 'invalid_value', 'upload_too_large', 'upload_partial', 'upload_missing', 'upload_server', 'image_too_large', 'image_type', 'image_too_many_pixels', 'image_unreadable', 'post_too_large', 'csrf', 'session', 'already_top', 'already_bottom' ] as $code )
	$codes[$code] = true;

// The refusals of the recovery page are worded in the table of that page - it has no text files of the project to ask, which may be what is broken - and
// tests/page-text-js-smoke.js holds that every one of them has its sentence in both languages, as it does for the wizard's, which are left out above
foreach( array_keys( $codes ) as $code )
	if( str_starts_with( $code, 'recovery_' ) === true )
		unset( $codes[$code] );

$wordFiles = [];
foreach( [ 'en_US', 'de_DE' ] as $locale ) {
	$words = (array) require __DIR__. '/../_admin/text/'. $locale. '.php';
	foreach( array_merge( glob( __DIR__. '/../_admin/Nino/Modules/*/text/'. $locale. '.php' ) ?: [], glob( __DIR__. '/../_nino/Nino/Modules/*/text/'. $locale. '.php' ) ?: [] ) as $moduleText )
		$words += (array) require $moduleText;
	$wordFiles[$locale] = $words;
}
$unworded = [];
foreach( array_keys( $codes ) as $code )
	foreach( [ 'en_US', 'de_DE' ] as $locale )
		if( trim( (string) ( $wordFiles[$locale]['[[/_admin/error/'. $code. ']]'] ?? '' ) ) === '' )
			$unworded[] = $code. ' ('. $locale. ')';
check( 'every code the kernel sends is worded in English and in German'. ( $unworded === [] ? '' : ' - missing: '. implode( ', ', $unworded ) ), count( $codes ) > 40 && $unworded === [] );
$orphans = array_filter( array_keys( $wordFiles['en_US'] ), fn( string $key ): bool => str_starts_with( $key, '[[/_admin/error/' ) === true && isset( $codes[ substr( $key, 16, -2 ) ] ) === false );
check( '...and no word is left for a code nobody sends any more'. ( $orphans === [] ? '' : ' - '. implode( ', ', $orphans ) ), $orphans === [] );
check( 'the two languages word the same codes', array_keys( array_filter( $wordFiles['en_US'], fn( $v, $k ) => str_starts_with( $k, '[[/_admin/error/' ), ARRAY_FILTER_USE_BOTH ) ) === array_keys( array_filter( $wordFiles['de_DE'], fn( $v, $k ) => str_starts_with( $k, '[[/_admin/error/' ), ARRAY_FILTER_USE_BOTH ) ) || count( array_diff_key( array_filter( $wordFiles['en_US'], fn( $v, $k ) => str_starts_with( $k, '[[/_admin/error/' ), ARRAY_FILTER_USE_BOTH ), $wordFiles['de_DE'] ) ) === 0 );
$placeholders = [];
foreach( array_keys( $codes ) as $code ) {
	$en = (string) $wordFiles['en_US']['[[/_admin/error/'. $code. ']]'];
	$de = (string) $wordFiles['de_DE']['[[/_admin/error/'. $code. ']]'];
	if( substr_count( $en, '%s' ) !== substr_count( $de, '%s' ) )
		$placeholders[] = $code;
}
check( 'both languages take the same number of params'. ( $placeholders === [] ? '' : ' - differ: '. implode( ', ', $placeholders ) ), $placeholders === []
	&& substr_count( (string) $wordFiles['en_US']['[[/_admin/error/int_range]]'], '%s' ) === 2
	&& str_contains( (string) $wordFiles['en_US']['[[/_admin/error/upload_too_large]]'], '%s' ) === true && str_contains( (string) $wordFiles['en_US']['[[/_admin/error/image_too_large]]'], '%s' ) === true );
check( 'no word carries a live shortcode - the page substitutes a value before the shortcodes run', array_filter( $wordFiles['en_US'] + $wordFiles['de_DE'], fn( $v, $k ) => str_starts_with( $k, '[[/_admin/error/' ) && preg_match( '/[\\[\\]]/', (string) $v ) === 1, ARRAY_FILTER_USE_BOTH ) === [] );

echo "A tab that names the area of its permission - scope()\n";

pinTabScope( $appData );

echo "The name of an account - its words\n";

pinAccountNameWords();

echo "\n";

ninoDone( $appData );

/** The words of one module of the workbench in one language, as its text() directory delivers them */
function moduleWords( string $module, string $locale ): array {
	return (array) require dirname( __DIR__ ). '/_admin/Nino/Modules/'. $module. '/text/'. $locale. '.php';
}

/** Every word the name of an account uses is there in both interface languages, and the Users panel's manual has its line */
function pinAccountNameWords(): void {

	$keys = [];
	foreach( [ 'label/name', 'hint/name', 'manual/name' ] as $part )
		$keys[] = '/_admin/users/'. $part;
	foreach( [ 'users_name_long', 'users_name_invalid' ] as $code )
		$keys[] = '/_admin/error/'. $code;

	$missing = [];
	foreach( [ 'en_US', 'de_DE' ] as $locale ) {
		$words = moduleWords( 'Users', $locale );
		foreach( $keys as $key )
			if( trim( (string) ( $words['[['. $key. ']]'] ?? '' ) ) === '' )
				$missing[] = $key. ' ('. $locale. ')';
	}
	check( 'every word of the name field is there in both interface languages'. ( $missing === [] ? '' : ' - missing: '. implode( ', ', array_slice( $missing, 0, 6 ) ) ), $missing === [] );
	check( 'the Users panel names its manual entry for the name', in_array( 'name', \Nino\Modules\Users\Admin::manual(), true ) === true );
}

/** A tab whose right lies in the area of a feature: scope() makes the shell ask Admin::scoped() for it, and every action of it counts how often it ran */
class AdminSmokeScopeTab {
	public static int $ran = 0;
	public static function actions(): array { return [ 'scopetab/run' => [ self::class, 'apiRun' ] ]; }
	public static function nav(): array { return [ 'scopetab', 'Scope tab', 50 ]; }
	public static function perm(): string { return '/_admin/scopearea/design'; }
	public static function scope(): string { return '/_admin/scopearea/'; }
	public static function summary( array &$appData ): array { return [ 'value' => '3', 'label' => 'Scope tab' ]; }
	public static function apiRun( array &$appData, array &$request ): void {
		if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::perm() ) === false )
			return;
		self::$ran++;
		\Nino\Http::ok( $request, [ 'ran' => self::$ran ] );
	}
}

/** The tab beside it that has no scope(): what it always did */
class AdminSmokePlainTab {
	public static function actions(): array { return [ 'plaintab/run' => [ self::class, 'apiRun' ] ]; }
	public static function nav(): array { return [ 'plaintab', 'Plain tab', 60 ]; }
	public static function perm(): string { return '/_admin/scopearea/plain'; }
	public static function summary( array &$appData ): array { return [ 'value' => '4', 'label' => 'Plain tab' ]; }
	public static function apiRun( array &$appData, array &$request ): void {
		if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::perm() ) === false )
			return;
		\Nino\Http::ok( $request );
	}
}

/** A tab whose scope() has the wrong shape - no slash at the end - and so counts as having none */
class AdminSmokeBadScopeTab {
	public static function actions(): array { return [ 'badscopetab/run' => [ self::class, 'apiRun' ] ]; }
	public static function nav(): array { return [ 'badscopetab', 'Bad scope tab', 70 ]; }
	public static function perm(): string { return '/_admin/scopearea/bad'; }
	public static function scope(): string { return '/_admin/scopearea'; }
	public static function apiRun( array &$appData, array &$request ): void {
		if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::perm() ) === false )
			return;
		\Nino\Http::ok( $request );
	}
}

/** A tab naming the area of another panel as its scope(): the door of its panel does not lie there, so it counts as having none */
class AdminSmokeForeignScopeTab {
	public static function actions(): array { return [ 'foreignscopetab/run' => [ self::class, 'apiRun' ] ]; }
	public static function nav(): array { return [ 'foreignscopetab', 'Foreign scope tab', 71 ]; }
	public static function perm(): string { return '/_admin/scopearea/foreign'; }
	public static function scope(): string { return '/_admin/users/'; }
	public static function apiRun( array &$appData, array &$request ): void {
		if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::perm() ) === false )
			return;
		\Nino\Http::ok( $request );
	}
}

/** A tab naming an area nobody has anything in: neither its perm() nor the door lies there */
class AdminSmokeNowhereTab {
	public static function actions(): array { return [ 'nowheretab/run' => [ self::class, 'apiRun' ] ]; }
	public static function nav(): array { return [ 'nowheretab', 'Nowhere tab', 72 ]; }
	public static function perm(): string { return '/_admin/scopearea/nowhere'; }
	public static function scope(): string { return '/_admin/nowhere/'; }
	public static function apiRun( array &$appData, array &$request ): void {
		if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::perm() ) === false )
			return;
		\Nino\Http::ok( $request );
	}
}

/** A tab whose panel's door lies in its scope() but whose own perm() does not */
class AdminSmokeOutsideTab {
	public static function actions(): array { return [ 'outsidetab/run' => [ self::class, 'apiRun' ] ]; }
	public static function nav(): array { return [ 'outsidetab', 'Outside tab', 75 ]; }
	public static function perm(): string { return '/_admin/outside/tab'; }
	public static function scope(): string { return '/_admin/scopearea/'; }
	public static function apiRun( array &$appData, array &$request ): void {
		if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::perm() ) === false )
			return;
		\Nino\Http::ok( $request );
	}
}

/** A tab whose own perm() lies in its scope() but whose panel's door does not */
class AdminSmokeDoorTab {
	public static function actions(): array { return [ 'doortab/run' => [ self::class, 'apiRun' ] ]; }
	public static function nav(): array { return [ 'doortab', 'Door tab', 50 ]; }
	public static function perm(): string { return '/_admin/scopearea/doortab'; }
	public static function scope(): string { return '/_admin/scopearea/'; }
	public static function apiRun( array &$appData, array &$request ): void {
		if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::perm() ) === false )
			return;
		\Nino\Http::ok( $request );
	}
}
class AdminSmokeDoorHost {
	public static function actions(): array { return []; }
	public static function nav(): array { return [ 'doorhost', 'Door host', 93 ]; }
	public static function perm(): string { return '/_admin/doorout/manage'; }
	public static function tabs(): array { return [ 'AdminSmokeDoorTab' ]; }
}

/** Two tabs with the same perm() and a scope() each, in two areas - one of which holds the perm() */
class AdminSmokeTwinATab {
	public static function actions(): array { return [ 'twinatab/run' => [ self::class, 'apiRun' ] ]; }
	public static function nav(): array { return [ 'twinatab', 'Twin A tab', 73 ]; }
	public static function perm(): string { return '/_admin/scopearea/twin'; }
	public static function scope(): string { return '/_admin/scopearea/'; }
	public static function apiRun( array &$appData, array &$request ): void {
		if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::perm() ) === false )
			return;
		\Nino\Http::ok( $request );
	}
}
class AdminSmokeTwinBTab {
	public static function actions(): array { return [ 'twinbtab/run' => [ self::class, 'apiRun' ] ]; }
	public static function nav(): array { return [ 'twinbtab', 'Twin B tab', 74 ]; }
	public static function perm(): string { return '/_admin/scopearea/twin'; }
	public static function scope(): string { return '/_admin/'; }
	public static function apiRun( array &$appData, array &$request ): void {
		if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::perm() ) === false )
			return;
		\Nino\Http::ok( $request );
	}
}

/** Another panel whose action asks for a fine right no screen names, and a tab of an unrelated panel that names that same right with a scope() of its own */
class AdminSmokeVictimPanel {
	public static int $ran = 0;
	public static function actions(): array { return [ 'victim/fine' => [ self::class, 'apiFine' ] ]; }
	public static function nav(): array { return [ 'victim', 'Victim', 80 ]; }
	public static function perm(): string { return '/_admin/victim/manage'; }
	public static function apiFine( array &$appData, array &$request ): void {
		if( \Nino\Admin\Admin::guardPerm( $appData, $request, '/_admin/victim/secret' ) === false )
			return;
		self::$ran++;
		\Nino\Http::ok( $request );
	}
}
class AdminSmokeClaimTab {
	public static function actions(): array { return []; }
	public static function nav(): array { return [ 'claimtab', 'Claim tab', 50 ]; }
	public static function perm(): string { return '/_admin/victim/secret'; }
	public static function scope(): string { return '/_admin/other/'; }
}
class AdminSmokeClaimHost {
	public static function actions(): array { return []; }
	public static function nav(): array { return [ 'claimhost', 'Claim host', 90 ]; }
	public static function perm(): string { return '/_admin/other/manage'; }
	public static function tabs(): array { return [ 'AdminSmokeClaimTab' ]; }
}

/** Two tabs of two panels with the same perm() and the same scope() */
class AdminSmokeSharedTabA {
	public static function actions(): array { return [ 'sharedtaba/run' => [ self::class, 'apiRun' ] ]; }
	public static function nav(): array { return [ 'sharedtaba', 'Shared tab A', 50 ]; }
	public static function perm(): string { return '/_admin/shared/tab'; }
	public static function scope(): string { return '/_admin/shared/'; }
	public static function apiRun( array &$appData, array &$request ): void {
		if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::perm() ) === false )
			return;
		\Nino\Http::ok( $request );
	}
}
class AdminSmokeSharedTabB {
	public static function actions(): array { return []; }
	public static function nav(): array { return [ 'sharedtabb', 'Shared tab B', 50 ]; }
	public static function perm(): string { return '/_admin/shared/tab'; }
	public static function scope(): string { return '/_admin/shared/'; }
}
class AdminSmokeSharedHostA {
	public static function actions(): array { return []; }
	public static function nav(): array { return [ 'sharedhosta', 'Shared host A', 91 ]; }
	public static function perm(): string { return '/_admin/shared/a'; }
	public static function tabs(): array { return [ 'AdminSmokeSharedTabA' ]; }
}
class AdminSmokeSharedHostB {
	public static function actions(): array { return []; }
	public static function nav(): array { return [ 'sharedhostb', 'Shared host B', 92 ]; }
	public static function perm(): string { return '/_admin/shared/b'; }
	public static function tabs(): array { return [ 'AdminSmokeSharedTabB' ]; }
}

/** A panel of the top level that names a scope(), which only a tab may: a warning, and a plain perm() */
class AdminSmokeTopScopePanel {
	public static function actions(): array { return [ 'topscope/run' => [ self::class, 'apiRun' ] ]; }
	public static function nav(): array { return [ 'topscope', 'Top scope', 55 ]; }
	public static function perm(): string { return '/_admin/scopearea/top'; }
	public static function scope(): string { return '/_admin/scopearea/'; }
	public static function apiRun( array &$appData, array &$request ): void {
		if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::perm() ) === false )
			return;
		\Nino\Http::ok( $request );
	}
}

/** The panel that carries the tabs, with a door of its own */
class AdminSmokeScopeHost {
	public static function actions(): array { return [ 'scopehost/run' => [ self::class, 'apiRun' ] ]; }
	public static function nav(): array { return [ 'scopehost', 'Scope host', 52 ]; }
	public static function perm(): string { return '/_admin/scopearea/manage'; }
	public static function tabs(): array { return [ 'AdminSmokeScopeTab', 'AdminSmokePlainTab', 'AdminSmokeBadScopeTab', 'AdminSmokeForeignScopeTab', 'AdminSmokeNowhereTab', 'AdminSmokeTwinATab', 'AdminSmokeTwinBTab', 'AdminSmokeOutsideTab' ]; }
	public static function apiRun( array &$appData, array &$request ): void { \Nino\Http::ok( $request ); }
}

/** The module contributing the host */
class AdminSmokeScopeModule {
	public static function adminPanels( array &$appData ): array { return [ 'AdminSmokeScopeHost', 'AdminSmokeVictimPanel', 'AdminSmokeClaimHost', 'AdminSmokeSharedHostA', 'AdminSmokeSharedHostB', 'AdminSmokeDoorHost', 'AdminSmokeTopScopePanel' ]; }
}

/** What an account sees and reaches of the scope fixture: the tabs in the rail, the panes drawn, the tiles, and the status of an action of each tab */
function scopeProbe( array &$appData ): array {

	$visible = \Nino\Admin\Admin::visiblePanels( $appData );
	$tabs		 = array_keys( $visible['scopehost']['tabs'] ?? [] );
	$panes	 = \Nino\Admin\Panels::panesHtml( $visible );
	[ , $body ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'dashboard/summary' );
	$status = [];
	foreach( [ 'scopetab', 'plaintab', 'foreignscopetab', 'nowheretab', 'twinatab', 'twinbtab', 'outsidetab', 'doortab', 'victim', 'sharedtaba' ] as $action )
		[ $status[$action] ] = ninoCall( $appData, [ \Nino\Admin\Admin::class, 'handlePost' ], [], $action. ( $action === 'victim' ? '/fine' : '/run' ) );

	return [
		'tabs'		=> $tabs,
		'rail'		=> isset( $visible['scopehost'] ),
		'pane'		=> str_contains( $panes, 'id="admin-tab-scopetab"' ),
		'tile'		=> in_array( 'scopetab', array_column( $body['tiles'] ?? [], 'panel' ), true ),
		'scoped'	=> $status['scopetab'],
		'plain'		=> $status['plaintab'],
		'status'	=> $status,
		'shared'	=> array_keys( ( $visible['sharedhosta']['tabs'] ?? [] ) + ( $visible['sharedhostb']['tabs'] ?? [] ) ),
	];
}

/** The tab with a scope() is checked with Admin::scoped() wherever its right is asked, and a tab without one stays as it was */
function pinTabScope( array &$appData ): void {

	$data = $appData;
	$data['/nino/modules'] = [ 'AdminSmokeScopeModule' ];

	ninoWarnings();
	$registry = \Nino\Admin\Admin::panels( $data );
	$warnings = ninoWarnings();
	$tabs = $registry['scopehost']['tabs'] ?? [];

	check( 'a tab names its scope() in the registry, a tab without one has none', ( $tabs['scopetab']['scope'] ?? null ) === '/_admin/scopearea/' && ( $tabs['plaintab']['scope'] ?? null ) === '' );
	check( 'a scope() that does not end in a slash is a warning naming the tab, and the tab has no scope', ( $tabs['badscopetab']['scope'] ?? null ) === ''
		&& count( array_filter( $warnings, static fn( string $m ): bool => str_contains( $m, 'AdminSmokeBadScopeTab' ) && str_contains( $m, 'scope()' ) ) ) === 1 );

	check( 'a scope() at a panel of the top level is a warning naming the panel, and the panel has none', ( $registry['topscope']['scope'] ?? null ) === ''
		&& count( array_filter( $warnings, static fn( string $m ): bool => str_contains( $m, 'AdminSmokeTopScopePanel' ) && str_contains( $m, 'only a tab may' ) ) ) === 1 );

	// Only the door: nobody described the area, so the tab is there
	ninoUser( $data, 'scope-door@example.com', [ '/_admin/scopearea/manage', '/_admin/scopearea/plain' ] );
	$door = scopeProbe( $data );
	check( 'an account with only the door sees the tab with a scope, its pane and its tile, and its action runs', in_array( 'scopetab', $door['tabs'], true ) === true && $door['pane'] === true && $door['tile'] === true && $door['scoped'] === 200 );

	// Described, without the tab's right: another right of the area
	ninoUser( $data, 'scope-content@example.com', [ '/_admin/scopearea/manage', '/_admin/scopearea/plain', '/_admin/scopearea/content/*' ] );
	$other = scopeProbe( $data );
	check( 'an account described with another right of the area does not see the tab in the rail', in_array( 'scopetab', $other['tabs'], true ) === false );
	check( '...the address leads into no pane', $other['pane'] === false );
	check( '...it has no tile', $other['tile'] === false );
	check( '...and the action of the tab is refused with 403, without running', $other['scoped'] === 403 && AdminSmokeScopeTab::$ran === 1 );

	// Described with the right
	ninoUser( $data, 'scope-design@example.com', [ '/_admin/scopearea/manage', '/_admin/scopearea/content/*', '/_admin/scopearea/design' ] );
	$design = scopeProbe( $data );
	check( 'an account holding the right sees the tab, its pane and tile, and runs its action', in_array( 'scopetab', $design['tabs'], true ) === true && $design['pane'] === true && $design['tile'] === true && $design['scoped'] === 200 );

	// The tab without a scope() is what it always was: the plain right decides
	check( 'a tab without scope() is there for the account that holds its right, described or not', in_array( 'plaintab', $other['tabs'], true ) === true && $other['plain'] === 200 );
	ninoUser( $data, 'scope-nobody@example.com', [ '/_admin/scopearea/manage' ] );
	$bare = scopeProbe( $data );
	check( 'a tab without scope() - or with a scope() of the wrong shape - is not given to an account without its right, though the area is not described', in_array( 'plaintab', $bare['tabs'], true ) === false && $bare['plain'] === 403 && in_array( 'badscopetab', $bare['tabs'], true ) === false );

	// The door is part of the rule: scoped() alone would open the tab to an account nobody described in the area
	foreach( [ 'an account without any right' => [], 'an account with only the right of another panel' => [ '/_admin/elements/manage' ], 'an account described in another panel' => [ '/_admin/elements/manage', '/_admin/elements/services/*' ] ] as $what => $perms ) {
		$ran = AdminSmokeScopeTab::$ran;
		ninoUser( $data, 'scope-nodoor'. md5( $what ). '@example.com', $perms );
		$none = scopeProbe( $data );
		check( $what. ' gets neither the tab, its pane nor its tile, and its action is refused without running', $none['tabs'] === [] && $none['pane'] === false && $none['tile'] === false && $none['rail'] === false && $none['scoped'] === 403 && AdminSmokeScopeTab::$ran === $ran );
	}

	ninoUser( $data, 'scope-top-door@example.com', [ '/_admin/scopearea/manage' ] );
	$topDoor = \Nino\Admin\Admin::visiblePanels( $data );
	[ $topStatus ] = ninoCall( $data, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'topscope/run' );
	ninoUser( $data, 'scope-top-right@example.com', [ '/_admin/scopearea/top' ] );
	[ $topRight ] = ninoCall( $data, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'topscope/run' );
	check( 'a panel of the top level with a scope() is checked with its plain perm(): the door of an area does not open it, its right does', isset( $topDoor['topscope'] ) === false && $topStatus === 403 && $topRight === 200 );

	// A scope() lies where the permissions do: the area of another panel, or one nobody has anything in, is a plain permission and a warning
	ninoWarnings();
	\Nino\Admin\Admin::panels( array_merge( $data, [ '/nino/modules' => [ 'AdminSmokeScopeModule', 'AdminSmokeNoopModule' ] ] ) );
	$data['./_admin/panels'] = [];
	$warnings = ninoWarnings();
	$reaches = static fn( array $names ): int => count( array_filter( $warnings, static fn( string $m ): bool => array_reduce( $names, static fn( bool $all, string $n ): bool => $all && str_contains( $m, $n ), true ) ) );
	check( 'a scope() of the area of another panel is a warning naming the tab', $reaches( [ 'AdminSmokeForeignScopeTab' ] ) === 1 );
	check( 'a scope() of an area nobody has anything in is a warning naming the tab', $reaches( [ 'AdminSmokeNowhereTab' ] ) === 1 );
	check( 'a scope() the door of the panel does not lie in, though the perm() of the tab does, is a warning naming the tab', $reaches( [ 'AdminSmokeDoorTab' ] ) === 1 );
	check( 'a scope() the perm() of the tab does not lie in, though the door does, is a warning naming the tab', $reaches( [ 'AdminSmokeOutsideTab' ] ) === 1 );
	ninoUser( $data, 'scope-door2@example.com', [ '/_admin/scopearea/manage' ] );
	$door = scopeProbe( $data );
	check( 'both of them are plain permissions: the door does not show them and their actions are refused', in_array( 'foreignscopetab', $door['tabs'], true ) === false && in_array( 'nowheretab', $door['tabs'], true ) === false && in_array( 'outsidetab', $door['tabs'], true ) === false && $door['status']['foreignscopetab'] === 403 && $door['status']['nowheretab'] === 403 && $door['status']['outsidetab'] === 403 );
	ninoUser( $data, 'scope-outdoor@example.com', [ '/_admin/doorout/manage' ] );
	$outDoor = scopeProbe( $data );
	check( 'the door of a panel outside the scope() does not open the tab: it is a plain permission', $outDoor['status']['doortab'] === 403 && $outDoor['pane'] === false );
	ninoUser( $data, 'scope-right2@example.com', [ '/_admin/scopearea/foreign', '/_admin/scopearea/nowhere' ] );
	$right = scopeProbe( $data );
	check( '...and the right opens them', in_array( 'foreignscopetab', $right['tabs'], true ) === true && in_array( 'nowheretab', $right['tabs'], true ) === true && $right['status']['foreignscopetab'] === 200 && $right['status']['nowheretab'] === 200 );

	// An action asks for a permission and not for a tab: a tab of another panel naming the same string never loosens it
	ninoUser( $data, 'scope-victim@example.com', [ '/_admin/victim/manage' ] );
	$victim = scopeProbe( $data );
	check( 'a tab of an unrelated panel that names the right an action asks for does not open that action to an account that holds only its door', $victim['status']['victim'] === 403 && AdminSmokeVictimPanel::$ran === 0 );
	ninoUser( $data, 'scope-victim2@example.com', [ '/_admin/victim/manage', '/_admin/victim/secret' ] );
	check( '...and the account that holds the right runs it', scopeProbe( $data )['status']['victim'] === 200 );

	// Two tabs with the same perm() and a scope() each in different areas, and one of two panels: the strict rule on both sides, the rail and the action alike
	ninoUser( $data, 'scope-twin@example.com', [ '/_admin/scopearea/manage' ] );
	$twin = scopeProbe( $data );
	check( 'two tabs with one perm() and two scopes are strict: the door shows neither, and neither action runs', in_array( 'twinatab', $twin['tabs'], true ) === false && in_array( 'twinbtab', $twin['tabs'], true ) === false && $twin['status']['twinatab'] === 403 && $twin['status']['twinbtab'] === 403 );
	ninoUser( $data, 'scope-twin2@example.com', [ '/_admin/scopearea/manage', '/_admin/scopearea/content/*' ] );
	$twin = scopeProbe( $data );
	check( '...whichever area describes the account, rail and action agree', in_array( 'twinatab', $twin['tabs'], true ) === false && in_array( 'twinbtab', $twin['tabs'], true ) === false && $twin['status']['twinatab'] === 403 && $twin['status']['twinbtab'] === 403 );
	ninoUser( $data, 'scope-twin3@example.com', [ '/_admin/scopearea/twin' ] );
	$twin = scopeProbe( $data );
	check( '...and the right opens both', in_array( 'twinatab', $twin['tabs'], true ) === true && in_array( 'twinbtab', $twin['tabs'], true ) === true && $twin['status']['twinatab'] === 200 && $twin['status']['twinbtab'] === 200 );
	ninoUser( $data, 'scope-shared@example.com', [ '/_admin/shared/a' ] );
	$shared = scopeProbe( $data );
	check( 'two tabs of two panels with one perm() and one scope() are strict as well: the door shows none and the action is refused', $shared['shared'] === [] && $shared['status']['sharedtaba'] === 403 );

	// The strict rule where a panel without scope() shares the perm() of a tab with one
	ninoUser( $data, 'scope-mixed@example.com', [ '/_admin/scopearea/manage' ] );
	check( 'a panel without scope() that names the perm() of a scoped tab keeps the strict check for the action', ( static function() use ( &$data ): bool {
		$mixed = $data;
		$mixed['/nino/modules'] = [ 'AdminSmokeMixedModule' ];
		[ $status ] = ninoCall( $mixed, [ \Nino\Admin\Admin::class, 'handlePost' ], [], 'mixedtab/run' );
		return $status === 403 && isset( \Nino\Admin\Admin::visiblePanels( $mixed )['mixedhost']['tabs']['mixedtab'] ) === false;
	} )() );
}

/** A tab with a scope() whose perm() a plain panel names as well */
class AdminSmokeMixedTab {
	public static function actions(): array { return [ 'mixedtab/run' => [ self::class, 'apiRun' ] ]; }
	public static function nav(): array { return [ 'mixedtab', 'Mixed tab', 50 ]; }
	public static function perm(): string { return '/_admin/scopearea/mixed'; }
	public static function scope(): string { return '/_admin/scopearea/'; }
	public static function apiRun( array &$appData, array &$request ): void {
		if( \Nino\Admin\Admin::guardPerm( $appData, $request, self::perm() ) === false )
			return;
		\Nino\Http::ok( $request );
	}
}
class AdminSmokeMixedHost {
	public static function actions(): array { return []; }
	public static function nav(): array { return [ 'mixedhost', 'Mixed host', 53 ]; }
	public static function perm(): string { return '/_admin/scopearea/manage'; }
	public static function tabs(): array { return [ 'AdminSmokeMixedTab' ]; }
}
class AdminSmokeMixedPlain {
	public static function actions(): array { return []; }
	public static function nav(): array { return [ 'mixedplain', 'Mixed plain', 54 ]; }
	public static function perm(): string { return '/_admin/scopearea/mixed'; }
}
class AdminSmokeMixedModule {
	public static function adminPanels( array &$appData ): array { return [ 'AdminSmokeMixedHost', 'AdminSmokeMixedPlain' ]; }
}
class AdminSmokeNoopModule {
	public static function adminPanels( array &$appData ): array { return []; }
}
