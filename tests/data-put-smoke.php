<?php
declare(strict_types=1);

/**
 *	Nino								A compact filesystembased php framework
 *	data-put-smoke.php	Test of the functions that write the words and the picture slots of a page in one step:
 *											\Nino\Text::put() and values(), \Nino\Images::putSlot() and dropSlot() - what they
 *											create, set and remove, what they answer of what was there before, what they refuse
 *											before they touch a file, and that a text is cleaned as the Text panel cleans it.
 *											Runs against an isolated sandbox directory, never touches the real project data.
 *
 *	Usage: php tests/data-put-smoke.php
 */

require __DIR__. '/harness.php';
require __DIR__. '/fixtures/faultfs.php';

$appData = ninoSandbox( 'data-put' );
$sandbox = ninoSandboxDir( $appData );

echo "Sandbox: $sandbox\n\n";

mkdir( $sandbox. '/private/text', 0777, true );

$read = static fn( string $file ): array => (array) ( include $sandbox. '/private/'. $file );
$key = '/template/page-x/hero/title';

\Nino\Filesystem::putFileContent( $appData, '/text/de_DE.php', [ '[[/template/page-x/hero/old]]' => 'Alt', '[[/template/page-y/a/b]]' => 'Y' ] );
\Nino\Filesystem::putFileContent( $appData, '/text/en_US.php', [ '[[/template/page-x/hero/old]]' => 'Old' ] );
\Nino\Filesystem::putFileContent( $appData, '/text/global.php', [ '[[/project/company/general/name]]' => 'ACME' ] );
\Nino\Filesystem::putFileContent( $appData, '/text/meta.php', [ '/template/page-x/hero/old' => [ 'format' => 'inline' ], '/template/page-y/a/b' => [ 'format' => 'lines' ] ] );

echo "Text::put() and values()\n";

$was = \Nino\Text::put( $appData, [ $key => [ 'de_DE' => 'Titel' ] ] );
check( 'a new key is written to the file of every language, its text in the one that was named and an empty one in the others', $was === [ $key => [ 'de_DE' => null, 'en_US' => null ] ]
	&& $read( 'text/de_DE.php' )['[['. $key. ']]'] === 'Titel' && $read( 'text/en_US.php' )['[['. $key. ']]'] === '' );

$was = \Nino\Text::put( $appData, [ $key => [ 'en_US' => 'Title' ] ] );
check( 'a key that is there is set in the language named and in no other, and the answer is what stood there', $was === [ $key => [ 'en_US' => '' ] ]
	&& $read( 'text/en_US.php' )['[['. $key. ']]'] === 'Title' && $read( 'text/de_DE.php' )['[['. $key. ']]'] === 'Titel' );

$was = \Nino\Text::put( $appData, [ '/template/page-x/hero/other' => [ 'de_DE' => 'Ein' ] ], [ '/template/page-x/hero/old', '/project/company/general/name' ] );
check( 'a key that is removed leaves every language file, global.php and meta.php with it; the others are not touched',
	$was['/template/page-x/hero/old'] === [ 'de_DE' => 'Alt', 'en_US' => 'Old' ] && $was['/project/company/general/name'] === [ '*' => 'ACME' ]
	&& array_key_exists( '[[/template/page-x/hero/old]]', $read( 'text/de_DE.php' ) ) === false && array_key_exists( '[[/template/page-x/hero/old]]', $read( 'text/en_US.php' ) ) === false
	&& $read( 'text/global.php' ) === [] && array_keys( $read( 'text/meta.php' ) ) === [ '/template/page-y/a/b' ] && $read( 'text/de_DE.php' )['[[/template/page-y/a/b]]'] === 'Y' );

// Where a key a file does not hold is put: by the order the caller gives, else at the end
$ordered = static fn( string $file ): array => array_values( array_filter( array_keys( $read( $file ) ), static fn( string $name ): bool => str_contains( $name, '/page-o/' ) ) );
$line = static fn( string ...$names ): array => array_map( static fn( string $name ): string => '[[/template/page-o/a/'. $name. ']]', $names );
$order = [ '/template/page-o/a/one', '/template/page-o/a/two', '/template/page-o/a/three', '/template/page-o/a/four' ];
$gone = [];

