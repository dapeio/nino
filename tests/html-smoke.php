<?php
declare(strict_types=1);

/**
 *	Nino								A compact filesystembased php framework
 *	html-smoke.php			Dependency-free smoke test for \Nino\Html: resolveTextfill(), the
 *											formats of a field - sanitizeHtml() with its profiles,
 *											detectFormat(), fieldFormat(), fieldValue() - as the element
 *											shortcodes apply them, the [json] shortcode, and the fills of
 *											another language, the address of the site and a fill taken back,
 *											the fallback of the fills to another language and the helpers
 *											of \Nino\Locales it reads.
 *											Runs against an isolated sandbox directory, never touches the real
 *											project data.
 *
 *	Usage: php tests/html-smoke.php
 */

require __DIR__. '/harness.php';

// Build an isolated sandbox appData, bypassing Nino\init()'s session/error-handler bootstrap
$appData = ninoSandbox( 'html' );
$sandbox = ninoSandboxDir( $appData );

echo "Sandbox: $sandbox\n\n";


// --- Html::resolveTextfill ---------------------------------------------------

echo "Html::resolveTextfill - what [[key]] would put into a page, nested fills resolved\n";

\Nino\Html::addFills( $appData, [
	'/seed/resolve/plain' 	=> 'Hello',
	'/seed/resolve/nested' 	=> 'Dear [[/seed/resolve/plain]], see [[/seed/resolve/deeper]]',
	'/seed/resolve/deeper' 	=> '[[/seed/resolve/plain]] again',
	'/seed/resolve/empty' 	=> '',
	'/seed/resolve/loop' 		=> '[[/seed/resolve/loop]]',
	'/seed/resolve/code' 		=> 'a [json /seed/resolve/plain] b',
], 'de_DE' );
\Nino\Html::addFills( $appData, [ '/seed/resolve/runtime' => 'runtime value' ], '*' );
\Nino\Locales::setCurrentLocale( $appData, 'de_DE' );
check( 'a value comes as it is', \Nino\Html::resolveTextfill( $appData, '/seed/resolve/plain' ) === 'Hello' );
check( '...with the fills inside it resolved, the ones inside those too', \Nino\Html::resolveTextfill( $appData, '/seed/resolve/nested' ) === 'Dear Hello, see Hello again' );
check( '...a runtime fill as well', \Nino\Html::resolveTextfill( $appData, '/seed/resolve/runtime' ) === 'runtime value' );
check( 'a key with no value is null, a key with an empty one is the empty string', \Nino\Html::resolveTextfill( $appData, '/seed/resolve/nope' ) === null && \Nino\Html::resolveTextfill( $appData, '/seed/resolve/empty' ) === '' );
check( 'a value that names itself ends after ten passes', str_contains( (string) \Nino\Html::resolveTextfill( $appData, '/seed/resolve/loop' ), '[[/seed/resolve/loop]]' ) === true );
check( 'no shortcode is run, and nothing is escaped', \Nino\Html::resolveTextfill( $appData, '/seed/resolve/code' ) === 'a [json /seed/resolve/plain] b' );
check( 'the language is the current one', \Nino\Html::resolveTextfill( $appData, '/seed/resolve/plain' ) === 'Hello' && ( \Nino\Locales::setCurrentLocale( $appData, 'en_US' ) === 'en_US' ) && \Nino\Html::resolveTextfill( $appData, '/seed/resolve/plain' ) === null );
\Nino\Locales::setCurrentLocale( $appData, 'de_DE' );
check( '[json] gives the strings it always gave, from the same rule', \Nino\Html::doJsonShortcode( $appData, [ '/seed/resolve/nested' ] ) === '"Dear Hello, see Hello again"'
	&& \Nino\Html::doJsonShortcode( $appData, [ '/seed/resolve/nope' ] ) === '""' && \Nino\Html::doJsonShortcode( $appData, [] ) === '""' );

// Text lives in /text, whatever '/nino/locales/textfiles' says. The key stays
// in AppData::DEFAULTS for catalogue features that read it, and a config.php
// may hold another value - the site must not render words the Text panel
// does not edit
$textDirApp = $appData;
$textDirApp['./nino/filesystem/path']				= $sandbox. '/textdir';
$textDirApp['./nino/filesystem/contentpath']	= $sandbox. '/textdir/private';
$textDirApp['./nino/filesystem/cache']			= [];
$textDirApp['/nino/locales/textfiles']			= '/text2';
\Nino\Filesystem::putFileContent( $textDirApp, '/text/de_DE.php', [ '[[/seed/textdir/probe]]' => 'from /text' ] );
\Nino\Filesystem::putFileContent( $textDirApp, '/text2/de_DE.php', [ '[[/seed/textdir/probe]]' => 'from /text2' ] );
check( 'a page reads its words from /text, whatever /nino/locales/textfiles says', ( \Nino\Html::getFills( $textDirApp )['[[/seed/textdir/probe]]'] ?? null ) === 'from /text' );

$textDirReaders = [];
foreach( [ '/../_nino', '/../_admin' ] as $textDirRoot )
	foreach( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( __DIR__. $textDirRoot, \FilesystemIterator::SKIP_DOTS ) ) as $textDirFile )
		if( $textDirFile->getExtension() === 'php' && str_contains( (string) file_get_contents( $textDirFile->getPathname() ), "'/nino/locales/textfiles'" ) === true )
			$textDirReaders[] = basename( $textDirFile->getPathname() );
check( '...and nothing in the kernel or the workbench reads the key but its own default', $textDirReaders === [ 'AppData.php' ] );

echo "\n";

// --- Html formats: line breaks, paragraphs and lists ---------------------
//
// sanitizeHtml() has three profiles. 'inline' is what it always was - the
// five tags - plus one space where an unwrapped block kept two runs apart;
// 'lines' adds <br>, 'blocks' paragraphs and lists. A field names which it
// keeps (fieldFormat()), a text key has it stored or read from its value
// (detectFormat()), and fieldValue() is the one rule every renderer applies.

echo "Html - formats, fieldValue() and the element shortcodes\n";

// [element], [elements] and [elementvalues] are the Elements module's own,
// registered by its init() - which the sandbox never runs
\Nino\Modules\Elements::init( $appData );

check( 'Html::FORMATS lists the four formats, narrowest first', \Nino\Html::FORMATS === [ 'plain', 'inline', 'lines', 'blocks' ] );

// What inline already did, byte for byte - the vectors are the ones the Text,
// Elements and Translations tests pin on their own
foreach( [
	'<strong><em>Bold Italic</em></strong> <code>const x = 1;</code> <script>alert(1)</script> <a href="javascript:alert(2)">bad</a> <a href="/ok">good</a> <img src=x onerror=alert(3)>',
	'pasted <strong>one</strong></div> and the rest',
	'a</div>b <em>c</em>',
	'before <div>inside</div> after',
	'<strong>Fett</strong> und [template /templates/mail-owner]',
	'plain text',
] as $vector )
	check( 'inline keeps '. substr( $vector, 0, 40 ). ' as it was', \Nino\Html::sanitizeHtml( $vector, 'inline' ) === \Nino\Html::sanitizeHtml( $vector ) );

check( 'a format that is not one is read as inline, and plain is not a html format', \Nino\Html::sanitizeHtml( 'a<br>b', 'nonsense' ) === 'a b' && \Nino\Html::sanitizeHtml( 'a<br>b', 'plain' ) === 'a b' );

// The glue: an unwrapped block used to join its neighbours ('Grill.Zweiter')
check( 'inline leaves a space where a paragraph ended', \Nino\Html::sanitizeHtml( '<p>Grill.</p><p>Zweiter Absatz</p>' ) === 'Grill. Zweiter Absatz' );
check( '...a break, a list and a div the same', \Nino\Html::sanitizeHtml( 'Danke.<br>Gruss' ) === 'Danke. Gruss'
	&& \Nino\Html::sanitizeHtml( '<ul><li>a</li><li>b</li></ul>' ) === 'a b'
	&& \Nino\Html::sanitizeHtml( '<div>x</div><div>y</div>' ) === 'x y' );
check( '...and none where a space is there already, or at an end', \Nino\Html::sanitizeHtml( 'a <p>b</p>' ) === 'a b' && \Nino\Html::sanitizeHtml( '<p>a</p> b' ) === 'a b' && \Nino\Html::sanitizeHtml( '<p>a</p>' ) === 'a' );
check( '...Posts\' pinned heading vector keeps its words apart', \Nino\Html::sanitizeHtml( '<h2>Not a heading</h2>Second.' ) === 'Not a heading Second.' );

// lines
check( 'lines: a newline of the text is a <br>', \Nino\Html::sanitizeHtml( "Street 1\n12345 City", 'lines' ) === 'Street 1<br>12345 City' );
check( 'lines: a newline straight after a <br> is source formatting, not a second break', \Nino\Html::sanitizeHtml( "a<br>\nb", 'lines' ) === 'a<br>b' );
check( 'lines: a block that ends is a break, a break at either end is not a line', \Nino\Html::sanitizeHtml( '<p>x</p><p>y</p>', 'lines' ) === 'x<br>y' && \Nino\Html::sanitizeHtml( '<br>a<br>', 'lines' ) === 'a' );
check( 'lines: the inline tags stay, with a break inside one, and everything else goes', \Nino\Html::sanitizeHtml( '<strong>a<br>b</strong><script>x</script><u>c</u>', 'lines' ) === '<strong>a<br>b</strong>c' );
check( 'lines: blank lines the text had are kept', \Nino\Html::sanitizeHtml( "a\n\nb", 'lines' ) === 'a<br><br>b' );

