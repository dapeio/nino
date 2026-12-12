<?php
declare(strict_types=1);

/**
 *	Nino								A compact filesystembased php framework
 *	page-look-smoke.php	Test of the look of a page, the way it gets to the document: \Nino\Components::pageLooks() - what a theme answers for the
 *											page -, the call [page look="..."] of \Nino\Modules\Template, and the class that \Nino\Html::response() puts on the <html>
 *											(page--look-<look>) and on the <body> (page--ground-<word>) of a page of the site, before anything is kept of it. Also the
 *											word of a preview that forces a look, \Nino\Preview::look(). Runs against an isolated sandbox directory, never touches the
 *											real project data.
 *
 *	Usage: php tests/page-look-smoke.php
 */

require __DIR__. '/harness.php';

$ignored = ninoWarnings();

$appData = ninoSandbox( 'page-look' );
$sandbox = ninoSandboxDir( $appData );

echo "Sandbox: $sandbox\n\n";

foreach( [ 'private/templates', 'private/text', 'private/data' ] as $directory )
	mkdir( $sandbox. '/'. $directory, 0777, true );

$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$perm = '/_admin/preview/manage';

\Nino\Csrf::init( $appData );
\Nino\Html::init( $appData );
\Nino\Modules\Template::init( $appData );

// The scaffold of the site, in two halves, as the library has it: the document opens in the first
$write = static function( string $name, string $text ) use ( &$appData ): void {
	file_put_contents( \Nino\Filesystem::path( $appData, '/templates/'. $name. '.tpl' ), $text );
};
$write( 'html-header', "<!DOCTYPE html>\n<html lang=\"de\"><head><title>t</title></head><body>" );
$write( 'html-footer', '</body></html>' );
$write( 'portal-header', '<!DOCTYPE html><html lang="de"><head></head><body class="portal">' );

$scaffold = '[template /templates/html-header]';
$footer = '[template /templates/html-footer]';

// What a theme answers for the page: the callback is asked with the name page
$answer = new ArrayObject( [] );
$asked = new ArrayObject( [ 0 ] );
\Nino\Callbacks::registerCallback( $appData, \Nino\Components::LOOKS, static function( array &$appData, mixed &$args ) use ( $answer, $asked ): ?array {

	if( ( $args['name'] ?? '' ) !== 'page' || $answer->count() === 0 )
		return null;

	$asked[0]++;

	return $answer->getArrayCopy() + $args;
} );

$theme = [ 'looks' => [ 'narrow', 'dark', 'quiet' ], 'standard' => 'regular', 'labels' => [ 'narrow' => 'Narrow', 'dark' => [ 'de_DE' => 'Dunkel', 'en_US' => 'Dark' ], 'quiet' => 'Quiet' ], 'grounds' => [ 'dark' => 'dark' ], 'hidden' => [ 'quiet' ] ];
$set = static function( array $change ) use ( $answer, $theme ): void {

	foreach( $answer->getArrayCopy() as $key => $value )
		unset( $answer[$key] );

	foreach( $change === [ 'none' ] ? [] : $change + $theme as $key => $value )
		$answer[$key] = $value;
};

/**
 *	A page of the site drawn as a response is: the body is the source, the request is a visit of its own, the register of the page stands as the page left it
 */
$respond = static function( string $source, array &$app = null, string $query = '' ) use ( &$appData ): string {

	$app ??= $appData;
	$request = ninoVisit( $app, '/x'. ( $query === '' ? '' : '?'. $query ) );
	\Nino\Preview::held( $app, $request, 'probe', '/_admin/preview/manage' );
	$request['/nino/http/response']['body'] = $source;
	\Nino\Html::response( $app, $request );

	return (string) $request['/nino/http/response']['body'];
};

$plain = "<!DOCTYPE html>\n<html lang=\"de\"><head><title>t</title></head><body>";

echo "Components::pageLooks - what a theme answers for the page\n";