\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', static fn( array $content ): array => $content + [ '[[/template/page-o/a/one]]' => '1', '[[/template/page-o/a/four]]' => '4' ] );
\Nino\Text::put( $appData, [ '/template/page-o/a/three' => [ 'de_DE' => '3' ], '/template/page-o/a/two' => [ 'de_DE' => '2' ] ], [], [], $gone, $order );
check( 'a key a file does not hold is put behind the nearest key before it in the order that the file holds', $ordered( 'text/de_DE.php' ) === $line( 'one', 'two', 'three', 'four' ) );

\Nino\Text::put( $appData, [], [ '/template/page-o/a/one', '/template/page-o/a/three', '/template/page-o/a/four' ] );
\Nino\Text::put( $appData, [ '/template/page-o/a/one' => [ 'de_DE' => '1' ] ], [], [], $gone, $order );
check( 'a key with no key before it in the order that the file holds is put in front of the nearest one after it', $ordered( 'text/de_DE.php' ) === $line( 'one', 'two' ) );

\Nino\Text::put( $appData, [ '/template/page-o/a/five' => [ 'de_DE' => '5' ] ], [], [], $gone, $order );
check( 'a key the order does not name, or with no key of the order in the file, is put at the end', $ordered( 'text/de_DE.php' ) === $line( 'one', 'two', 'five' ) );

$bytes = (string) file_get_contents( $sandbox. '/private/text/de_DE.php' );
\Nino\Text::put( $appData, [ '/template/page-o/a/six' => [ 'de_DE' => '6' ] ] );
$plain = (string) file_get_contents( $sandbox. '/private/text/de_DE.php' );
file_put_contents( $sandbox. '/private/text/de_DE.php', $bytes );
\Nino\Text::put( $appData, [ '/template/page-o/a/six' => [ 'de_DE' => '6' ] ], [], [], $gone, [] );
check( 'with no order a call writes the bytes it writes without the parameter: a new key at the end of the file', $plain === (string) file_get_contents( $sandbox. '/private/text/de_DE.php' ) && $ordered( 'text/de_DE.php' ) === $line( 'one', 'two', 'five', 'six' ) );

$bytes = (string) file_get_contents( $sandbox. '/private/text/de_DE.php' );
\Nino\Text::put( $appData, [ '/template/page-o/a/two' => [ 'de_DE' => '22' ] ] );
$plainSet = (string) file_get_contents( $sandbox. '/private/text/de_DE.php' );
file_put_contents( $sandbox. '/private/text/de_DE.php', $bytes );
\Nino\Text::put( $appData, [ '/template/page-o/a/two' => [ 'de_DE' => '22' ] ], [], [], $gone, [ '/template/page-o/a/six', '/template/page-o/a/two' ] );
check( 'a key a file holds keeps its place when its text changes, with an order and with none, and the file is the one with only that text replaced',
	$ordered( 'text/de_DE.php' ) === $line( 'one', 'two', 'five', 'six' ) && $plainSet === (string) file_get_contents( $sandbox. '/private/text/de_DE.php' ) && $read( 'text/de_DE.php' )['[[/template/page-o/a/two]]'] === '22'
	&& $ordered( 'text/de_DE.php' ) === array_keys( array_intersect_key( $read( 'text/de_DE.php' ), array_flip( $line( 'one', 'two', 'five', 'six' ) ) ) ) );

\Nino\Text::put( $appData, [], [ '/template/page-o/a/one', '/template/page-o/a/two', '/template/page-o/a/five', '/template/page-o/a/six' ] );
\Nino\Filesystem::mutate( $appData, '/text/de_DE.php', static fn( array $content ): array => $content + [ '[[/template/page-o/a/one]]' => '1', '[[/template/page-q/a/x]]' => 'x', '[[/template/page-o/a/four]]' => '4' ] );
\Nino\Text::put( $appData, [ '/template/page-o/a/two' => [ 'de_DE' => '2' ] ], [], [], $gone, $order );
check( 'a key goes behind the nearest key before it that the file holds, even where a key the order does not name stands between it and the one after it', array_values( array_filter( array_keys( $read( 'text/de_DE.php' ) ), static fn( string $name ): bool => str_contains( $name, '/page-o/' ) || str_contains( $name, '/page-q/' ) ) ) === [ ...$line( 'one', 'two' ), '[[/template/page-q/a/x]]', ...$line( 'four' ) ] );
\Nino\Text::put( $appData, [], [ '/template/page-o/a/one', '/template/page-o/a/two', '/template/page-o/a/four', '/template/page-q/a/x' ] );