// blocks
$blocks = [
	'<p>Grill.</p><p>Zweiter Absatz</p><ul><li>a</li><li>b</li></ul>'	=> '<p>Grill.</p><p>Zweiter Absatz</p><ul><li>a</li><li>b</li></ul>',
	"Grill.\n\nZweiter Absatz\nmit Umbruch"															=> '<p>Grill.</p><p>Zweiter Absatz<br>mit Umbruch</p>',
	'loose <strong>x</strong><p>para</p>tail'														=> '<p>loose <strong>x</strong></p><p>para</p><p>tail</p>',
	'<li>stray</li><ul>junk<li>ok</li><p>bad</p></ul>'									=> '<p>stray</p><ul><li>junk</li><li>ok</li><li>bad</li></ul>',
	'<p><ul><li>nested</li></ul></p>'																		=> '<ul><li>nested</li></ul>',
	'<h2>Title</h2><div>Box</div><blockquote>Said</blockquote>'					=> '<p>Title</p><p>Box</p><p>Said</p>',
	'<strong><p>in strong</p></strong>'																	=> '<p><strong>in strong</strong></p>',
	'<p><strong><em>deep</em></strong> <a href="javascript:x">j</a> <a href="/ok" onclick="x()">k</a></p>'	=> '<p><strong>deep</strong> j <a href="/ok">k</a></p>',
	"<p>a</p>\n<p>b</p>"																								=> '<p>a</p><p>b</p>',
	'<p><br></p><p>x</p><p></p><ul></ul><ol><li><br></li></ol>'				=> '<p>x</p>',
	'<ol><li><br></li><li>one<br>two</li></ol>'													=> '<ol><li>one<br>two</li></ol>',
	'<p>[template /templates/mail-owner]</p><script>alert(1)</script>'	=> '<p>[template /templates/mail-owner]</p>',
	'<table><tr><td>cell</td></tr></table>'															=> '<p>cell</p>',
	"<strong>a\n\nb</strong>"																			=> '<p><strong>a<br><br>b</strong></p>',
	"<a href=\"/x\">a\n\nb</a>"																		=> '<p><a href="/x">a<br><br>b</a></p>',
	'<li>a</li><li>b</li>'																							=> '<p>a</p><p>b</p>',
	'text<li>item</li>'																									=> '<p>text</p><p>item</p>',
	'a<section>b</section>c'																						=> '<p>a<br>b<br>c</p>',
	"<a href=\"/x\ny\">z</a>"																			=> '<p><a href="/xy">z</a></p>',
];
foreach( $blocks as $in => $out )
	check( 'blocks: '. substr( str_replace( "\n", '\n', $in ), 0, 60 ), \Nino\Html::sanitizeHtml( $in, 'blocks' ) === $out );

// What comes out of a profile is stable: sanitizing it again changes nothing
$unstable = [];
foreach( array_merge( array_keys( $blocks ), [ "Street 1\n12345 City", 'Thank you.<br>Kind regards,', '<p>Grill.</p><p>Zweiter Absatz</p>', 'a</div>b <em>c</em>', '<strong>a<br>b</strong>' ] ) as $vector )
	foreach( [ 'inline', 'lines', 'blocks' ] as $format ) {
		$once = \Nino\Html::sanitizeHtml( $vector, $format );
		if( \Nino\Html::sanitizeHtml( $once, $format ) !== $once )
			$unstable[] = $format. ': '. $vector;
	}
check( 'every profile is idempotent'. ( $unstable === [] ? '' : ' - '. implode( ' | ', $unstable ) ), $unstable === [] );
check( 'a bracket survives the sanitizer - the callers swap it - and nothing becomes a tag', \Nino\Html::sanitizeHtml( '<p>[[/a/key]] [x]</p>', 'blocks' ) === '<p>[[/a/key]] [x]</p>' );
check( 'literalBrackets: a bracket of the source stays, one that an entity decoded to is written as an entity again - in text and in a link, in every format',
	\Nino\Html::sanitizeHtml( '<p>[a] &#91;b&#93; &#x5B;d&#X5d;</p>', 'blocks', true ) === '<p>[a] &#91;b&#93; &#91;d&#93;</p>'
	&& preg_match( '/[\[\]]/', \Nino\Html::sanitizeHtml( '&lbrack;x&rbrack; &lsqb;y&rsqb;', 'inline', true ) ) === 0
	&& \Nino\Html::sanitizeHtml( '[a] &#91;b&#93;', 'inline', true ) === '[a] &#91;b&#93;'
	&& \Nino\Html::sanitizeHtml( "[a]\n&#91;b&#93;", 'lines', true ) === '[a]<br>&#91;b&#93;'
	&& \Nino\Html::sanitizeHtml( '<a href="/x?a[]=1&#91;">go [x]</a>', 'inline', true ) === '<a href="/x?a[]=1&#91;">go [x]</a>'
	&& \Nino\Html::sanitizeHtml( '<p>[a] &#91;b&#93;</p>', 'blocks' ) === '<p>[a] [b]</p>' );
check( '...the stand-ins are no input: no entity of the private use area, no split byte sequence and no private use character is read as a bracket, and the characters a template wrote itself come out as they went in',
	\Nino\Html::sanitizeHtml( '<p>&#xE000;x&#xE001; &#57344;y&#57345; &#xe000;z</p>', 'blocks', true ) === "<p>\u{E000}x\u{E001} \u{E000}y\u{E001} \u{E000}z</p>"
	&& \Nino\Html::sanitizeHtml( "<p>\xEE\x80\xEE\x80\x81\x80 x</p>", 'blocks', true ) === \Nino\Html::sanitizeHtml( "<p>\xEE\x80\xEE\x80\x81\x80 x</p>", 'blocks' )
	&& str_contains( \Nino\Html::sanitizeHtml( "<p>\xEE\x80\xEE\x80\x81\x80 x</p>", 'blocks', true ), ']' ) === false
	&& \Nino\Html::sanitizeHtml( "<p>\xEE\x80[a]\xEE\x80</p>", 'blocks', true ) === \Nino\Html::sanitizeHtml( "<p>\xEE\x80[a]\xEE\x80</p>", 'blocks' )
	&& \Nino\Html::sanitizeHtml( "<p>\u{E000}x\u{E001} [a]</p>", 'blocks', true ) === "<p>\u{E000}x\u{E001} [a]</p>"
	&& \Nino\Html::sanitizeHtml( '[]', 'inline', true ) === '[]'
	&& \Nino\Html::sanitizeHtml( \Nino\Html::sanitizeHtml( '<p>[a] &#91;b&#93;</p>', 'blocks', true ), 'blocks', true ) === '<p>[a] &#91;b&#93;</p>' );
check( '...the stand-ins are unpredictable: what a token without its random part would be, spelled as entities or as characters, is no bracket, and the characters come out as they went in',
	\Nino\Html::sanitizeHtml( '<p>&#xE000;&#xE000;template /templates/x&#xE001;&#xE001;</p>', 'blocks', true ) === "<p>\u{E000}\u{E000}template /templates/x\u{E001}\u{E001}</p>"
	&& \Nino\Html::sanitizeHtml( "<p>\u{E000}\u{E000}template /templates/x\u{E001}\u{E001} [a]</p>", 'blocks', true ) === "<p>\u{E000}\u{E000}template /templates/x\u{E001}\u{E001} [a]</p>" );
check( '...a token of the call survives every format: a bracket at the edge of a value, between blocks, in a link, after a line break',
	\Nino\Html::sanitizeHtml( "[a]\n\n[b]", 'blocks', true ) === '<p>[a]</p><p>[b]</p>'
	&& \Nino\Html::sanitizeHtml( "<br>[a]<br>\n[b]", 'lines', true ) === '[a]<br>[b]'
	&& \Nino\Html::sanitizeHtml( '<p>x</p>[a]<ul><li>[b]</li></ul>', 'blocks', true ) === '<p>x</p><p>[a]</p><ul><li>[b]</li></ul>'
	&& \Nino\Html::sanitizeHtml( '<a href="[x]">go</a> [y]', 'inline', true ) === 'go [y]'
	&& \Nino\Html::sanitizeHtml( '<a href="/[x]">go</a>', 'inline', true ) === '<a href="/[x]">go</a>' );

// detectFormat(): the widest thing a value holds
check( 'detectFormat reads plain text, the inline tags, a break and paragraphs or lists',
	\Nino\Html::detectFormat( 'just words' ) === 'plain'
	&& \Nino\Html::detectFormat( 'a <strong>b</strong>' ) === 'inline'
	&& \Nino\Html::detectFormat( 'a<br>b' ) === 'lines'
	&& \Nino\Html::detectFormat( 'a<br />b' ) === 'lines'
	&& \Nino\Html::detectFormat( '<p>a</p>' ) === 'blocks'
	&& \Nino\Html::detectFormat( '<ul><li>a</li></ul>' ) === 'blocks' );
check( '...and the widest wins', \Nino\Html::detectFormat( '<p><strong>a</strong><br>b</p>' ) === 'blocks' && \Nino\Html::detectFormat( '<strong>a</strong><br>b' ) === 'lines' );
check( 'containsHtml still means the inline tags only', \Nino\Html::containsHtml( 'a<br>b' ) === false && \Nino\Html::containsHtml( '<p>a</p>' ) === false && \Nino\Html::containsHtml( '<em>a</em>' ) === true );

// fieldFormat(): what a model says
check( 'fieldFormat reads blocks, inline, breaks and plain from a field',
	\Nino\Html::fieldFormat( [ 'type' => 'string', 'html' => true, 'blocks' => true ] ) === 'blocks'
	&& \Nino\Html::fieldFormat( [ 'type' => 'string', 'html' => true ] ) === 'inline'
	&& \Nino\Html::fieldFormat( [ 'type' => 'string', 'breaks' => true ] ) === 'breaks'
	&& \Nino\Html::fieldFormat( [ 'type' => 'string' ] ) === 'plain'
	&& \Nino\Html::fieldFormat( [] ) === 'plain' );
check( '...and ignores a flag on a field it does not fit - a hand-written model is not trusted',
	\Nino\Html::fieldFormat( [ 'type' => 'string', 'blocks' => true ] ) === 'plain'
	&& \Nino\Html::fieldFormat( [ 'type' => 'string', 'html' => true, 'breaks' => true ] ) === 'inline'
	&& \Nino\Html::fieldFormat( [ 'type' => 'integer', 'breaks' => true ] ) === 'plain' );