$set( [ 'none' ] );
check( 'a site that no callback answers for has no looks of the page: regular is the standard, nothing else', \Nino\Components::pageLooks( $appData ) === [ 'standard' => 'regular', 'looks' => [], 'grounds' => [], 'hidden' => [] ] );

$set( [] );
$looks = \Nino\Components::pageLooks( $appData );
check( 'an answer is the looks - by their words, with the label each has or null - the standard, the grounds and the looks that are hidden',
	$looks === [ 'standard' => 'regular', 'looks' => [ 'narrow' => 'Narrow', 'dark' => [ 'de_DE' => 'Dunkel', 'en_US' => 'Dark' ], 'quiet' => 'Quiet' ], 'grounds' => [ 'dark' => 'dark' ], 'hidden' => [ 'quiet' ] ] );

$set( [ 'standard' => 'narrow', 'labels' => [ 'narrow' => 'Narrow' ] ] );
check( '...a standard that is a look of the answer; a look with no label has null, the labels of words that are no look fall away',
	\Nino\Components::pageLooks( $appData )['standard'] === 'narrow' && \Nino\Components::pageLooks( $appData )['looks']['dark'] === null );

$set( [ 'grounds' => [ 'dark' => 'none', 'narrow' => 'night', 'nope' => 'dark', 'quiet' => 'tint', 'dark-' => 'dark' ], 'hidden' => [ 'quiet', 'nope', 3 ] ] );
check( '...a ground that is none, one that is no ground and one of a word that is no look fall away, and so do the hidden words that are no look',
	\Nino\Components::pageLooks( $appData )['grounds'] === [ 'quiet' => 'tint' ] && \Nino\Components::pageLooks( $appData )['hidden'] === [ 'quiet' ] );

$wrongAnswers = [];

foreach( [
	'a standard that is no look'			=> [ 'standard' => 'wide' ],
	'regular among the looks'				=> [ 'looks' => [ 'regular', 'narrow' ] ],
	'a look that is a word with a quote'	=> [ 'looks' => [ 'a"b' ] ],
	'a look with a capital'					=> [ 'looks' => [ 'Narrow' ] ],
	'a look longer than a name'			=> [ 'looks' => [ str_repeat( 'x', \Nino\Components::NAME_LENGTH + 1 ) ] ],
	'a look that is a number'				=> [ 'looks' => [ 1 ] ],
	'looks that are a map'					=> [ 'looks' => [ 'a' => 'narrow' ] ],
	'looks that are a text'					=> [ 'looks' => 'narrow' ],
	'a standard that is a list'			=> [ 'standard' => [ 'narrow' ] ],
] as $label => $change ) {

	$set( $change );
	ninoWarnings();

	if( \Nino\Components::pageLooks( $appData ) !== [ 'standard' => 'regular', 'looks' => [], 'grounds' => [], 'hidden' => [] ] )
		$wrongAnswers[] = $label;
}

check( '...an answer that is not that shape - a standard that is no look, regular or a word that is no word among the looks - is no answer: the page has no looks'. ( $wrongAnswers === [] ? '' : ' - taken: '. implode( ', ', $wrongAnswers ) ), $wrongAnswers === [] );

$set( [ 'looks' => [], 'standard' => 'regular' ] );
ninoWarnings();
check( '...and so is an answer with no looks', \Nino\Components::pageLooks( $appData )['looks'] === [] );

echo "\n[page look=\"...\"] - the call\n";

$set( [] );
$app = $appData;
check( 'the call draws nothing: a page is what it is without it', \Nino\Html::renderHtml( $app, 'A[page look="narrow"]B' ) === 'AB' );
check( '...and says its word in the register of the request, which nothing else reads', ( $app[\Nino\Components::PAGE_REGISTER] ?? null ) === [ 'look' => 'narrow' ] );

$wrongCalls = [];