// What a value is as the Text panel stores it: the format of the key, the brackets of a call an entity
$evil = '<script>alert(1)</script><b onclick="x()">fett</b> [template /templates/x] [[/a/b/c/d]] "q"';
\Nino\Text::put( $appData, [ '/template/page-x/hero/plain' => [ 'de_DE' => $evil ] ], [], [ '/template/page-x/hero/plain' => 'plain' ] );
\Nino\Text::put( $appData, [ '/template/page-x/hero/rich' => [ 'de_DE' => $evil ] ], [], [ '/template/page-x/hero/rich' => 'inline' ] );
check( 'a text is cleaned as the panel cleans it, by the format the caller names for the key', $read( 'text/de_DE.php' )['[[/template/page-x/hero/plain]]'] === \Nino\Text::sanitizeValue( $evil, 'plain' )
	&& $read( 'text/de_DE.php' )['[[/template/page-x/hero/rich]]'] === \Nino\Text::sanitizeValue( $evil, 'inline' ) && str_contains( implode( '', $read( 'text/de_DE.php' ) ), '<script' ) === false
	&& str_contains( implode( '', $read( 'text/de_DE.php' ) ), '[template' ) === false );

// A < of a plain text that opens no tag is a character of the text, stored as an entity; what opens a tag falls
$lone = [ 'Kinder <6 Jahre frei, Erwachsene 5 Euro' => 'Kinder &lt;6 Jahre frei, Erwachsene 5 Euro', '<3' => '&lt;3', 'Preis <= 5' => 'Preis &lt;= 5', '1<2 und 3>2' => '1&lt;2 und 3>2', 'a < b' => 'a &lt; b', '<' => '&lt;', '<ä x>y' => '&lt;ä x>y' ];
$dropped = [ '<b>x</b>' => 'x', '<script>alert(1)</script>y' => 'alert(1)y', 'x" onmouseover="a' => 'x&quot; onmouseover=&quot;a', 'a <x b' => 'a ', '</ x>y' => 'y', '<!-- c -->x' => 'x', '<?php x ?>y' => 'y', '<B>x</B>' => 'x', '<SCRIPT>alert(1)</SCRIPT>y' => 'alert(1)y' ];
$stored = static function( string $text ) use ( $appData, $read ): string {
	\Nino\Text::put( $appData, [ '/template/page-lt/hero/lt' => [ 'de_DE' => $text ] ], [], [ '/template/page-lt/hero/lt' => 'plain' ] );
	return $read( 'text/de_DE.php' )['[[/template/page-lt/hero/lt]]'];
};
$loneOk = true;
foreach( $lone as $typed => $held ) {
	$loneOk = $loneOk && $stored( $typed ) === $held && $stored( $held ) === $held && \Nino\Text::typed( $held, 'plain' ) === $typed;
}
check( 'a < of a plain text that no letter, / , ! or ? follows is stored as &lt;, a second save of the stored text stores it as it is, and the field shows what was typed', $loneOk );
$goneOk = true;
foreach( $dropped as $typed => $held ) {
	$goneOk = $goneOk && $stored( $typed ) === $held;
}
check( 'what opens a tag in a plain text falls as before, a quote is an entity', $goneOk );
check( 'a plain value that holds a raw < and a quote as entities is shown as it was typed', \Nino\Text::typed( 'a < b &quot;c&quot;', 'plain' ) === 'a < b "c"' && \Nino\Text::length( \Nino\Text::typed( 'a < b &quot;c&quot;', 'plain' ), 'plain' ) === 9 );
check( 'typed() answers a value of any other format as it is stored', \Nino\Text::typed( 'a &lt; b', 'inline' ) === 'a &lt; b' );