// fieldValue(): the rule every renderer of a field applies
check( 'fieldValue keeps paragraphs and lists of a blocks field and swaps a bracket', \Nino\Html::fieldValue( '<p>One [x]</p><ul><li>a</li></ul><script>1</script>', [ 'type' => 'string', 'html' => true, 'blocks' => true ] ) === '<p>One &#91;x]</p><ul><li>a</li></ul>' );
check( 'fieldValue keeps only the inline tags of an html field', \Nino\Html::fieldValue( '<p>One</p><strong>two</strong>', [ 'type' => 'string', 'html' => true ] ) === 'One <strong>two</strong>' );
check( 'fieldValue turns the newlines of a breaks field into <br>, after escaping, and swaps a bracket', \Nino\Html::fieldValue( "a\r\nb <i>\"c\"</i> [[x]]", [ 'type' => 'string', 'breaks' => true ] ) === "a<br>\r\nb &lt;i&gt;&quot;c&quot;&lt;/i&gt; &#91;&#91;x]]" );
check( 'fieldValue escapes everything else, whatever its type', \Nino\Html::fieldValue( '<b>[x]</b>', [] ) === '&lt;b&gt;&#91;x]&lt;/b&gt;' && \Nino\Html::fieldValue( 12, [ 'type' => 'integer' ] ) === '12' );

// breaksToNewlines(): what strip_tags() alone would glue together
check( 'breaksToNewlines makes a line of every break and every end of a block',
	\Nino\Html::breaksToNewlines( 'Amtsgericht<br>Musterstadt' ) === "Amtsgericht\nMusterstadt"
	&& \Nino\Html::breaksToNewlines( '<p>a</p><p>b</p>' ) === "<p>a\n<p>b"
	&& \Nino\Html::breaksToNewlines( '<ul><li>a</li><li>b</li></ul>' ) === "<ul><li>a\n<li>b"
	&& \Nino\Html::breaksToNewlines( 'one<br />two<BR>three' ) === "one\ntwo\nthree"
	&& \Nino\Html::breaksToNewlines( "kept\n" ) === "kept\n" );

// [element] and [elements] hand each field to fieldValue(); [elementvalues] lists values, not fields
\Nino\Filesystem::putFileContent( $appData, '/elements/formats.php', [
	'title'	=> 'Formats',
	'model'	=> [
		'body'	=> [ 'type' => 'string', 'html' => true, 'blocks' => true ],
		'rich'	=> [ 'type' => 'string', 'html' => true ],
		'note'	=> [ 'type' => 'string', 'breaks' => true ],
		'plain'	=> [ 'type' => 'string' ],
	],
	'*'			=> [ 'one' => [
		'body'	=> '<p>One [x]</p><ul><li>a</li></ul><script>1</script>',
		'rich'	=> '<p>One</p><strong>two</strong>',
		'note'	=> "Line 1\nLine <2> [y]",
		'plain'	=> "<p>raw</p>\nnext",
	] ],
] );
$formatsOne = \Nino\Html::renderHtml( $appData, '[element /formats/one][[body]]|[[rich]]|[[note]]|[[plain]][/element]' );
check( '[element] renders a blocks field with its paragraphs and list, a rich one inline',
	str_starts_with( $formatsOne, '<p>One &#91;x]</p><ul><li>a</li></ul>|One <strong>two</strong>|' ) === true );
check( '...a breaks field with <br> and escaped text, a plain field escaped whole',
	str_ends_with( $formatsOne, "|Line 1<br>\nLine &lt;2&gt; &#91;y]|&lt;p&gt;raw&lt;/p&gt;\nnext" ) === true );
check( '[elements] does the same', \Nino\Html::renderHtml( $appData, '[elements /formats][[body]]|[[note]][/elements]' ) === "<p>One &#91;x]</p><ul><li>a</li></ul>|Line 1<br>\nLine &lt;2&gt; &#91;y]" );
check( '[elementvalues] lists plain values: a breaks field\'s are escaped, not turned into <br>', \Nino\Html::renderHtml( $appData, '[elementvalues /formats key="note"][[.value]];[/elementvalues]' ) === "Line 1\nLine &lt;2&gt; &#91;y];" );

echo "\n";


// --- [json] textfills into a hand-written json document -----------------
//
// html-header.tpl's schema.org block writes json by hand and used to drop
// raw fill values into it. '/project/company/contact/address' is multi-line by design, and a
// raw newline in a json string is not valid json, so that block failed to
// parse on every page of every install.

\Nino\Html::init( $appData );
\Nino\Html::addFills( $appData, [
	'/test/json/multiline'	=> "Musterstraße 1\n10115 Berlin",
	'/test/json/quotes'			=> 'We say "hello" & build 5 < 10 sites',
	'/test/json/nested'			=> 'Contact [[/test/json/quotes]]',
], '*' );

check( '[json] wraps a value in its own quotes', \Nino\Html::renderHtml( $appData, '[json /test/json/multiline]' ) === '"Musterstraße 1\n10115 Berlin"' );
check( '[json] renders an unknown key as an empty string literal', \Nino\Html::renderHtml( $appData, '[json /test/json/nope]' ) === '""' );
check( '[json] resolves a nested fill before encoding', str_contains( \Nino\Html::renderHtml( $appData, '[json /test/json/nested]' ), 'hello' ) === true );

$jsonDocument = \Nino\Html::renderHtml( $appData, '{ "streetAddress": [json /test/json/multiline], "description": [json /test/json/quotes] }' );
$jsonDecoded  = json_decode( $jsonDocument, true );
check( 'a document built this way parses as json', is_array( $jsonDecoded ) === true );
check( '...with the multi-line value intact', ( $jsonDecoded['streetAddress'] ?? '' ) === "Musterstraße 1\n10115 Berlin" );
check( '...and the quotes/ampersand round-tripped', ( $jsonDecoded['description'] ?? '' ) === 'We say "hello" & build 5 < 10 sites' );
check( 'nothing that could close the surrounding <script> survives encoding', str_contains( $jsonDocument, '<' ) === false && str_contains( $jsonDocument, '&' ) === false );

// The same document with the old raw-fill approach, as a regression guard
check( 'the raw-fill form this replaces really is invalid json', json_decode( \Nino\Html::renderHtml( $appData, '{ "streetAddress": "[[/test/json/multiline]]" }' ), true ) === null );

echo "\n";

// --- Html::getFills of a language, absoluteUrl and removeFill ----------------

echo "Html::getFills, absoluteUrl and removeFill - the fills of another language, the address of the site, a fill taken back\n";

// A sandbox of its own: the text files below are this section's, and no other check reads them
$fills = ninoSandbox( 'html-fills' );
\Nino\Filesystem::putFileContent( $fills, '/text/global.php', [ '[[/t/global]]' => 'in every language', '[[/t/both]]' => 'global text' ] );
\Nino\Filesystem::putFileContent( $fills, '/text/de_DE.php', [ '[[/t/both]]' => 'de text', '[[/t/de]]' => 'only de' ] );
\Nino\Filesystem::putFileContent( $fills, '/text/en_US.php', [ '[[/t/both]]' => 'en text', '[[/t/en]]' => 'only en' ] );
// ...and a file with a star in its name, which is no language: * is no pattern, and no file of it is read
file_put_contents( \Nino\Filesystem::path( $fills, '/text' ). '/*.php', '<?php return [ \'[[/t/starfile]]\' => \'from a file named star\' ];' );
\Nino\Html::addFills( $fills, [ '/t/both' => 'de runtime' ], 'de_DE' );
\Nino\Html::addFills( $fills, [ '/t/en' => 'en runtime', '/t/star' => 'en wants this' ], 'en_US' );
\Nino\Html::addFills( $fills, [ '/t/star' => 'star' ], '*' );
\Nino\Locales::setCurrentLocale( $fills, 'de_DE' );

$fillsOfCurrent = \Nino\Html::getFills( $fills );
check( 'getFills() is the current language\'s: the global text, the language\'s own, its runtime fills and last those of *, as it always was', $fillsOfCurrent['[[/t/global]]'] === 'in every language'
	&& $fillsOfCurrent['[[/t/both]]'] === 'de runtime' && $fillsOfCurrent['[[/t/de]]'] === 'only de' && $fillsOfCurrent['[[/t/star]]'] === 'star' );
check( '...a text it has none of is the other language\'s text, not its runtime fill', $fillsOfCurrent['[[/t/en]]'] === 'only en' );
check( '...and so it is for null and for \'\'', \Nino\Html::getFills( $fills, null ) === $fillsOfCurrent && \Nino\Html::getFills( $fills, '' ) === $fillsOfCurrent && \Nino\Html::getFills( $fills, 'de_DE' ) === $fillsOfCurrent );
$fillsOfOther = \Nino\Html::getFills( $fills, 'en_US' );
check( 'the fills of another language of the site are its own text and its own runtime fills, merged the same way, while the visitor stays in theirs', $fillsOfOther['[[/t/global]]'] === 'in every language'
	&& $fillsOfOther['[[/t/both]]'] === 'en text' && $fillsOfOther['[[/t/en]]'] === 'en runtime' && $fillsOfOther['[[/t/de]]'] === 'only de' && \Nino\Locales::getCurrentLocale( $fills ) === 'de_DE' );
check( '...and the fills that belong to no language win there too', $fillsOfOther['[[/t/star]]'] === 'star' );
$fillsOfNone = \Nino\Html::getFills( $fills, '*' );
check( 'asked for *, it is the global text and the fills that belong to no language - no language\'s own', $fillsOfNone['[[/t/global]]'] === 'in every language' && $fillsOfNone['[[/t/star]]'] === 'star'
	&& isset( $fillsOfNone['[[/t/de]]'] ) === false && isset( $fillsOfNone['[[/t/en]]'] ) === false );
check( '...and no file is read for it, not even one that has a star in its name', is_file( \Nino\Filesystem::path( $fills, '/text' ). '/*.php' ) === true && isset( $fillsOfNone['[[/t/starfile]]'] ) === false );
check( 'a language the site does not have has no fills - none from a file of that name either', \Nino\Html::getFills( $fills, 'fr_FR' ) === [] && \Nino\Html::getFills( $fills, '../private/config' ) === [] && ninoWarnings() === [] );