foreach( [
	'no attribute'								=> '[page]',
	'a source'									=> '[page /narrow]',
	'a word with no name'					=> '[page narrow]',
	'another attribute'						=> '[page look="narrow" id="x"]',
	'only another attribute'				=> '[page id="narrow"]',
	'a word with a capital'				=> '[page look="Narrow"]',
	'a word that starts with a digit'	=> '[page look="1narrow"]',
	'a word with a space'					=> '[page look="a b"]',
	'a word with two hyphens'			=> '[page look="a--b"]',
	'a word that is empty'				=> '[page look=""]',
	'a word longer than a name'			=> '[page look="'. str_repeat( 'x', \Nino\Components::NAME_LENGTH + 1 ). '"]',
	'a word that is a fill'				=> '[page look="[[/project/website/html/lang]]"]',
	'a word that is a call'				=> '[page look="[template /templates/html-header]"]',
	'a word that closes the attribute'	=> '[page look="a&quot; onload=&quot;x"]',
] as $label => $call ) {

	$app = $appData;
	ninoWarnings();
	$drawn = \Nino\Html::renderHtml( $app, $call );
	$logged = ninoWarnings();

	if( $drawn !== '' || isset( $app[\Nino\Components::PAGE_REGISTER]['look'] ) === true || ( $label !== 'no attribute' && $label !== 'a source' && $label !== 'a word with no name' && $label !== 'only another attribute' && ( count( $logged ) !== 1 || str_contains( (string) json_encode( $logged ), 'is no look of the page' ) === false ) ) )
		$wrongCalls[] = $label. ' ('. json_encode( [ $drawn, $app[\Nino\Components::PAGE_REGISTER] ?? null, $logged ] ). ')';
}

check( 'a call that is none - no look, another attribute, a source, a word that is no slug, a fill, a call - draws nothing and chooses nothing, and the log says so once'. ( $wrongCalls === [] ? '' : ' - wrong: '. implode( ' | ', $wrongCalls ) ), $wrongCalls === [] );

$app = $appData;
check( 'the register takes a word that is a slug once, and nothing else: a word with a capital, a quote, a space or a digit in front, one longer than a name, and a second word are refused, and nothing is kept of them',
	array_filter( [ 'Narrow', 'a"b', 'a b', '1a', '', str_repeat( 'x', \Nino\Components::NAME_LENGTH + 1 ), 'a--b', 'a-' ], static function( string $look ) use ( &$app ): bool { return \Nino\Components::pageChoose( $app, $look ); } ) === []
	&& isset( $app[\Nino\Components::PAGE_REGISTER] ) === false && \Nino\Components::pageChoose( $app, 'narrow' ) === true && \Nino\Components::pageChoose( $app, 'dark' ) === false && $app[\Nino\Components::PAGE_REGISTER]['look'] === 'narrow' );

$app = $appData;
ninoWarnings();
\Nino\Html::renderHtml( $app, '[page look="narrow"][page look="dark"][page look="dark"]' );
$logged = ninoWarnings();
\Nino\Html::renderHtml( $app, '[page look="gold"]' );
check( 'a second call of a page is said in the log, once for a look however often it stands, and the first stands', ( $app[\Nino\Components::PAGE_REGISTER]['look'] ?? '' ) === 'narrow' && count( $logged ) === 1 && count( ninoWarnings() ) === 1 );

$app = $appData;
\Nino\Html::renderHtml( $app, '[page look="a-b"]' );
$twoWords = $app[\Nino\Components::PAGE_REGISTER]['look'] ?? '';
$app = $appData;
\Nino\Html::renderHtml( $app, $scaffold. '[page look="narrow"]' );
check( 'a word of two words is a look, the scaffold is told to the register by the page that draws it, and the call draws no text of its own',
	$twoWords === 'a-b' && ( $app[\Nino\Components::PAGE_REGISTER] ?? null ) === [ 'scaffold' => true, 'look' => 'narrow' ] );

$app = $appData;
\Nino\Html::renderHtml( $app, '[template /templates/html-footer]' );
check( 'the footer of the scaffold is no document that opens: it tells the register nothing', isset( $app[\Nino\Components::PAGE_REGISTER] ) === false );