// Refused before a file is touched: the whole call
\Nino\Filesystem::mutate( $appData, '/text/global.php', static fn( array $content ): array => $content + [ '[[/project/company/general/tag]]' => 'Tag' ] );
$files = [ 'text/de_DE.php', 'text/en_US.php', 'text/global.php', 'text/meta.php' ];
$snapshot = static fn(): array => array_map( static fn( string $file ): string => (string) file_get_contents( $GLOBALS['sandbox']. '/private/'. $file ), $files );
$stands = $snapshot();
// Refused whole, before a file is touched: a key that is none of the form, with a path, with a capital, a language with no file, a text that is none,
// a key that is global, a key set and removed
$refused = [
	[ [ '/_nino/webpage/x/uri' => [ 'de_DE' => 'x' ], $key => [ 'de_DE' => 'y' ] ], [] ],
	[ [ '/template/../x/y/z' => [ 'de_DE' => 'x' ] ], [] ],
	[ [ $key => [ 'fr_FR' => 'x' ] ], [] ],
	[ [ $key => [ 'de_DE' => [ 'x' ] ] ], [] ],
	[ [ '/project/company/general/tag' => [ 'de_DE' => 'x' ] ], [] ],
	[ [ $key => [ 'de_DE' => 'x' ] ], [ $key ] ],
	[ [ $key => [ 'de_DE' => 'x' ] ], [ '/project/../x' ] ],
];
$answers = array_map( static fn( array $call ): ?array => \Nino\Text::put( $GLOBALS['appData'], $call[0], $call[1] ), $refused );
check( 'a call with a key or a language or a text that is none, a global key to set or a key set and removed is refused whole, and no file is touched', array_filter( $answers, static fn( ?array $answer ): bool => $answer !== null ) === [] && $snapshot() === $stands );

// The format that meta.php sets for a key is the Text Keys tab's decision and the caller does not overrule it
$plainKey = '/template/page-x/hero/alt';
\Nino\Filesystem::mutate( $appData, '/text/meta.php', static fn( array $meta ): array => $meta + [ $plainKey => [ 'format' => 'plain' ] ] );
\Nino\Text::put( $appData, [ $plainKey => [ 'de_DE' => $evil ] ], [], [ $plainKey => 'inline' ] );
check( 'a key whose format meta.php sets is cleaned by that one, whatever format the caller names for it', $read( 'text/de_DE.php' )['[['. $plainKey. ']]'] === \Nino\Text::sanitizeValue( $evil, 'plain' ) );

$keys = \Nino\Text::values( $appData, '/template/page-x' );
check( 'values() answers the keys below a namespace in every language, and not a key that only begins alike', array_keys( $keys ) === [ '/template/page-x/hero/alt', '/template/page-x/hero/other', '/template/page-x/hero/plain', '/template/page-x/hero/rich', $key ]
	&& $keys[$key] === [ 'de_DE' => 'Titel', 'en_US' => 'Title' ] && \Nino\Text::values( $appData, '/template/page' ) === [] && \Nino\Text::values( $appData, '/template/../x' ) === [] && \Nino\Text::values( $appData, '' ) === [] );

// A file that cannot be written ends the call: what it wrote before is given back, file by file, and the answer is null
$failOn = static function( array $files, ?callable $meanwhile = null ): void {

	$hits = 0;

	FaultFs::on( [ 'rename' => static function( string $to ) use ( $files, $meanwhile, &$hits ): bool {

		if( preg_match( '#/private(/text/[A-Za-z_]+\.php)$#', $to, $path ) !== 1 || in_array( $path[1], $files, true ) === false )
			return false;

		// A writer that comes in between: once, when the first file fails
		if( $meanwhile !== null && ++$hits === 1 )
			$meanwhile();

		return true;
	} ] );
};
$set = [ '/template/page-z/hero/new' => [ 'de_DE' => 'Neu', 'en_US' => 'New' ] ];
$drop = [ '/template/page-y/a/b' ];
$stands = $snapshot();