// The table of a language is made once for the request and kept: a loop that reads a key of the site in every round asks for it in every round
$memoFilecache = './nino/html/filecache';
\Nino\Html::getFills( $fills );
\Nino\Html::getFills( $fills, 'en_US' );
check( 'the table of a language is kept for the request, a language each: what is put into the fills behind the back of addFills() is not in it', ( static function() use ( &$fills ): bool {

	$fills['./nino/html/fills']['de_DE']['[[/t/memo/behind]]'] = 'behind';
	$kept = isset( \Nino\Html::getFills( $fills )['[[/t/memo/behind]]'] ) === false && isset( \Nino\Html::getFills( $fills, 'de_DE' )['[[/t/memo/behind]]'] ) === false;
	unset( $fills['./nino/html/fills']['de_DE']['[[/t/memo/behind]]'] );

	return $kept;
} )() === true && isset( $fills[$memoFilecache]['de_DE']['table'] ) === true && isset( $fills[$memoFilecache]['en_US']['table'] ) === true );
\Nino\Html::addFills( $fills, [ '/t/memo/de' => 'added for de' ] );
check( 'addFills() for the current language is seen by the next read of it, and of that language only: the other one keeps its table', \Nino\Html::getFills( $fills )['[[/t/memo/de]]'] === 'added for de'
	&& isset( \Nino\Html::getFills( $fills, 'en_US' )['[[/t/memo/de]]'] ) === false && isset( $fills[$memoFilecache]['en_US']['table'] ) === true );
\Nino\Html::addFills( $fills, [ '/t/memo/en' => 'added for en' ], 'en_US' );
check( '...the same for a language that is not the current one', \Nino\Html::getFills( $fills, 'en_US' )['[[/t/memo/en]]'] === 'added for en' && isset( \Nino\Html::getFills( $fills )['[[/t/memo/en]]'] ) === false );
\Nino\Html::addFills( $fills, [ '/t/memo/star' => 'added for none' ], '*' );
check( '...and a fill that belongs to no language is in the table of every language that was kept', \Nino\Html::getFills( $fills )['[[/t/memo/star]]'] === 'added for none' && \Nino\Html::getFills( $fills, 'en_US' )['[[/t/memo/star]]'] === 'added for none' && \Nino\Html::getFills( $fills, '*' )['[[/t/memo/star]]'] === 'added for none' );
\Nino\Html::removeFill( $fills, '/t/memo/star' );
\Nino\Html::removeFill( $fills, '/t/memo/de', '' );
check( 'removeFill() is seen by the next read as well: of * in every language, of a language in that one', isset( \Nino\Html::getFills( $fills )['[[/t/memo/star]]'] ) === false && isset( \Nino\Html::getFills( $fills, 'en_US' )['[[/t/memo/star]]'] ) === false
	&& isset( \Nino\Html::getFills( $fills )['[[/t/memo/de]]'] ) === false && \Nino\Html::getFills( $fills, 'en_US' )['[[/t/memo/en]]'] === 'added for en' );
\Nino\Filesystem::putFileContent( $fills, '/text/de_DE.php', [ '[[/t/both]]' => 'de text', '[[/t/de]]' => 'only de', '[[/t/memo/file]]' => 'written to the file' ] );
check( 'a write under /text/ is seen by the next read: the table is made anew from the files, with what was added at runtime laid over them', \Nino\Html::getFills( $fills )['[[/t/memo/file]]'] === 'written to the file'
	&& \Nino\Html::getFills( $fills )['[[/t/both]]'] === 'de runtime' && \Nino\Html::getFills( $fills, 'en_US' )['[[/t/memo/en]]'] === 'added for en' );
\Nino\Locales::setCurrentLocale( $fills, 'en_US' );
$memoEnglish = \Nino\Html::getFills( $fills );
\Nino\Locales::setCurrentLocale( $fills, 'de_DE' );
check( 'the current language is the language of the table: a switch of it reads the table of the other language, and back, the first one, each with its own words', $memoEnglish['[[/t/both]]'] === 'en text' && $memoEnglish['[[/t/memo/en]]'] === 'added for en'
	&& \Nino\Html::getFills( $fills )['[[/t/both]]'] === 'de runtime' && \Nino\Html::getFills( $fills )['[[/t/memo/file]]'] === 'written to the file' );
\Nino\Html::removeFill( $fills, '/t/memo/en', 'en_US' );
\Nino\Filesystem::putFileContent( $fills, '/text/de_DE.php', [ '[[/t/both]]' => 'de text', '[[/t/de]]' => 'only de' ] );

\Nino\Html::addFills( $fills, [ '/project/website/general/url' => 'example.com/shop/' ], '*' );
check( 'absoluteUrl() is https:// and the address of the website, the slash at the end of the value gone, and the path as it is given', \Nino\Html::absoluteUrl( $fills, '/page' ) === 'https://example.com/shop/page'
	&& \Nino\Html::absoluteUrl( $fills ) === 'https://example.com/shop' && \Nino\Html::absoluteUrl( $fills, '/' ) === 'https://example.com/shop/' && \Nino\Html::absoluteUrl( $fills, '/a?b=1#c' ) === 'https://example.com/shop/a?b=1#c' );
\Nino\Html::addFills( $fills, [ '/test/host' => 'example.org', '/project/website/general/url' => '/[[/test/host]]/shop//' ], '*' );
check( '...the fills inside the value resolved, a slash on either side of it gone', \Nino\Html::absoluteUrl( $fills, '/page' ) === 'https://example.org/shop/page' );
\Nino\Html::addFills( $fills, [ '/project/website/general/url' => '' ], '*' );
$fillsNoUrl = \Nino\Html::absoluteUrl( $fills, '/page' );
\Nino\Html::addFills( $fills, [ '/project/website/general/url' => '/' ], '*' );
$fillsSlashUrl = \Nino\Html::absoluteUrl( $fills, '/page' );
\Nino\Html::removeFill( $fills, '/project/website/general/url' );
check( 'a website without an address has no absolute one, whether its value is empty, a slash or not there at all', $fillsNoUrl === '' && $fillsSlashUrl === '' && \Nino\Html::absoluteUrl( $fills, '/page' ) === '' && \Nino\Html::absoluteUrl( $fills ) === '' );

\Nino\Html::addFills( $fills, [ '/t/rm/star' => 'star value', '/t/rm/bracketed' => 'bracketed value' ], '*' );
\Nino\Html::addFills( $fills, [ '/t/rm/de' => 'de value', '/t/rm/current' => 'current value' ], 'de_DE' );
\Nino\Html::addFills( $fills, [ '/t/rm/de' => 'en value' ], 'en_US' );
\Nino\Html::addFills( $fills, [ '/t/rm/both' => 'in every language' ], '*' );
\Nino\Html::addFills( $fills, [ '/t/rm/both' => 'de value' ], 'de_DE' );
check( 'the fills to take back render', \Nino\Html::renderHtml( $fills, '[[/t/rm/star]]|[[/t/rm/bracketed]]|[[/t/rm/de]]|[[/t/rm/current]]' ) === 'star value|bracketed value|de value|current value' );
\Nino\Html::removeFill( $fills, '/t/rm/star' );
\Nino\Html::removeFill( $fills, '[[/t/rm/bracketed]]' );
check( 'removeFill() takes a fill added for * out of the render, spelled with its brackets or without', \Nino\Html::renderHtml( $fills, '[[/t/rm/star]]|[[/t/rm/bracketed]]' ) === '[[/t/rm/star]]|[[/t/rm/bracketed]]'
	&& isset( \Nino\Html::getFills( $fills )['[[/t/rm/star]]'] ) === false );
\Nino\Html::removeFill( $fills, '/t/rm/de' );
check( '...a fill added for a language is not taken back by *, but by that language', \Nino\Html::renderHtml( $fills, '[[/t/rm/de]]' ) === 'de value' );
\Nino\Html::removeFill( $fills, '/t/rm/de', 'de_DE' );
check( '...and takes only that language\'s: the other one keeps its own', \Nino\Html::renderHtml( $fills, '[[/t/rm/de]]' ) === '[[/t/rm/de]]' && \Nino\Html::getFills( $fills, 'en_US' )['[[/t/rm/de]]'] === 'en value' );
\Nino\Html::removeFill( $fills, '/t/rm/both', 'de_DE' );
check( '...the same key under * stays when the language\'s is taken back, and the other way round', \Nino\Html::getFills( $fills, '*' )['[[/t/rm/both]]'] === 'in every language' && \Nino\Html::getFills( $fills, 'de_DE' )['[[/t/rm/both]]'] === 'in every language'
	&& isset( $fills['./nino/html/fills']['de_DE']['[[/t/rm/both]]'] ) === false );
\Nino\Html::addFills( $fills, [ '/t/rm/both' => 'de value' ], 'de_DE' );
\Nino\Html::removeFill( $fills, '/t/rm/both' );
check( '...and the one of the language stays when * is taken back', \Nino\Html::getFills( $fills, 'de_DE' )['[[/t/rm/both]]'] === 'de value' && isset( $fills['./nino/html/fills']['*']['[[/t/rm/both]]'] ) === false );
\Nino\Html::removeFill( $fills, '/t/rm/current', '' );
check( '...\'\' is the current language, as for addFills()', \Nino\Html::renderHtml( $fills, '[[/t/rm/current]]' ) === '[[/t/rm/current]]' );
$fillsBefore = $fills['./nino/html/fills'];
$fillsErrors = ninoErrors( function() use ( &$fills ) {
	\Nino\Html::removeFill( $fills, '/t/rm/never-added' );
	\Nino\Html::removeFill( $fills, '/t/rm/de', 'fr_FR' );
	\Nino\Html::removeFill( $fills, '/t/rm/de', '../private/config' );
} );
check( 'a fill that is not there, and a language the site does not have, are nothing to take back: no error, nothing created', $fillsErrors === [] && $fills['./nino/html/fills'] === $fillsBefore );
\Nino\Filesystem::removeDir( ninoSandboxDir( $fills ) );

echo "\n";


// --- Html::getFills - the fallback of the fills ----------------------------------

echo "Html::getFills and fillOrigin - a text the language has none of is the text of the first language that has one\n";

// de_DE is native and listed second; on, in this order: it_IT, de_DE, fr_FR, en_US; a file and off: es_ES and pt_PT.
// What each language says is told by the text itself, so a pin names the language that gave it
$fb = ninoSandbox( 'html-fallback' );
$fb['/nino/locales/available'] = [ 'it_IT', 'de_DE', 'fr_FR', 'en_US' ];
$fb['/nino/dir'] = '';