$app = $appData;
\Nino\Html::renderHtml( $app, '[frame /templates/frame-header]' );
check( 'a page that draws its scaffold by [frame] has drawn it as well', ( $app[\Nino\Components::PAGE_REGISTER]['scaffold'] ?? false ) === true );

echo "\nThe class on the <html> - Html::response()\n";

$set( [] );
check( 'a page that chooses a look has it as the class of its <html>, in front of the attributes it has, and nothing else of the document is touched',
	$respond( $scaffold. '[page look="narrow"]TEXT'. $footer ) === "<!DOCTYPE html>\n<html class=\"page--look-narrow\" lang=\"de\"><head><title>t</title></head><body>TEXT</body></html>" );

check( '...a look that stands on a ground has the class of the ground on the <body>, and the <html> has the look',
	$respond( $scaffold. '[page look="dark"]T'. $footer ) === "<!DOCTYPE html>\n<html class=\"page--look-dark\" lang=\"de\"><head><title>t</title></head><body class=\"page--ground-dark\">T</body></html>" );

check( '...a hidden look is a look that a page has all the same', str_contains( $respond( $scaffold. '[page look="quiet"]T'. $footer ), '<html class="page--look-quiet" lang="de">' ) === true );

check( 'a page that chooses none has the standard of the theme: regular has no class, and the document is as it was',
	$respond( $scaffold. 'T'. $footer ) === $plain. 'T</body></html>' );

$set( [ 'standard' => 'narrow' ] );
check( '...and a look that the theme made the standard is the class of every page of the site that has chosen none', str_contains( $respond( $scaffold. 'T'. $footer ), '<html class="page--look-narrow" lang="de">' ) === true );
check( '...a page that chooses a look has that one, and one that chooses regular has no class', str_contains( $respond( $scaffold. '[page look="dark"]T'. $footer ), '<html class="page--look-dark"' ) === true
	&& $respond( $scaffold. '[page look="regular"]T'. $footer ) === $plain. 'T</body></html>' );
check( '...a look that the theme has not is the standard, whether it was a look once or never', str_contains( $respond( $scaffold. '[page look="gone"]T'. $footer ), '<html class="page--look-narrow"' ) === true
	&& substr_count( $respond( $scaffold. '[page look="gone"]T'. $footer ), 'class=' ) === 1 );

$set( [ 'standard' => 'dark' ] );
check( '...with a ground, the standard has it on the <body> as well', str_contains( $respond( $scaffold. 'T'. $footer ), '<body class="page--ground-dark">' ) === true );
check( '...and a page that chooses another look has no ground of the standard', str_contains( $respond( $scaffold. '[page look="narrow"]T'. $footer ), 'page--ground' ) === false );

$set( [] );

echo "\nThe attributes the document has\n";

$write( 'html-header', "<!DOCTYPE html>\n<html lang=\"de\" class=\"home dark\" data-x='class=\"no\"'><head></head><body id=\"b\" class=\"site\">" );
$classed = $respond( $scaffold. '[page look="dark"]T'. $footer );
check( 'an <html> that has a class gets the word in the class it has - one class attribute, the words it had first - and so has a <body>',
	$classed === "<!DOCTYPE html>\n<html lang=\"de\" class=\"home dark page--look-dark\" data-x='class=\"no\"'><head></head><body id=\"b\" class=\"site page--ground-dark\">T</body></html>" );

$write( 'html-header', "<html lang='de' CLASS='home'><body CLASS=site>" );
check( '...a class in single quotes, in capitals or with no quotes is the class: the quotes it has are kept, and one with none gets double ones',
	$respond( $scaffold. '[page look="dark"]T'. $footer ) === "<html lang='de' class='home page--look-dark'><body class=\"site page--ground-dark\">T</body></html>" );

$write( 'html-header', '<html lang="de" title=\'a class="b"\' data-class="c"><body title=\'class="b"\'>' );
check( '...the text class= in the value of another attribute is no class, and neither is the name of an attribute that ends in class',
	$respond( $scaffold. '[page look="dark"]T'. $footer ) === '<html class="page--look-dark" lang="de" title=\'a class="b"\' data-class="c"><body class="page--ground-dark" title=\'class="b"\'>T</body></html>' );