ninoWarnings();
$failOn( [ '/text/meta.php' ] );
$answer = \Nino\Text::put( $appData, $set, $drop );
FaultFs::off();
check( 'a call whose meta.php cannot be written answers null, and the files it wrote before - the language files - are as they were, byte for byte', $answer === null && $snapshot() === $stands && ninoWarnings() === [] );

$failOn( [ '/text/en_US.php' ] );
$answer = \Nino\Text::put( $appData, $set, $drop );
FaultFs::off();
check( 'a call whose second language file cannot be written answers null and gives back the first, byte for byte', $answer === null && $snapshot() === $stands );

$answer = \Nino\Text::put( $appData, $set, $drop );
check( 'the same call with the files to be had is written, and answers what stood there', is_array( $answer ) === true && $answer['/template/page-y/a/b'] === [ 'de_DE' => 'Y' ] && $read( 'text/de_DE.php' )['[[/template/page-z/hero/new]]'] === 'Neu' && isset( $read( 'text/meta.php' )['/template/page-y/a/b'] ) === false );
\Nino\Text::put( $appData, [ '/template/page-y/a/b' => [ 'de_DE' => 'Y' ] ], [ '/template/page-z/hero/new' ] );
\Nino\Filesystem::mutate( $appData, '/text/meta.php', static fn( array $meta ): array => $meta + [ '/template/page-y/a/b' => [ 'format' => 'lines' ] ] );
$stands = $snapshot();

// Another writer lands in the file that was written, between the write and the give back: its key stays, and so does what the call did not write
$foreign = static function() use ( $sandbox ): void {
	$held = (array) ( include $sandbox. '/private/text/de_DE.php' );
	file_put_contents( $sandbox. '/private/text/de_DE.php', '<?php return '. var_export( $held + [ '[[/template/page-x/hero/foreign]]' => 'Fremd' ], true ). ';' );
};
$failOn( [ '/text/en_US.php' ], $foreign );
$answer = \Nino\Text::put( $appData, $set, $drop );
FaultFs::off();
$kept = $read( 'text/de_DE.php' );
check( 'a writer that landed in the first file before it was given back keeps its key, and the call takes back its own: the key it set is gone, the one it removed is back', $answer === null && ( $kept['[[/template/page-x/hero/foreign]]'] ?? null ) === 'Fremd'
	&& isset( $kept['[[/template/page-z/hero/new]]'] ) === false && ( $kept['[[/template/page-y/a/b]]'] ?? null ) === 'Y' && $read( 'text/en_US.php' ) === ( include $sandbox. '/private/text/en_US.php' ) && array_key_exists( '[[/template/page-z/hero/new]]', $read( 'text/en_US.php' ) ) === false );
\Nino\Text::put( $appData, [], [ '/template/page-x/hero/foreign' ] );

// A file that is not given back is named in the log
ninoWarnings();
$renames = 0;
FaultFs::on( [ 'rename' => static function( string $to ) use ( &$renames ): bool {
	return preg_match( '#/private/text/[A-Za-z_]+\.php$#', $to ) === 1 && ++$renames > 1;
} ] );
$answer = \Nino\Text::put( $appData, $set, $drop );
FaultFs::off();
$warnings = ninoWarnings();
check( 'a file that cannot be given back is named in a warning, and the call answers null', $answer === null && count( $warnings ) === 1 && str_contains( $warnings[0], '/text/de_DE.php' ) );
\Nino\Text::put( $appData, [ '/template/page-y/a/b' => [ 'de_DE' => 'Y' ] ], [ '/template/page-z/hero/new' ] );

// A give-back that fails goes on with the files before it: put writes each file's set and drop together, so what is left half written is the
// less the more is given back. The third file cannot be written and the give-back of the second fails; the first is given back all the same
$appData['/nino/locales/available'] = [ 'de_DE', 'en_US', 'fr_FR' ];
foreach( [ 'de_DE', 'en_US', 'fr_FR' ] as $language )
	\Nino\Filesystem::mutate( $appData, '/text/'. $language. '.php', static fn( array $content ): array => $content + [ '[[/template/page-w/a/dropped]]' => 'Weg '. $language ] );