$fbTexts = [
	'/t/own'		=> [ 'de_DE' => 'de own', 'fr_FR' => 'fr own', 'en_US' => 'en own' ],
	'/t/mother'	=> [ 'de_DE' => 'de mother', 'it_IT' => 'it mother', 'fr_FR' => 'fr mother', 'en_US' => '' ],
	'/t/space'	=> [ 'de_DE' => 'de space', 'en_US' => " \n\t " ],
	'/t/order'	=> [ 'de_DE' => '', 'it_IT' => 'it order', 'fr_FR' => 'fr order', 'es_ES' => 'es order' ],
	'/t/rest'		=> [ 'de_DE' => '', 'it_IT' => ' ', 'fr_FR' => '', 'pt_PT' => 'pt rest', 'es_ES' => 'es rest' ],
	'/t/only'		=> [ 'pt_PT' => 'pt only' ],
	'/t/none'		=> [ 'de_DE' => '', 'fr_FR' => ' ', 'en_US' => '' ],
	'/project/website/html/lang' => [ 'de_DE' => 'de', 'en_US' => '' ],
];
$fbFiles = [];
foreach( $fbTexts as $fbKey => $fbValues )
	foreach( $fbValues as $fbLocale => $fbValue )
		$fbFiles[$fbLocale]['[['. $fbKey. ']]'] = $fbValue;
foreach( $fbFiles as $fbLocale => $fbFile )
	\Nino\Filesystem::putFileContent( $fb, '/text/'. $fbLocale. '.php', $fbFile );
\Nino\Filesystem::putFileContent( $fb, '/text/global.php', [ '[[/t/global]]' => 'in every language' ] );
// What is no language: a name that is no locale id, and a directory named like one
\Nino\Filesystem::putFileContent( $fb, '/text/notes.php', [ '[[/t/junk]]' => 'from a file that is no language' ] );
mkdir( \Nino\Filesystem::path( $fb, '/text' ). '/nl_NL.php' );
\Nino\Locales::setCurrentLocale( $fb, 'en_US' );

check( 'the text files that are languages are listed, the available ones first in the order the site lists them, then the others by their code - no file that is no locale id, no directory',
	\Nino\Locales::getTextLocales( $fb ) === [ 'it_IT', 'de_DE', 'fr_FR', 'en_US', 'es_ES', 'pt_PT' ] );

$fbFills = \Nino\Html::getFills( $fb );
check( 'a text the language has is its own, whatever the others say', $fbFills['[[/t/own]]'] === 'en own' && \Nino\Html::fillOrigin( $fb, '/t/own' ) === null );
check( 'one it has none of - empty, or only whitespace - is the native language\'s, although two others have one as well', $fbFills['[[/t/mother]]'] === 'de mother' && $fbFills['[[/t/space]]'] === 'de space'
	&& \Nino\Html::fillOrigin( $fb, '/t/mother' ) === 'de_DE' && \Nino\Html::fillOrigin( $fb, '/t/space' ) === 'de_DE' );
check( '...where the native one has none, the next available language in the order the site lists them - not the first by name', $fbFills['[[/t/order]]'] === 'it order' && \Nino\Html::fillOrigin( $fb, '/t/order' ) === 'it_IT' );
check( '...where none of those has one, a language that is only a file, by its code; a whitespace text on the way is no text', $fbFills['[[/t/rest]]'] === 'es rest' && \Nino\Html::fillOrigin( $fb, '/t/rest' ) === 'es_ES'
	&& $fbFills['[[/t/only]]'] === 'pt only' && \Nino\Html::fillOrigin( $fb, '/t/only' ) === 'pt_PT' );
check( '...and where no language has one, it stays what the language wrote, with no origin; a key nobody has is not made up', $fbFills['[[/t/none]]'] === '' && \Nino\Html::fillOrigin( $fb, '/t/none' ) === null
	&& isset( $fbFills['[[/t/nobody]]'] ) === false && \Nino\Html::fillOrigin( $fb, '/t/nobody' ) === null );
check( 'the global text is as it was, and a file that is no language is read by nobody', $fbFills['[[/t/global]]'] === 'in every language' && isset( $fbFills['[[/t/junk]]'] ) === false );
check( 'a page shows the fallback where there is one, and an empty text as nothing', \Nino\Html::renderHtml( $fb, '[[/t/mother]]|[[/t/none]]|[[/t/order]]' ) === 'de mother||it order' );

$fbNative = \Nino\Html::getFills( $fb, 'de_DE' );
check( 'the same goes for any language the site has: the native one takes from the other available languages in their order, another from the native one first', $fbNative['[[/t/order]]'] === 'it order' && $fbNative['[[/t/own]]'] === 'de own'
	&& \Nino\Html::getFills( $fb, 'fr_FR' )['[[/t/space]]'] === 'de space' && \Nino\Html::getFills( $fb, 'fr_FR' )['[[/t/own]]'] === 'fr own' );
check( '...and a language of a file only has no fills, as before', \Nino\Html::getFills( $fb, 'es_ES' ) === [] && ninoWarnings() === [] );

$fbNone = \Nino\Html::getFills( $fb, '*' );
check( 'asked for *, it has no chain: the global text, and nothing a language gave', $fbNone['[[/t/global]]'] === 'in every language' && isset( $fbNone['[[/t/mother]]'] ) === false && isset( $fbNone['[[/t/order]]'] ) === false );

\Nino\Html::addFills( $fb, [ '/t/mother' => 'runtime mother' ], 'en_US' );
\Nino\Html::addFills( $fb, [ '/t/order' => 'runtime star' ], '*' );
$fbRuntime = \Nino\Html::getFills( $fb );
check( 'a fill added at runtime wins over the text of another language - the language\'s own and the one of *', $fbRuntime['[[/t/mother]]'] === 'runtime mother' && $fbRuntime['[[/t/order]]'] === 'runtime star' );
check( '...and then nothing was taken from anywhere: it has no origin', \Nino\Html::fillOrigin( $fb, '/t/mother' ) === null && \Nino\Html::fillOrigin( $fb, '/t/order' ) === null );
\Nino\Html::removeFill( $fb, '/t/mother', 'en_US' );
\Nino\Html::removeFill( $fb, '/t/order' );
check( '...taken back, the text of the other language is what the page shows again', \Nino\Html::getFills( $fb )['[[/t/mother]]'] === 'de mother' && \Nino\Html::fillOrigin( $fb, '/t/mother' ) === 'de_DE' && \Nino\Html::getFills( $fb )['[[/t/order]]'] === 'it order' );

// The tag of a page: the one fill that never falls back, and the fill the kernel makes of it
check( 'the lang of a page never falls back: a language that has none of its own has none, whatever the native language wrote', $fbFills['[[/project/website/html/lang]]'] === '' && \Nino\Html::fillOrigin( $fb, '/project/website/html/lang' ) === null
	&& $fbNative['[[/project/website/html/lang]]'] === 'de' );
check( '[[/nino/html/lang]] is that value where the language has one, else the tag of the language - for each of them', $fbFills['[[/nino/html/lang]]'] === 'en-US' && $fbNative['[[/nino/html/lang]]'] === 'de'
	&& \Nino\Html::getFills( $fb, 'fr_FR' )['[[/nino/html/lang]]'] === 'fr-FR' && in_array( '/nino/html/lang', \Nino\Html::runtimeFillKeys( $fb ), true ) === true );
check( '...not for *, which is no language', isset( $fbNone['[[/nino/html/lang]]'] ) === false );
\Nino\Filesystem::mutate( $fb, '/text/en_US.php', static function( array $texts ): array {
	$texts['[[/project/website/html/lang]]'] = ' ';
	return $texts;
} );
$fbSpaceLang = \Nino\Html::getFills( $fb )['[[/nino/html/lang]]'];
\Nino\Filesystem::mutate( $fb, '/text/en_US.php', static function( array $texts ): array {
	$texts['[[/project/website/html/lang]]'] = 'en';
	return $texts;
} );
check( '...a value of whitespace is none, and a value the language wrote is the tag, as the site wrote it', $fbSpaceLang === 'en-US' && \Nino\Html::getFills( $fb )['[[/nino/html/lang]]'] === 'en' );

// Made once for a request, dropped by a write
$fbPrimed = \Nino\Html::getFills( $fb )['[[/t/space]]'];
file_put_contents( \Nino\Filesystem::path( $fb, '/text' ). '/de_DE.php', '<?php return [ \'[[/t/space]]\' => \'de space, written behind the kernel\' ];' );
$fbBehind = \Nino\Html::getFills( $fb )['[[/t/space]]'];
\Nino\Filesystem::putFileContent( $fb, '/data/unrelated.php', [] );
$fbElsewhere = \Nino\Html::getFills( $fb )['[[/t/space]]'];
\Nino\Filesystem::putFileContent( $fb, '/text/global.php', [ '[[/t/global]]' => 'in every language' ] );
check( 'what the text files give a language is made once per request: a file changed behind the kernel\'s back is not read again, a write elsewhere leaves that, a write under /text drops it',
	$fbPrimed === 'de space' && $fbBehind === 'de space' && $fbElsewhere === 'de space' && \Nino\Html::getFills( $fb )['[[/t/space]]'] === 'de space, written behind the kernel' );
$fbFrench = \Nino\Html::getFills( $fb, 'fr_FR' )['[[/t/space]]'];
\Nino\Filesystem::mutate( $fb, '/text/de_DE.php', static function( array $texts ): array {
	$texts['[[/t/space]]'] = 'de space, mutated';
	return $texts;
} );
check( '...also by mutate(), for the language that was written and for every other one that takes from it', $fbFrench === 'de space, written behind the kernel' && \Nino\Html::getFills( $fb )['[[/t/space]]'] === 'de space, mutated'
	&& \Nino\Html::fillOrigin( $fb, '/t/space' ) === 'de_DE' && \Nino\Html::getFills( $fb, 'fr_FR' )['[[/t/space]]'] === 'de space, mutated' );
\Nino\Filesystem::putFileContent( $fb, '/text/en_US.php', [ '[[/t/space]]' => 'en space' ] );
check( '...so a text saved in the language is the next fill of the same request, and the origin is gone with the fallback', \Nino\Html::getFills( $fb )['[[/t/space]]'] === 'en space' && \Nino\Html::fillOrigin( $fb, '/t/space' ) === null );
$fbBefore = \Nino\Locales::getTextLocales( $fb );
\Nino\Filesystem::putFileContent( $fb, '/text/ja_JP.php', [ '[[/t/japan]]' => 'ja' ] );
check( '...and the list of the text files: a language written is listed at once, among the others by its code, and the others take from it', in_array( 'ja_JP', $fbBefore, true ) === false
	&& \Nino\Locales::getTextLocales( $fb ) === [ 'it_IT', 'de_DE', 'fr_FR', 'en_US', 'es_ES', 'ja_JP', 'pt_PT' ] && \Nino\Html::getFills( $fb )['[[/t/japan]]'] === 'ja' && \Nino\Html::fillOrigin( $fb, '/t/japan' ) === 'ja_JP' );