$write( 'html-header', '<html class="page--look-dark x"><body class="page--ground-dark">' );
check( '...a word that is in the class already is not written twice', $respond( $scaffold. '[page look="dark"]T'. $footer ) === '<html class="page--look-dark x"><body class="page--ground-dark">T</body></html>' );

$write( 'html-header', "<!-- a <html> in a comment --><!DOCTYPE html>\n<!-- <body> --><html><head><!-- <body> --></head><body>" );
check( '...an <html> that is the first tag, behind a doctype and comments, and a <body> behind it: a tag in a comment before the document is no tag of it',
	str_starts_with( $respond( $scaffold. '[page look="dark"]T'. $footer ), "<!-- a <html> in a comment --><!DOCTYPE html>\n<!-- <body> --><html class=\"page--look-dark\"><head>" ) === true );

$write( 'html-header', '<html lang="de"><head></head><body>' );
check( 'a body that is the text of the page before its <html> is no document of the site: no <html> that opens it, no class', $respond( 'X<html lang="de"><body>[page look="dark"]' ) === 'X<html lang="de"><body>' );
$write( 'html-header', "<!DOCTYPE html>\n<html lang=\"de\"><head><title>t</title></head><body>" );

echo "\nWhat is no page of the site\n";

check( 'a page that draws no scaffold and calls no [page] - a document of its own, a template of the workbench, the portal - has no class, whatever the standard is',
	$respond( '<!DOCTYPE html><html lang="de"><body>TEXT</body></html>' ) === '<!DOCTYPE html><html lang="de"><body>TEXT</body></html>'
	&& $respond( '[template /templates/portal-header]TEXT</body></html>' ) === '<!DOCTYPE html><html lang="de"><head></head><body class="portal">TEXT</body></html>' );

$set( [ 'standard' => 'narrow' ] );
check( '...with a standard that is a look, as well',
	$respond( '<!DOCTYPE html><html lang="de"><body>TEXT</body></html>' ) === '<!DOCTYPE html><html lang="de"><body>TEXT</body></html>'
	&& $respond( '[template /templates/portal-header]TEXT</body></html>' ) === '<!DOCTYPE html><html lang="de"><head></head><body class="portal">TEXT</body></html>' );
check( 'a page of a document of its own that calls [page] has what it chose', $respond( '<html lang="de"><body>[page look="dark"]T</body></html>' ) === '<html class="page--look-dark" lang="de"><body class="page--ground-dark">T</body></html>' );
check( 'a body that is no html at all - a fragment, a text - is as it was', $respond( '[page look="dark"]A fragment' ) === 'A fragment' && $respond( $scaffold ) !== '' );

$set( [] );
$app = $appData;
$first = $respond( $scaffold. '[page look="dark"]T'. $footer, $app );
$second = $respond( '<html lang="de"><body>T</body></html>', $app );
check( 'the register is the page\'s own: what a page said is gone when its response is written, and the next response of the same request state has none of it',
	str_contains( $first, 'page--look-dark' ) === true && $second === '<html lang="de"><body>T</body></html>' && isset( $app[\Nino\Components::PAGE_REGISTER] ) === false );

$set( [ 'none' ] );
check( 'a site without looks of the page - no theme, no answer - writes nothing, whatever a page says: the page is what it was',
	$respond( $scaffold. '[page look="narrow"]T'. $footer ) === $plain. 'T</body></html>' );

echo "\nThe words of the class are the theme's\n";

$set( [ 'looks' => [ 'a"b', 'narrow' ], 'standard' => 'a"b' ] );
ninoWarnings();
check( 'a look that is no word is no look: the page has none of what a callback says, and no class that breaks the attribute is written',
	$respond( $scaffold. '[page look="a&quot;b"]T'. $footer ) === $plain. 'T</body></html>' );