$stands = $snapshot();
$renames = 0;
ninoWarnings();
FaultFs::on( [ 'rename' => static function( string $to ) use ( &$renames ): bool {
	return preg_match( '#/private/text/[A-Za-z_]+\.php$#', $to ) === 1 && ++$renames >= 3 && $renames <= 4;
} ] );
$answer = \Nino\Text::put( $appData, [ '/template/page-w/a/made' => [ 'de_DE' => 'Neu' ] ], [ '/template/page-w/a/dropped' ] );
FaultFs::off();
$warnings = ninoWarnings();
$after = $snapshot();
check( 'a put whose third file cannot be written and whose give-back of the second fails answers null, gives the first file back and names the second alone as not given back',
	$answer === null && $after[0] === $stands[0] && $after[1] !== $stands[1] && count( $warnings ) === 1 && str_contains( $warnings[0], '/text/en_US.php' ) && str_contains( $warnings[0], '/text/de_DE.php' ) === false );
@unlink( $sandbox. '/private/text/fr_FR.php' );
foreach( [ 'de_DE', 'en_US' ] as $language )
	\Nino\Filesystem::putFileContent( $appData, '/text/'. $language. '.php', array_diff_key( (array) $read( 'text/'. $language. '.php' ), [ '[[/template/page-w/a/dropped]]' => 1, '[[/template/page-w/a/made]]' => 1 ] ) );
$appData['/nino/locales/available'] = [ 'de_DE', 'en_US' ];
unset( $appData['./nino/locales/text'] );

// A file the call made is taken away where a later file cannot be written - and not where another writer has put a key of its own in it meanwhile
$appData['/nino/locales/available'] = [ 'de_DE', 'en_US', 'fr_FR' ];
$made = $sandbox. '/private/text/fr_FR.php';
\Nino\Filesystem::mutate( $appData, '/text/global.php', static fn( array $content ): array => $content + [ '[[/project/company/general/gone]]' => 'Weg' ] );
$stands = $snapshot();
$newKey = [ '/template/page-z/hero/made' => [ 'de_DE' => 'Neu' ] ];

$failOn( [ '/text/global.php' ] );
$answer = \Nino\Text::put( $appData, $newKey, [ '/project/company/general/gone' ] );
FaultFs::off();
clearstatcache();
check( 'a language file that the call made and a later file that cannot be written: the answer is null, the made file is gone and the files that were there are as they were', $answer === null && is_file( $made ) === false && $snapshot() === $stands );

$failOn( [ '/text/global.php' ], static function() use ( $made ): void {
	file_put_contents( $made, '<?php return '. var_export( [ '[[/template/page-x/hero/foreign]]' => 'Fremd' ], true ). ';' );
} );
$answer = \Nino\Text::put( $appData, $newKey, [ '/project/company/general/gone' ] );
FaultFs::off();
clearstatcache();
check( 'a key that another writer put in the made file meanwhile keeps the file: it holds that key alone, the call\'s own is taken out', $answer === null && is_file( $made ) === true && (array) ( include $made ) === [ '[[/template/page-x/hero/foreign]]' => 'Fremd' ] && $snapshot() === $stands );
@unlink( $made );
$appData['/nino/locales/available'] = [ 'de_DE', 'en_US' ];
\Nino\Filesystem::mutate( $appData, '/text/global.php', static fn( array $content ): array => array_diff_key( $content, [ '[[/project/company/general/gone]]' => 1 ] ) );

echo "\nImages::putSlot() and dropSlot()\n";

$slot = '/template/page-x/hero/image';
$config = static fn(): array => $GLOBALS['read']( 'config.php' )['/nino/html/images'] ?? [];

check( 'a slot is created in config.php with no file, and the answer says it was not there', \Nino\Images::putSlot( $appData, $slot, [ 'label' => 'Hero', 'width' => 1200, 'height' => 600 ] ) === []
	&& $config()[$slot] === [ 'label' => 'Hero', 'width' => 1200, 'height' => 600, 'filename' => null ] && $appData['/nino/html/images'][$slot]['width'] === 1200 );