\Nino\Filesystem::removeDir( ninoSandboxDir( $fb ) );

// A native language the site does not list - a config that was edited by hand - is no first choice: the site does not serve it, it only has a file
$nn = ninoSandbox( 'html-native' );
$nn['/nino/locales/native'] = 'fr_FR';
\Nino\Filesystem::putFileContent( $nn, '/text/de_DE.php', [] );
\Nino\Filesystem::putFileContent( $nn, '/text/en_US.php', [ '[[/t/name]]' => 'en name' ] );
\Nino\Filesystem::putFileContent( $nn, '/text/fr_FR.php', [ '[[/t/name]]' => 'fr name', '[[/t/only]]' => 'fr only' ] );
check( 'a native language the site does not list is one of the languages that only have a file: the languages of the site come first, and it is the last resort', \Nino\Html::getFills( $nn )['[[/t/name]]'] === 'en name'
	&& \Nino\Html::getFills( $nn )['[[/t/only]]'] === 'fr only' && \Nino\Html::fillOrigin( $nn, '/t/name' ) === 'en_US' );
\Nino\Filesystem::removeDir( ninoSandboxDir( $nn ) );

// The rule of the fallback is the rule of the workbench: what \Nino\Text::isEmpty() calls empty - which is what an editor leaves in a field that was emptied - is
// replaced by the text of another language, and is never taken for one. Each text is told by its language
$bl = ninoSandbox( 'html-blank' );
$bl['/nino/locales/available'] = [ 'de_DE', 'en_US', 'fr_FR' ];
$bl['/nino/dir'] = '';
$bl['/nino/http/routes'] = [ 'GET://' => [ 'uri' => '/home', 'body' => '<main>[[/t/page]]</main>' ], 'GET://lang' => [ 'uri' => '/lang', 'body' => '[probe-text /t/page]' ] ];
\Nino\Components::addComponent( $bl, 'probe-text', [ 'label' => 'Probe', 'in' => [ 'page' ], 'source' => 'text', 'template' => '<p[[lang]]>[[value]]</p>' ] );
$blEmpty = [ 'an empty paragraph' => '<p></p>', 'a paragraph with a break' => '<p><br></p>', 'a break' => '<br>', 'an entity of the non-breaking space' => '&nbsp;', 'the non-breaking space' => "\u{00A0}", 'the ideographic space' => "\u{3000}",
	'white space before an empty paragraph' => "\n<p></p>", 'white space before an entity' => ' &nbsp;', 'a tab before a break' => "\t<br>", 'a vertical tab' => "\x0B", 'a form feed before a break' => "\x0C<br>" ];
$blText = [ 'a zero' => '0', 'a shortcode' => '[json /t/other]', 'a fill' => '[[/t/other]]', 'a paragraph with a word' => '<p>x</p>', 'a null byte' => "\x00" ];
$blFor = static function( array &$app, string $own, string $other, string $locale = 'en_US' ): array {
	\Nino\Filesystem::putFileContent( $app, '/text/de_DE.php', [ '[[/t/key]]' => $other, '[[/t/other]]' => 'x' ] );
	\Nino\Filesystem::putFileContent( $app, '/text/en_US.php', [ '[[/t/key]]' => $own ] );
	\Nino\Filesystem::putFileContent( $app, '/text/fr_FR.php', [ '[[/t/key]]' => 'fr text' ] );
	\Nino\Locales::setCurrentLocale( $app, $locale );
	return [ \Nino\Html::getFills( $app )['[[/t/key]]'], \Nino\Html::fillOrigin( $app, '/t/key' ) ];
};

$blWrong = [];
foreach( $blEmpty as $blName => $blValue )
	if( $blFor( $bl, $blValue, 'de text' ) !== [ 'de text', 'de_DE' ] )
		$blWrong[] = $blName;
check( 'a text the language emptied - an empty paragraph, a paragraph with a break, a break, the entity of the non-breaking space, the non-breaking space, the ideographic space - is the text of the native language, and the origin says so'
	. ( $blWrong === [] ? '' : ' - not '. implode( ', ', $blWrong ) ), $blWrong === [] );

$blWrong = [];
foreach( $blEmpty as $blName => $blValue )
	if( $blFor( $bl, '', $blValue ) !== [ 'fr text', 'fr_FR' ] )
		$blWrong[] = $blName;
check( '...and the same text in another language is never taken as the text of the language: the next language that has a text gives it'. ( $blWrong === [] ? '' : ' - not '. implode( ', ', $blWrong ) ), $blWrong === [] );

\Nino\Filesystem::putFileContent( $bl, '/text/fr_FR.php', [ '[[/t/key]]' => '<p></p>' ] );
\Nino\Filesystem::putFileContent( $bl, '/text/de_DE.php', [ '[[/t/key]]' => '<br>' ] );
\Nino\Filesystem::putFileContent( $bl, '/text/en_US.php', [ '[[/t/key]]' => '&nbsp;' ] );
\Nino\Locales::setCurrentLocale( $bl, 'en_US' );
check( '...where no language has a text, what the language wrote stays, with no origin', \Nino\Html::getFills( $bl )['[[/t/key]]'] === '&nbsp;' && \Nino\Html::fillOrigin( $bl, '/t/key' ) === null );

$blWrong = [];
foreach( $blText as $blName => $blValue )
	if( $blFor( $bl, $blValue, 'de text' ) !== [ $blValue, null ] || $blFor( $bl, '', $blValue ) !== [ $blValue, 'de_DE' ] )
		$blWrong[] = $blName;
check( 'a zero, a shortcode, a fill and a paragraph with a word are texts: the language keeps its own, and another language gives them where the language has none'. ( $blWrong === [] ? '' : ' - not '. implode( ', ', $blWrong ) ), $blWrong === [] );

// The one rule: both sides of the fallback are asked what the workbench is asked, for every text
$blWrong = [];
foreach( array_merge( $blEmpty, $blText, [ 'an image with alt text' => '<img src="/x.png" alt="a">', 'an image with none' => '<img src="/x.png" alt="">', 'a comment' => '<!-- x -->', 'a number written as a reference' => '&#32;', 'a reference that spells a reference' => '&amp;nbsp;', 'a list item' => '<ul><li></li></ul>', 'text' => 'text', 'text of another script' => "\u{00DF}", 'a zero-width space' => "\u{200B}", 'white space' => " \t\n", 'nothing' => '' ] ) as $blName => $blValue ) {
	$blOwn = $blFor( $bl, $blValue, 'de text' ) === [ 'de text', 'de_DE' ];
	$blOther = $blFor( $bl, '', $blValue ) === [ $blValue, 'de_DE' ];
	if( $blOwn !== \Nino\Text::isEmpty( $blValue ) || $blOther === \Nino\Text::isEmpty( $blValue ) )
		$blWrong[] = $blName;
}
check( 'the fallback replaces a text where \Nino\Text::isEmpty() says it is empty and takes a text of another language where it says it is not - the same answer for every text'. ( $blWrong === [] ? '' : ' - not for '. implode( ', ', $blWrong ) ), $blWrong === [] );

// The tag of the page: a language that emptied it has none of its own, and the tag of the language is written
\Nino\Filesystem::putFileContent( $bl, '/text/en_US.php', [ '[[/project/website/html/lang]]' => '<p></p>' ] );
\Nino\Filesystem::putFileContent( $bl, '/text/de_DE.php', [ '[[/project/website/html/lang]]' => 'de' ] );
unset( $bl['./nino/html/filecache'] );
check( 'the lang of a page that is an empty paragraph is none: the tag of the language, and the text of the native language is not taken', \Nino\Html::getFills( $bl )['[[/nino/html/lang]]'] === 'en-US'
	&& \Nino\Html::fillOrigin( $bl, '/project/website/html/lang' ) === null );

// A page of the site: a request for it, as the web server hands it over, answered and drawn
$blPage = static function( string $own, string $locale, string $uri = '/' ) use ( &$bl ): string {
	\Nino\Filesystem::putFileContent( $bl, '/text/de_DE.php', [ '[[/t/page]]' => 'Seite' ] );
	\Nino\Filesystem::putFileContent( $bl, '/text/en_US.php', [ '[[/t/page]]' => $own ] );
	\Nino\Locales::setCurrentLocale( $bl, $locale );
	$request = ninoVisit( $bl, $uri );
	\Nino\Http::response( $bl, $request );
	\Nino\Html::response( $bl, $request );
	return (string) $request['/nino/http/response']['body'];
};
check( 'a page of a language whose field was emptied shows the text of the native language', $blPage( '<p></p>', 'en_US' ) === '<main>Seite</main>' && $blPage( '<p><br></p>', 'en_US' ) === '<main>Seite</main>'
	&& $blPage( '&nbsp;', 'en_US' ) === '<main>Seite</main>' );
check( '...a page of a language that has a text shows it, and the page of the native language its own', $blPage( '<p>Page</p>', 'en_US' ) === '<main><p>Page</p></main>' && $blPage( '<p></p>', 'de_DE' ) === '<main>Seite</main>' );
check( '...white space in front of the markup does not keep it: a page shows the native language for a text that starts with a line break, a space or a tab before an empty paragraph, an entity or a break', $blPage( "\n<p></p>", 'en_US' ) === '<main>Seite</main>'
	&& $blPage( ' &nbsp;', 'en_US' ) === '<main>Seite</main>' && $blPage( "\t<br>", 'en_US' ) === '<main>Seite</main>' && $blPage( "\x0C<br>", 'en_US' ) === '<main>Seite</main>' );