$set( [ 'grounds' => [ 'narrow' => 'dark" onload="x' ] ] );
check( '...a ground that is no word of the grounds is none, and the <body> has no class of it', $respond( $scaffold. '[page look="narrow"]T'. $footer ) === "<!DOCTYPE html>\n<html class=\"page--look-narrow\" lang=\"de\"><head><title>t</title></head><body>T</body></html>" );
$set( [] );

echo "\nPreview - the look that a tool asks for\n";

ninoUser( $appData, 'owner@example.com', [ $perm ] );
$token = \Nino\Preview::issue( $appData, 'probe', $perm, [ 'source' => 'draft' ] );
$ask = 'nino-preview='. $token;
$bare = $appData;
unset( $bare['./nino/preview/held'] );

$set( [] );
check( 'a request that holds a draft and asks for a look has the page in that look, whether the page chooses another or none',
	str_contains( $respond( $scaffold. 'T'. $footer, $appData, $ask. '&'. \Nino\Preview::LOOK. '=narrow' ), '<html class="page--look-narrow" lang="de">' ) === true
	&& str_contains( $respond( $scaffold. '[page look="dark"]T'. $footer, $appData, $ask. '&'. \Nino\Preview::LOOK. '=narrow' ), '<html class="page--look-narrow" lang="de">' ) === true
	&& str_contains( $respond( $scaffold. '[page look="dark"]T'. $footer, $appData, $ask. '&'. \Nino\Preview::LOOK. '=narrow' ), 'page--ground' ) === false );
check( '...the look with a ground has it on the <body>, and a hidden one is a look', str_contains( $respond( $scaffold. 'T'. $footer, $appData, $ask. '&'. \Nino\Preview::LOOK. '=dark' ), '<body class="page--ground-dark">' ) === true
	&& str_contains( $respond( $scaffold. 'T'. $footer, $appData, $ask. '&'. \Nino\Preview::LOOK. '=quiet' ), 'page--look-quiet' ) === true );

$set( [ 'standard' => 'narrow' ] );
check( '...regular asks for none, which is stronger than the page and than the standard', $respond( $scaffold. '[page look="dark"]T'. $footer, $appData, $ask. '&'. \Nino\Preview::LOOK. '=regular' ) === $plain. 'T</body></html>' );
check( '...a word that is no look of the site, or no word, asks for nothing: the page has the look it chose, or the standard',
	str_contains( $respond( $scaffold. '[page look="dark"]T'. $footer, $appData, $ask. '&'. \Nino\Preview::LOOK. '=gone' ), '<html class="page--look-dark"' ) === true
	&& str_contains( $respond( $scaffold. 'T'. $footer, $appData, $ask. '&'. \Nino\Preview::LOOK. '=x%22%20onload%3D1' ), '<html class="page--look-narrow" lang="de">' ) === true
	&& str_contains( $respond( $scaffold. 'T'. $footer, $appData, $ask. '&'. \Nino\Preview::LOOK. '[]=dark' ), '<html class="page--look-narrow" lang="de">' ) === true );
check( '...and a request that holds no draft has no use of the word, whatever its query says: the page of the visitors has the look it chose',
	str_contains( $respond( $scaffold. '[page look="dark"]T'. $footer, $bare, \Nino\Preview::LOOK. '=narrow' ), '<html class="page--look-dark"' ) === true
	&& $respond( $scaffold. '[page look="dark"]T'. $footer, $bare, 'nino-preview='. str_repeat( 'a', 32 ). '&'. \Nino\Preview::LOOK. '=regular' ) !== $plain. 'T</body></html>'
	&& \Nino\Preview::look( $bare, [ '/nino/http/request' => [ 'query' => [ \Nino\Preview::LOOK => 'narrow' ] ] ] ) === '' );
check( '...a page that is no page of the site has no look by it either', $respond( '<html lang="de"><body>T</body></html>', $appData, $ask. '&'. \Nino\Preview::LOOK. '=narrow' ) === '<html lang="de"><body>T</body></html>' );

ninoDone( $appData );