// A file and an alt text saved by another request, then the slot is set again
\Nino\Filesystem::mutate( $appData, '/config.php', static function( array $content ) use ( $slot ): array {
	$content['/nino/html/images'][$slot]['filename'] = 'hero.webp';
	$content['/nino/html/images'][$slot]['alt'] = [ 'de_DE' => 'Haus' ];
	return $content;
} );
$was = \Nino\Images::putSlot( $appData, $slot, [ 'label' => 'Held', 'width' => 800, 'height' => 400 ] );
check( 'a slot that is there is set - its label and its size - and keeps its file and its alt texts; the answer is the slot as it was',
	$was['label'] === 'Hero' && $was['filename'] === 'hero.webp' && $config()[$slot] === [ 'label' => 'Held', 'width' => 800, 'height' => 400, 'filename' => 'hero.webp', 'alt' => [ 'de_DE' => 'Haus' ] ] );

$stands = (string) file_get_contents( $sandbox. '/private/config.php' );
$refused = [
	[ '/Template/x', [ 'label' => 'L', 'width' => 10, 'height' => 10 ] ],
	[ '/template/../x', [ 'label' => 'L', 'width' => 10, 'height' => 10 ] ],
	[ $slot, [ 'label' => '  ', 'width' => 10, 'height' => 10 ] ],
	[ $slot, [ 'label' => 'L', 'width' => 100000, 'height' => 100000 ] ],
	[ $slot, [ 'label' => 'L', 'width' => 10, 'height' => 10, 'filename' => '../../config.php' ] ],
	[ $slot, [ 'label' => 'L', 'width' => 10, 'height' => 10, 'filename' => "a\0.webp" ] ],
];
$refusedAll = array_filter( $refused, static fn( array $call ): bool => \Nino\Images::putSlot( $GLOBALS['appData'], $call[0], $call[1] ) !== false );
check( 'a slot with a uri that is none, a label that is none, a size no upload can fill or a file name that leaves /images/ is refused, and config.php is as it was', $refusedAll === [] && (string) file_get_contents( $sandbox. '/private/config.php' ) === $stands );

check( 'dropSlot() takes the slot out of config.php and answers it; its file is not touched', \Nino\Images::dropSlot( $appData, $slot )['filename'] === 'hero.webp' && isset( $config()[$slot] ) === false && isset( $appData['/nino/html/images'][$slot] ) === false );
check( '...and a slot that is not there is none to drop', \Nino\Images::dropSlot( $appData, $slot ) === false && \Nino\Images::dropSlot( $appData, '/x/../y' ) === false );

// A reader takes the lock, includes the file and writes what it read back: the compiled copy OPcache holds of the file has to be
// gone before the lock is, or the next writer reads the list as it was and the entry written here is lost. OPcache is off on the
// command line, so the order is read in the method: the write, the invalidation, the release, in that order, and no invalidation after
$body = ( static function(): string {
	$method = new \ReflectionMethod( \Nino\Filesystem::class, 'putFileContent' );
	return implode( '', array_slice( (array) file( (string) $method->getFileName() ), $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1 ) );
} )();
$written = strpos( $body, 'self::_writeFile(' );
$invalidated = strpos( $body, 'opcache_invalidate(' );
$released = strpos( $body, 'self::unlockFile(', (int) $written );
check( 'SAFETY: a write drops the compiled copy of the file before it releases the lock, and at no other place',
	$written !== false && $invalidated !== false && $released !== false && $written < $invalidated && $invalidated < $released && substr_count( $body, 'opcache_invalidate(' ) === 1 );

// --- Filesystem::removeDir - a link is dropped as a link and never entered ---------------

echo "\nFilesystem::removeDir\n";

$cases = $sandbox. '/removedir';
$outside = $cases. '/outside';
$makeOutside = static function( string $dir ): void {
	@mkdir( $dir. '/sub/deeper', 0777, true );
	file_put_contents( $dir. '/a.txt', 'a' );
	file_put_contents( $dir. '/sub/b.txt', 'b' );
	file_put_contents( $dir. '/sub/deeper/c.txt', 'c' );
};
$whole = static fn( string $dir ): bool => @file_get_contents( $dir. '/a.txt' ) === 'a' && @file_get_contents( $dir. '/sub/b.txt' ) === 'b' && @file_get_contents( $dir. '/sub/deeper/c.txt' ) === 'c';
$makeOutside( $outside );
$linkable = function_exists( 'symlink' ) === true;