check( '...a null byte is a text and a page shows it', $blPage( "\x00", 'en_US' ) === "<main>\x00</main>" );
check( 'a block that writes the lang of its text says the language of the replacement on the page of the emptied language: lang="de-DE" for the text of the native language, none for its own',
	$blPage( '<p></p>', 'en_US', '/lang' ) === '<p lang="de-DE">Seite</p>' && $blPage( "\n<p></p>", 'en_US', '/lang' ) === '<p lang="de-DE">Seite</p>' && $blPage( 'Page', 'en_US', '/lang' ) === '<p>Page</p>' && $blPage( '<p></p>', 'de_DE', '/lang' ) === '<p>Seite</p>' );
\Nino\Filesystem::removeDir( ninoSandboxDir( $bl ) );

// What the fallback costs: a page asks for the fills of its language in every pass of its rendering, and the languages of a site may be asked for in turn.
// Each text file is read - included - once for the request, the ones of the chain too, as the single file of a language was before
$rc = ninoSandbox( 'html-reads' );
$rc['/nino/locales/available'] = [ 'de_DE', 'en_US', 'fr_FR' ];
\Nino\Filesystem::forceDir( $rc, '/text' );
foreach( [ 'global', 'de_DE', 'en_US', 'fr_FR', 'es_ES' ] as $rcFile )
	file_put_contents( \Nino\Filesystem::path( $rc, '/text/'. $rcFile. '.php' ), '<?php $GLOBALS[\'ninoTextReads\'][\''. $rcFile. '\'] = ( $GLOBALS[\'ninoTextReads\'][\''. $rcFile. '\'] ?? 0 ) + 1; return [ \'[[/t/own]]\' => \''. $rcFile. '\', \'[[/t/\' . strtolower( $rcFile ). \']]\' => \'x\' ];' );
$GLOBALS['ninoTextReads'] = [];
foreach( [ 1, 2, 3 ] as $rcPass )
	foreach( [ 'en_US', 'de_DE', 'fr_FR' ] as $rcLocale ) {
		\Nino\Locales::useLocale( $rc, $rcLocale );
		\Nino\Html::getFills( $rc );
		\Nino\Html::fillOrigin( $rc, '/t/own' );
		\Nino\Html::renderHtml( $rc, '[[/t/own]]' );
	}
$rcReads = $GLOBALS['ninoTextReads'];
ksort( $rcReads );
check( 'a request reads each text file once - the files of the chain too - however many languages it is asked for and however often', $rcReads === [ 'de_DE' => 1, 'en_US' => 1, 'es_ES' => 1, 'fr_FR' => 1, 'global' => 1 ] );
\Nino\Filesystem::removeDir( ninoSandboxDir( $rc ) );

echo "\n";

// --- Locales::getVisitorLocale and languageTag --------------------------------------

echo "Locales::getVisitorLocale and languageTag - the language of the visitor, the tag of a language\n";

$vl = ninoSandbox( 'html-visitor' );
$vl['/nino/locales/available'] = [ 'de_DE', 'fr_FR', 'en_US' ];
$vl['./nino/locales/current'] = 'en_US';
check( 'the visitor of a browser that picked none is served the native language, whatever language this request is rendered in', \Nino\Locales::getVisitorLocale( $vl ) === 'de_DE' );
\Nino\Runtime::setSessionValue( $vl, './nino/locales/current', 'fr_FR' );
$vl['./nino/locales/current'] = 'de_DE';
check( '...the language the browser picked where the site has it - and not the request\'s: the workbench renders in its own', \Nino\Locales::getVisitorLocale( $vl ) === 'fr_FR' && \Nino\Locales::getCurrentLocale( $vl ) === 'de_DE' );
\Nino\Runtime::setSessionValue( $vl, './nino/locales/current', 'ja_JP' );
check( '...and the native one where the site does not have it any more', \Nino\Locales::getVisitorLocale( $vl ) === 'de_DE' );
\Nino\Runtime::setSessionValue( $vl, './nino/locales/current', [ 'fr_FR' ] );
check( '...a value that is no text is none', \Nino\Locales::getVisitorLocale( $vl ) === 'de_DE' );
$vl['/nino/locales/native'] = 'ja_JP';
check( '...and a native language the site does not list gives way to the first language it lists', \Nino\Locales::getVisitorLocale( $vl ) === 'de_DE' );
\Nino\Runtime::unsetSessionValue( $vl, './nino/locales/current' );
check( 'the tag of a language is its id with a hyphen, as a lang attribute is written', \Nino\Locales::languageTag( 'de_DE' ) === 'de-DE' && \Nino\Locales::languageTag( 'fr_FR' ) === 'fr-FR' && \Nino\Locales::languageTag( 'en' ) === 'en' );
\Nino\Filesystem::removeDir( ninoSandboxDir( $vl ) );

echo "\n";

// --- Html::addShortcode and the names of the register -----------------------

echo "Html::addShortcode - a name that is a component of the register\n";

class HtmlSmokeShortcodeOwner { public static function answer( array &$appData, array $args ): string { return 'shortcode'; } }

$clash = ninoSandbox( 'html-clash' );
\Nino\Components::addComponent( $clash, 'clash-a', [ 'label' => 'Clash', 'in' => [ 'page' ], 'source' => 'none', 'template' => '<b>component</b>' ] );
ninoWarnings();
\Nino\Html::addShortcode( $clash, 'clash-a', [ HtmlSmokeShortcodeOwner::class, 'answer' ] );
$clashSaid = ninoWarnings();
check( 'a shortcode that takes the name of a component of the register is one warning that names the name and the class of the shortcode',
	count( $clashSaid ) === 1 && str_contains( $clashSaid[0], '"clash-a"' ) && str_contains( $clashSaid[0], 'HtmlSmokeShortcodeOwner' ) );
check( '...and the register draws the name: the shortcode is never asked', \Nino\Html::renderHtml( $clash, '[clash-a]' ) === '<b>component</b>' );
\Nino\Html::addShortcode( $clash, 'clash-b', [ HtmlSmokeShortcodeOwner::class, 'answer' ] );
\Nino\Html::addShortcode( $clash, 'clash-b', [ HtmlSmokeShortcodeOwner::class, 'answer' ] );
check( 'a name that is no component of the register is no warning, whether it is new or joins a shortcode', ninoWarnings() === [] );
\Nino\Filesystem::removeDir( ninoSandboxDir( $clash ) );

// ...and the other way round: a component that takes the name of a shortcode - by addComponent() or from the folders of a feature - is the same warning with
// both registrants, once, and the register draws the name from then on
$reverse = ninoSandbox( 'html-clash-reverse' );
\Nino\Html::addShortcode( $reverse, 'clash-c', [ HtmlSmokeShortcodeOwner::class, 'answer' ] );
\Nino\Html::addShortcode( $reverse, 'clash-d', [ HtmlSmokeShortcodeOwner::class, 'answer' ] );
ninoWarnings();
\Nino\Components::addComponent( $reverse, 'clash-c', [ 'label' => 'Clash', 'in' => [ 'page' ], 'source' => 'none', 'template' => '<b>component</b>' ] );
$reverseSaid = ninoWarnings();
check( 'a component that takes the name of a shortcode is one warning that names the name, the class of the shortcode and the registrant of the component',
	count( $reverseSaid ) === 1 && str_contains( $reverseSaid[0], '"clash-c"' ) && str_contains( $reverseSaid[0], 'HtmlSmokeShortcodeOwner' ) && str_contains( $reverseSaid[0], 'the register' ) && str_contains( $reverseSaid[0], 'Components::addComponent()' ) );
\Nino\Components::addComponent( $reverse, 'clash-c', [ 'label' => 'Clash', 'in' => [ 'page' ], 'source' => 'none', 'template' => '<b>second</b>' ] );
check( '...said once: the same component registered a second time says nothing, and takes the place of the first', ninoWarnings() === [] && \Nino\Html::renderHtml( $reverse, '[clash-c]' ) === '<b>second</b>' );
$readGroup = \Nino\Components::validateGroup( 'clash', [ 'label' => 'Clash' ], [ 'clash-d' ] );
$readComponent = \Nino\Components::validate( 'clash-d', [ 'label' => 'Clash', 'group' => 'clash', 'in' => [ 'page' ], 'template' => '<b>feature</b>' ], 'clash' );
\Nino\Components::restore( $reverse, 'clash', [ 'groups' => [ 'clash' => $readGroup + [ 'part' => false, 'demo' => '' ] ], 'components' => [ 'clash-d' => $readComponent ] ], [] );
$restoreSaid = ninoWarnings();
check( 'the folders of a feature say it the same way, with the feature as the registrant of the component, and the register draws the name',
	count( $restoreSaid ) === 1 && str_contains( $restoreSaid[0], '"clash-d"' ) && str_contains( $restoreSaid[0], 'HtmlSmokeShortcodeOwner' ) && str_contains( $restoreSaid[0], 'component of clash ' ) && str_contains( $restoreSaid[0], 'Components::restore()' ) && str_contains( $restoreSaid[0], 'addComponent' ) === false && \Nino\Html::renderHtml( $reverse, '[clash-d]' ) === '<b>feature</b>' );
\Nino\Components::addComponent( $reverse, 'clash-f', [ 'label' => 'Clash', 'in' => [ 'page' ], 'source' => 'none', 'template' => '<b>f</b>' ] );
check( 'a component whose name is no shortcode is no warning, though others are', ninoWarnings() === [] );
\Nino\Filesystem::removeDir( ninoSandboxDir( $reverse ) );

echo "\n";

// --- Html::shortcodeCalls ---------------------------------------------------

echo "Html::shortcodeCalls - the calls a piece of html+ makes, found and read as the rendering does\n";

$calls = ninoSandbox( 'html-calls' );
$seen = [];
\Nino\Html::addShortcode( $calls, 'probe', static function( array &$appData, array $args ) use ( &$seen ): string {
	$seen[] = $args;
	return '';
} );
\Nino\Html::addShortcode( $calls, 'wrap', static function( array &$appData, array $args ): string {

	// What a container holds is drawn by the container: nobody reads what a shortcode answers
	return \Nino\Html::renderSource( $appData, (string) ( $args['content'] ?? '' ), \Nino\Html::context( $appData ) );
} );