// a link to a folder outside, as the folder's own entry
mkdir( $cases. '/one/inner', 0777, true );
file_put_contents( $cases. '/one/inner/f.txt', 'f' );
$linkable && symlink( $outside, $cases. '/one/lnk' );
\Nino\Filesystem::removeDir( $cases. '/one' );
check( 'a link to a folder outside is dropped with the folder it stands in, and what it points at is whole', is_dir( $cases. '/one' ) === false && is_link( $cases. '/one/lnk' ) === false && $whole( $outside ) === true );

// a link deep in the tree
mkdir( $cases. '/two/a/b/c', 0777, true );
$linkable && symlink( $outside, $cases. '/two/a/b/c/deep' );
$linkable && symlink( $outside. '/a.txt', $cases. '/two/a/file-link' );
\Nino\Filesystem::removeDir( $cases. '/two' );
check( 'a link deep in the tree - to a folder or to a file - is dropped, nothing of the tree stays, and the target is whole', file_exists( $cases. '/two' ) === false && is_link( $cases. '/two' ) === false && $whole( $outside ) === true );

// the path itself is a link
$linkable && symlink( $outside, $cases. '/self' );
\Nino\Filesystem::removeDir( $cases. '/self' );
check( 'a link as the path itself is dropped and not entered: the link is gone, the folder it pointed at is whole', is_link( $cases. '/self' ) === false && file_exists( $cases. '/self' ) === false && $whole( $outside ) === true );

// a link to a file as the path
$linkable && symlink( $outside. '/a.txt', $cases. '/filelink' );
\Nino\Filesystem::removeDir( $cases. '/filelink' );
check( 'a link to a file as the path is dropped and the file stays', is_link( $cases. '/filelink' ) === false && is_file( $outside. '/a.txt' ) === true );

// a broken link, in a tree and as the path
mkdir( $cases. '/three', 0777, true );
$linkable && symlink( $cases. '/nowhere', $cases. '/three/broken' );
$linkable && symlink( $cases. '/nowhere', $cases. '/broken' );
\Nino\Filesystem::removeDir( $cases. '/three' );
\Nino\Filesystem::removeDir( $cases. '/broken' );
check( 'a broken link in a tree and as the path is dropped as well', is_dir( $cases. '/three' ) === false && is_link( $cases. '/three/broken' ) === false && is_link( $cases. '/broken' ) === false );

// the path of a link ends in a slash, in /. or in both: it names what the link points at in the eyes of the file system, and the link is dropped all the same
foreach( [ '/' => 'slash', '/.' => 'dot', '//' => 'slashes', '/./' => 'dotslash' ] as $end => $name ) {
	$linkable && symlink( $outside, $cases. '/end-'. $name );
	\Nino\Filesystem::removeDir( $cases. '/end-'. $name. $end );
	check( 'a link whose path ends in "'. $end. '" is dropped, and what it points at is whole', is_link( $cases. '/end-'. $name ) === false && file_exists( $cases. '/end-'. $name ) === false && $whole( $outside ) === true );
}

// what is not there, a file and an ordinary tree: as it was
\Nino\Filesystem::removeDir( $cases. '/not-there' );
file_put_contents( $cases. '/plain.txt', 'x' );
\Nino\Filesystem::removeDir( $cases. '/plain.txt' );
$makeOutside( $cases. '/tree' );
\Nino\Filesystem::removeDir( $cases. '/tree' );
check( 'what is not there is nothing, a file is deleted, and a tree with no link in it is deleted whole', is_file( $cases. '/plain.txt' ) === false && file_exists( $cases. '/tree' ) === false && $whole( $outside ) === true );
check( ( $linkable === true ? '' : '(no symlinks here) ' ). 'the tree of the targets of the cases was never entered', $whole( $outside ) === true && count( (array) scandir( $outside ) ) === 4 );


ninoDone( $appData );