$callsSource = '[probe /a/b name="x y" flag] text [wrap size="2"]inner [probe /c/d][/wrap] [unknown /e] [probe] [probe empty="" /f/g] [probe alt=""]';
$found = \Nino\Html::shortcodeCalls( $calls, $callsSource );
check( 'the calls are listed in the order they stand, each with its name and its arguments: a bare word a list entry, a named one under its name, the content between the tags as content',
	$found === [
		[ 'name' => 'probe', 'args' => [ '/a/b', 'name' => 'x y', 'flag' ] ],
		[ 'name' => 'wrap', 'args' => [ 'size' => '2', 'content' => 'inner [probe /c/d]' ] ],
		[ 'name' => 'probe', 'args' => [ '/c/d' ] ],
		[ 'name' => 'probe', 'args' => [] ],
		[ 'name' => 'probe', 'args' => [ 'empty' => '', '/f/g' ] ],
		[ 'name' => 'probe', 'args' => [ 'alt' => '' ] ],
	] );
check( '...the calls in the content of one follow it, and a name nobody registered is no call', array_column( $found, 'name' ) === [ 'probe', 'wrap', 'probe', 'probe', 'probe', 'probe' ] );

// What the rendering hands to the callbacks is what this reads: the same pattern, the same arguments
\Nino\Html::renderHtml( $calls, $callsSource );
check( 'the arguments are the ones the callback of a shortcode gets when the page is rendered', $seen === array_values( array_map( static fn( array $call ): array => $call['args'], array_filter( $found, static fn( array $call ): bool => $call['name'] === 'probe' ) ) ) && count( $seen ) === 5 );

\Nino\Html::addFills( $calls, [ '/seed/calls/fill' => 'Y' ], '*' );
check( '...a scan reads the source as it stands: the fill in a call is not put in, as the call of a page has it put in when the page is drawn',
	\Nino\Html::shortcodeCalls( $calls, '[probe /a/b text="[[/seed/calls/fill]]"]' ) === [ [ 'name' => 'probe', 'args' => [ '/a/b', 'text' => '[[/seed/calls/fill]]' ] ] ]
	&& ( static function() use ( &$calls, &$seen ): bool { $seen = []; \Nino\Html::renderHtml( $calls, '[probe /a/b text="[[/seed/calls/fill]]"]' ); return $seen === [ [ '/a/b', 'text' => 'Y' ] ]; } )() );

check( '...nothing for a text with no bracket, an empty text and a bracket that opens no call', \Nino\Html::shortcodeCalls( $calls, '' ) === [] && \Nino\Html::shortcodeCalls( $calls, 'plain text' ) === []
	&& \Nino\Html::shortcodeCalls( $calls, '[ probe ] [probes] [/probe]' ) === [] );

\Nino\Html::addShortcode( $calls, 'late', static fn( array &$appData, array $args ): string => '' );
check( 'a shortcode registered after the first read is found by the next one', array_column( \Nino\Html::shortcodeCalls( $calls, '[late x]' ), 'name' ) === [ 'late' ] );
check( '...and a name the app data at hand did not register is no call there, whatever another one has', \Nino\Html::shortcodeCalls( $appData, '[probe /a/b]' ) === [] );

// shortcodeParts() cuts the same text by the same pattern into what stands at its top level - a component that sorts its children relies on the pieces being the text again
$parts = \Nino\Html::shortcodeParts( $calls, $callsSource );
check( 'the parts are the calls and the text between and around them, in the order they stand: each call as it is written, with the name it has, and what stands between the tags of a call is that call\'s and is not cut again',
	$parts === [
		[ 'name' => 'probe', 'text' => '[probe /a/b name="x y" flag]' ],
		[ 'name' => '', 'text' => ' text ' ],
		[ 'name' => 'wrap', 'text' => '[wrap size="2"]inner [probe /c/d][/wrap]' ],
		[ 'name' => '', 'text' => ' [unknown /e] ' ],
		[ 'name' => 'probe', 'text' => '[probe]' ],
		[ 'name' => '', 'text' => ' ' ],
		[ 'name' => 'probe', 'text' => '[probe empty="" /f/g]' ],
		[ 'name' => '', 'text' => ' ' ],
		[ 'name' => 'probe', 'text' => '[probe alt=""]' ],
	] );
check( '...put one after the other they are the text again, byte for byte, whatever it holds - a name nobody registered, a bracket that opens no call, a line break and a tab, text behind the last call',
	implode( '', array_column( $parts, 'text' ) ) === $callsSource
	&& array_filter( [ '', 'plain text', '[ probe ] [probes]', "a\n\t[probe x]\n[wrap]\n[probe y]\n[/wrap] tail [", '[[probe]] [probe]]' ],
		static fn( string $source ): bool => implode( '', array_column( \Nino\Html::shortcodeParts( $calls, $source ), 'text' ) ) !== $source ) === [] );
check( '...a text in the one form the notation has is the text again; an end that closes nothing is no part of any of them, and nor is the backslash of a bracket that is text',
	implode( '', array_column( \Nino\Html::shortcodeParts( $calls, '[ probe ] [/probe] \\[probe]' ), 'text' ) ) === '[ probe ]  \\[probe]' );
check( '...nothing for an empty text, one part of no name for a text with no call, and a name that is registered later is found by the next cut',
	\Nino\Html::shortcodeParts( $calls, '' ) === [] && \Nino\Html::shortcodeParts( $calls, 'plain text' ) === [ [ 'name' => '', 'text' => 'plain text' ] ]
	&& \Nino\Html::shortcodeParts( $calls, '[ probe ] [probes]' ) === [ [ 'name' => '', 'text' => '[ probe ] [probes]' ] ]
	&& array_column( \Nino\Html::shortcodeParts( $calls, 'a [late x] b' ), 'name' ) === [ '', 'late', '' ]
	&& \Nino\Html::shortcodeParts( $appData, '[probe /a/b]' ) === [ [ 'name' => '', 'text' => '[probe /a/b]' ] ] );

\Nino\Filesystem::removeDir( ninoSandboxDir( $calls ) );

echo "\n";


// --- Html::absoluteUrl - the callback that may give an address its own host ----

echo "Html::absoluteUrl - /nino/html/absolute-url, fired with the path and the address, a replaced address is the answer\n";

/**
 *	absoluteUrl() fires /nino/html/absolute-url with the path as given and
 *	the address it composed; a callback that sets url is the answer, none
 *	leaves the answer as it is, and a site without an address fires it too
 */
function absoluteUrlHook(): void {

	$hooked = ninoSandbox( 'html-absolute-url' );
	\Nino\Html::addFills( $hooked, [ '/project/website/general/url' => 'example.com/shop/' ], '*' );

	$plain = [ \Nino\Html::absoluteUrl( $hooked, '/page' ), \Nino\Html::absoluteUrl( $hooked ) ];
	check( 'without a callback the answer is https:// and the address of the website and the path', $plain === [ 'https://example.com/shop/page', 'https://example.com/shop' ] );

	$seen = [];
	\Nino\Callbacks::registerCallback( $hooked, '/nino/html/absolute-url', static function( array &$appData, mixed &$args ) use ( &$seen ): void {
		$seen[] = $args;
		if( str_starts_with( $args['path'], '/portal' ) === true )
			$args['url'] = 'https://portal.example.com'. substr( $args['path'], 7 );
	} );

	check( 'a callback that sets url is the answer', \Nino\Html::absoluteUrl( $hooked, '/portal/login' ) === 'https://portal.example.com/login' );
	check( '...it receives the path as given and the address the website composed', $seen[0] === [ 'path' => '/portal/login', 'url' => 'https://example.com/shop/portal/login' ] );
	check( '...and one that leaves url alone leaves the answer as it is', \Nino\Html::absoluteUrl( $hooked, '/page?a=1#b' ) === 'https://example.com/shop/page?a=1#b' && $seen[1]['path'] === '/page?a=1#b' );

	\Nino\Html::addFills( $hooked, [ '/project/website/general/url' => '' ], '*' );
	$seen = [];
	check( 'a website without an address fires it too, with an empty url, and a callback may give the path a host', \Nino\Html::absoluteUrl( $hooked, '/portal/x' ) === 'https://portal.example.com/x'
		&& $seen === [ [ 'path' => '/portal/x', 'url' => '' ] ] && \Nino\Html::absoluteUrl( $hooked, '/page' ) === '' );

	$hooked['./nino/callbacks']['/nino/html/absolute-url'] = [ [ static function( array &$appData, mixed &$args ): void { $args['url'] = 42; } ] ];
	check( 'a url that is no string is no address', \Nino\Html::absoluteUrl( $hooked, '/page' ) === '' );

	\Nino\Filesystem::removeDir( ninoSandboxDir( $hooked ) );
}

absoluteUrlHook();

echo "\n";


// A control character reaches the parser neither as the byte nor as a numeric reference, in any spelling: what a parser
// makes of one differs from one version of the library to the next, and the value is the same on each of them
$controls = [ 'a&#1;b', 'a&#1b', 'a&#0;b', 'a&#0b', 'a&#0000001;b', 'a&#X7f;b', 'a&#x7F;b', 'a&#x00001F;b', 'a&#8;b', 'a&#11;b', 'a&#12;b', 'a&#14;b', 'a&#31;b', 'a&#127;b', "a\x01b", "a\x7Fb", "a\0b" ];
check( 'a control character and every spelling of a reference to one are taken out before the text is read: decimal, hex, with zeros in front, without the semicolon',
	array_values( array_unique( array_map( static fn( string $html ): string => \Nino\Html::sanitizeHtml( $html, 'inline' ), $controls ) ) ) === [ 'ab' ] );
check( '...and nothing else: the tab, the line feed, the carriage return, a reference to a letter, to a character above the controls, and a hex reference that only begins like one',
	\Nino\Html::sanitizeHtml( 'a&#9;b&#10;c&#13;d&#100;e&#x1F600;f&#x7Fb;g&#1270;h', 'inline' ) === "a\tb\nc\rdde\u{1F600}f\u{7FB}g\u{4F6}h" );
check( '...in the value of an attribute as in a text, where the value is whole and is checked as what it is then: an address stays an address, and one that is a script once the reference is gone is none',
	\Nino\Html::sanitizeHtml( '<a href="/x&#1;y">t</a>', 'inline' ) === '<a href="/xy">t</a>' && str_contains( \Nino\Html::sanitizeHtml( '<a href="java&#1;script:alert(1)">t</a>', 'inline' ), 'script' ) === false );

// --- Cleanup ------------------------------------------------------------

ninoDone( $appData );
