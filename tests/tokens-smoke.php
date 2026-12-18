<?php
declare(strict_types=1);

/**
 *	Nino
 *	tokens-smoke.php	Contract test for the tokens of the kernel: what a theme may set a token to and what is written to the css for it, and the
 *											tokens of the page:
 *
 *												A. validValue() and written(): every kind, every form of a value that a kind takes, and the values it refuses - on a
 *													 token of a group as the register gives it (with its default) and on a token of the page, whose factor of the brand
 *													 is written once
 *												B. \Nino\Components::PAGE and the first :root rule of Nino.css hold each other: every token of the list is in the rule with
 *													 its value - with the factor of the brand put on space 1 and a text - and every token of the page in the rule is in the list or is
 *													 space 2 to 6, which the rule works out of space 1 and the multiplier
 *
 *	Usage: php tests/tokens-smoke.php
 */

define( 'NINO_FEATURES_DIR', sys_get_temp_dir(). '/nino-tokens-features-'. bin2hex( random_bytes( 6 ) ) );
mkdir( NINO_FEATURES_DIR, 0755, true );
register_shutdown_function( static function(): void {
	\Nino\Filesystem::removeDir( NINO_FEATURES_DIR );
} );

require __DIR__. '/harness.php';

$ignored = ninoWarnings();
$app = ninoSandbox( 'tokens' );

/**	A token of a group, with the default its part gives it	*/
function tokenOf( string $kind, string $default = 'var(--page-space-3)', array $more = [] ): array {
	return array_replace( [ 'token' => '--tidy-one', 'label' => 'One', 'kind' => $kind, 'default' => $default ], $more );
}

/**	What written() says of a value, or the class of what it throws	*/
function tokenWritten( array $token, mixed $value ): string {

	try {
		return \Nino\Components::written( $token, (string) $value );
	}
	catch( \Throwable $thrown ) {
		return get_class( $thrown );
	}
}

// --- A. What a value is, and what is written for it --------------------------------------------------

echo "Components::validValue() and written() - space, text and length\n";

$space = tokenOf( 'space' );
$text = tokenOf( 'text', '1rem' );
$length = tokenOf( 'length', '.375rem' );

$shares = [
	'120%'		=> '1.2',
	'100%'		=> '1',
	'1%'			=> '0.01',
	'12.5%'		=> '0.125',
	'33.33%'	=> '0.3333',
	'150.5%'	=> '1.505',
	'999%'		=> '9.99',
	'1000%'		=> '10',
	'1000.00%'	=> '10',
	'7%'			=> '0.07',
];
$bad = [];

foreach( $shares as $share => $factor )
	foreach( [ $space, $text, $length ] as $token )
		if( \Nino\Components::validValue( $token, $share ) !== true || \Nino\Components::written( $token, $share ) !== 'calc( ( '. $token['default'] .' ) * '. $factor .' )' )
			$bad[] = $token['kind']. ' '. $share;

check( 'a share of the default, N% from 1 to 1000 with two decimals at most, is calc( ( <default> ) * <N / 100> ) for a space, a text and a length - the factor in whole numbers, with no float in it'. ( $bad === [] ? '' : ' - taken: '. implode( ', ', $bad ) ), $bad === [] );
check( '...the default is put in as it is, a clamp() with its commas as well, and a default of 0 is a default',
	\Nino\Components::written( tokenOf( 'text', 'clamp( 2rem, 1.3rem + 3.2vw, 3.5rem )' ), '110%' ) === 'calc( ( clamp( 2rem, 1.3rem + 3.2vw, 3.5rem ) ) * 1.1 )'
	&& \Nino\Components::written( tokenOf( 'length', '0' ), '0' ) === '0px' && \Nino\Components::written( tokenOf( 'length', '0' ), '3px' ) === '3px' );
check( '...a share of a default that is a bare number - 0, 1.5 - is no value, since calc( ( 0 ) * 1.5 ) is no length; a length of its own is, and a share of 0px is',
	\Nino\Components::validValue( tokenOf( 'length', '0' ), '150%' ) === false && \Nino\Components::validValue( tokenOf( 'space', '1.5' ), '120%' ) === false && \Nino\Components::validValue( tokenOf( 'text', '.5' ), '120%' ) === false
	&& tokenWritten( tokenOf( 'length', '0' ), '150%' ) === \InvalidArgumentException::class && \Nino\Components::validValue( tokenOf( 'length', '0' ), '2rem' ) === true
	&& \Nino\Components::written( tokenOf( 'length', '0px' ), '150%' ) === 'calc( ( 0px ) * 1.5 )' );
check( 'validForm() is the form of a value of some kind: a share, a length with or without a minus, a number, a time, a word - and nothing a stylesheet could be ended with',
	array_filter( [ '120%', '2rem', '0', '1.5', '-1', '.15s', '200ms', 'uppercase', 'small-caps', '-0.02em', '-1px', '-.5rem', '-3vw', '-0.0001em', '-0.10em' ], static fn( string $value ): bool => \Nino\Components::validForm( $value ) !== true ) === []
	&& array_filter( [ '1px; } body { display: none } </style><script>x</script>', 'url(https://x/y)', 'calc( 1px )', 'var(--a)', '', 'A', '1a', '0%', "1px\n", ' 1px', '-0px', '-0.0em', '-.0rem', '-5%', '-1pt', '-1px; } body { display: none }', '--1px', '-0.02em ', '-calc( 1px )' ], static fn( string $value ): bool => \Nino\Components::validForm( $value ) === true ) === []
	&& \Nino\Components::validForm( 5 ) === false && \Nino\Components::validForm( null ) === false );

$fixed = [
	'3rem'		=> [ 'calc( 3rem * var(--brand-scale-space) )', 'calc( 3rem * var(--brand-scale-text) )', '3rem' ],
	'999px'		=> [ 'calc( 999px * var(--brand-scale-space) )', 'calc( 999px * var(--brand-scale-text) )', '999px' ],
	'.5rem'		=> [ 'calc( .5rem * var(--brand-scale-space) )', 'calc( .5rem * var(--brand-scale-text) )', '.5rem' ],
	'1.25rem'	=> [ 'calc( 1.25rem * var(--brand-scale-space) )', 'calc( 1.25rem * var(--brand-scale-text) )', '1.25rem' ],
	'2em'			=> [ '2em', '2em', '2em' ],
	'70ch'		=> [ 'calc( 70ch * var(--brand-scale-space) )', 'calc( 70ch * var(--brand-scale-text) )', '70ch' ],
	'50vw'		=> [ 'calc( 50vw * var(--brand-scale-space) )', 'calc( 50vw * var(--brand-scale-text) )', '50vw' ],
	'10vh'		=> [ 'calc( 10vh * var(--brand-scale-space) )', 'calc( 10vh * var(--brand-scale-text) )', '10vh' ],
	'0'				=> [ '0px', '0px', '0px' ],
];
$bad = [];

foreach( $fixed as $value => $written )
	foreach( [ $space, $text, $length ] as $at => $token ) {

		// A key of 0 is the number 0 in a php array: the value is the text
		$value = (string) $value;

		if( \Nino\Components::validValue( $token, $value ) !== true || \Nino\Components::written( $token, $value ) !== $written[$at] )
			$bad[] = $token['kind']. ' '. $value;
	}

check( 'a length of its own - rem or px, em, ch, vw, vh, 0 - is written for a space and a text with the factor of the brand when it is rem, px, ch, vw or vh, as written when it is em, which follows the size of the text already, and for a length as written; a 0 is written 0px, with its unit, since 0 is no length in a calc() or a min()'. ( $bad === [] ? '' : ' - taken: '. implode( ', ', $bad ) ), $bad === [] );

$refused = [ '0%', '0.99%', '1001%', '1000.01%', '1.234%', '-5%', '5 %', ' 5%', '5% ', "5%\n", '%', '120', '1.2', 'rem', '3 rem', '-1rem', '1pt', '1e3px', '1.2.3rem', '10000rem', '', 'calc( 1px + 2px )', 'var(--page-space-1)', 'min( 1px, 2px )', 'calc( ( 1rem ) * 1.2 )', '1rem; color: red', '1rem }', "1rem\n", 'inherit', 'auto' ];
$bad = [];

foreach( $refused as $value )
	foreach( [ $space, $text, $length ] as $token )
		if( \Nino\Components::validValue( $token, $value ) === true )
			$bad[] = $token['kind']. ' "'. $value. '"';

check( 'a share below 1% or above 1000% or with three decimals, a length with no unit or with a unit that is none, and a calc(), a var() or a min() are no value of a space, a text or a length'. ( $bad === [] ? '' : ' - taken: '. implode( ', ', $bad ) ), $bad === [] );
$signed = tokenOf( 'length', '0em', [ 'signed' => true ] );

check( 'a token of the kind length that says signed takes a fixed length with a minus, -0.02em or -1px, and writes it as it is given - no factor, no calc()',
	array_filter( [ '-0.02em', '-1px', '-.5rem', '-2ch', '-1vw', '-0.05vh', '-0.0001em', '-0.10em' ], static fn( string $value ): bool => \Nino\Components::validValue( $signed, $value ) !== true || \Nino\Components::written( $signed, $value ) !== $value ) === []
	&& array_filter( [ '-0.02em', '-1px' ], static fn( string $value ): bool => \Nino\Components::validValue( tokenOf( 'length', '0em' ), $value ) === true || tokenWritten( tokenOf( 'length', '0em' ), $value ) !== \InvalidArgumentException::class ) === [] );
check( '...with signed it still takes what it takes without it: a share, a length with no minus, 0',
	array_filter( [ '120%', '0.02em', '1px', '0' ], static fn( string $value ): bool => \Nino\Components::validValue( $signed, $value ) !== true ) === []
	&& \Nino\Components::written( $signed, '150%' ) === 'calc( ( 0em ) * 1.5 )' && \Nino\Components::written( $signed, '0' ) === '0px' );
check( '...and no minus on a 0 with no unit, a share, a number, a length with no unit or a unit that is none, a calc() or a var(), a second minus or a plus',
	array_filter( [ '-0', '-0px', '-0em', '-0.0em', '-.0rem', '-00.00vw', '-5%', '-1000%', '-1', '-0.02', '-1pt', '--1px', '-', '- 1px', '-1 px', '+1px', '-1px ', "-1px\n", '-calc( 1px )', '-var(--a)', 'calc( -1px )', '-1e3px', '-10000px', '-1.2.3em' ], static fn( string $value ): bool => \Nino\Components::validValue( $signed, $value ) === true ) === [] );
check( '...signed is a key of a token of the kind length and of no other kind: a space, a text, a number, a time, a choice, a colour and a font with signed take no minus and a group that says it is refused',
	array_filter( [ 'space', 'text' ], static fn( string $kind ): bool => \Nino\Components::validValue( tokenOf( $kind, '1rem', [ 'signed' => true ] ), '-1px' ) === true ) === []
	&& \Nino\Components::validValue( tokenOf( 'number', '1', [ 'min' => -5, 'max' => 5, 'step' => 1, 'signed' => true ] ), '-1px' ) === false
	&& \Nino\Components::validValue( tokenOf( 'time', '1s', [ 'signed' => true ] ), '-1s' ) === false );

$group = static fn( string $kind, array $more = [] ): array|string => \Nino\Components::validateGroup( 'tidy', [ 'label' => 'Tidy', 'tokens' => [ 'one.name' => array_replace( [ 'token' => '--one-name', 'label' => 'Name', 'kind' => $kind ], $more ) ] ], [ 'one' ] );
$extra = [ 'number' => [ 'min' => 1, 'max' => 9, 'step' => 1 ], 'choice' => [ 'options' => [ 'a' => 'A', 'b' => 'B' ] ] ];
$taken = array_filter( \Nino\Components::KINDS, static fn( string $kind ): bool => is_array( $group( $kind, ( $extra[$kind] ?? [] ) + [ 'signed' => true ] ) ) === true );
$kept = $group( 'length', [ 'signed' => true ] );

check( 'validateGroup() takes the key signed for a token of the kind length only, and keeps it'. ( $taken === [ 'length' ] ? '' : ' - taken for: '. implode( ', ', $taken ) ),
	array_values( $taken ) === [ 'length' ] && is_array( $kept ) === true && $kept['tokens']['one.name']['signed'] === true && is_array( $group( 'length' ) ) === true && isset( $group( 'length' )['tokens']['one.name']['signed'] ) === false );
check( '...and only as true: false, 1, "true" and null are refused with a sentence that names the key',
	array_filter( [ false, 1, 'true', null, [] ], static fn( mixed $value ): bool => is_string( $group( 'length', [ 'signed' => $value ] ) ) === false || str_contains( $group( 'length', [ 'signed' => $value ] ), '"signed"' ) === false ) === []
	&& str_contains( (string) $group( 'space', [ 'signed' => true ] ), '"signed" is no key of a token of the kind space' ) );

check( 'a value that is no text is none: a number, null, a list, a bool, an object',
	array_filter( [ 5, 1.5, null, [ '1rem' ], true, new \stdClass() ], static fn( mixed $value ): bool => \Nino\Components::validValue( $space, $value ) === true ) === [] );
check( '...a share of a token that has no default is no value: there is nothing it is a share of; a length of its own is',
	\Nino\Components::validValue( [ 'kind' => 'space' ], '120%' ) === false && \Nino\Components::validValue( [ 'kind' => 'space', 'default' => '' ], '120%' ) === false && \Nino\Components::validValue( [ 'kind' => 'space' ], '2rem' ) === true );
check( 'written() of a value validValue() refuses throws an InvalidArgumentException, for every kind',
	tokenWritten( $space, '0%' ) === \InvalidArgumentException::class && tokenWritten( $space, '1001%' ) === \InvalidArgumentException::class && tokenWritten( $length, 'calc( 1px )' ) === \InvalidArgumentException::class
	&& tokenWritten( tokenOf( 'number', '1', [ 'min' => 1, 'max' => 2, 'step' => 1 ] ), '3' ) === \InvalidArgumentException::class && tokenWritten( tokenOf( 'time' ), '1m' ) === \InvalidArgumentException::class
	&& tokenWritten( tokenOf( 'colour' ), 'red' ) === \InvalidArgumentException::class && tokenWritten( tokenOf( 'font' ), 'code' ) === \InvalidArgumentException::class
	&& tokenWritten( tokenOf( 'choice', 'a', [ 'options' => [ 'a' => 'A', 'b' => 'B' ] ] ), 'c' ) === \InvalidArgumentException::class && tokenWritten( [ 'kind' => 'size' ], '1' ) === \InvalidArgumentException::class && tokenWritten( [], '1' ) === \InvalidArgumentException::class );

echo "\n";
echo "Components::validValue() and written() - number, time, choice, colour and font\n";

$weight = tokenOf( 'number', '700', [ 'min' => 100, 'max' => 900, 'step' => 100 ] );
$leading = tokenOf( 'number', '1.6', [ 'min' => .8, 'max' => 2.4, 'step' => .05 ] );
$tenths = tokenOf( 'number', '1', [ 'min' => .1, 'max' => 3, 'step' => .1 ] );

check( 'a number is a value from min to max, on the grid of step counted from min, and is written as it is given',
	array_filter( [ '100', '500', '900', '700' ], static fn( string $value ): bool => \Nino\Components::validValue( $weight, $value ) !== true || \Nino\Components::written( $weight, $value ) !== $value ) === []
	&& array_filter( [ '0.8', '.8', '1.6', '2.4', '1.15', '2.35', '1.05', '1.60' ], static fn( string $value ): bool => \Nino\Components::validValue( $leading, $value ) !== true || \Nino\Components::written( $leading, $value ) !== $value ) === []
	&& array_filter( [ '0.3', '0.7', '1.9', '2.8', '3' ], static fn( string $value ): bool => \Nino\Components::validValue( $tenths, $value ) !== true ) === [] );
check( '...nothing outside min and max, nothing off the grid - a float that is a millionth off is on it, a hundredth is not - and nothing that is no number',
	array_filter( [ '0', '99', '1000', '650', '701', '-100', '', 'abc', '1e2', '+500', '5 00', '500px', "500\n", '1,5' ], static fn( string $value ): bool => \Nino\Components::validValue( $weight, $value ) === true ) === []
	&& array_filter( [ '0.75', '0.79', '2.45', '1.62', '1.61', '1.601', '3' ], static fn( string $value ): bool => \Nino\Components::validValue( $leading, $value ) === true ) === []
	&& array_filter( [ 500, 1.6, null, true, [ 500 ] ], static fn( mixed $value ): bool => \Nino\Components::validValue( $weight, $value ) === true ) === []
	&& \Nino\Components::validValue( [ 'kind' => 'number' ], '5' ) === false && \Nino\Components::validValue( [ 'kind' => 'number', 'min' => 1, 'max' => 9, 'step' => 0 ], '5' ) === false );
check( 'a time is a number with s or ms, as it is given',
	array_filter( [ '.15s', '0s', '1.5s', '200ms', '0ms', '2s' ], static fn( string $value ): bool => \Nino\Components::validValue( tokenOf( 'time' ), $value ) !== true || \Nino\Components::written( tokenOf( 'time' ), $value ) !== $value ) === []
	&& array_filter( [ '1m', '5', 's', 'ms', '-1s', '1 s', '1s ', '1e2s', 'calc( 1s )', 'var(--page-motion)', '', 1, null ], static fn( mixed $value ): bool => \Nino\Components::validValue( tokenOf( 'time' ), $value ) === true ) === [] );

$choice = tokenOf( 'choice', 'none', [ 'options' => [ 'none' => 'As written', 'uppercase' => 'Capitals', 'small-caps' => 'Small capitals' ] ] );

check( 'a choice is one of the words of its options, as it is given, and no other word, no other spelling of one, no empty text',
	array_filter( [ 'none', 'uppercase', 'small-caps' ], static fn( string $value ): bool => \Nino\Components::validValue( $choice, $value ) !== true || \Nino\Components::written( $choice, $value ) !== $value ) === []
	&& array_filter( [ 'italic', 'Uppercase', 'UPPERCASE', ' none', 'none ', 'small', 'small_caps', '', '0', 'none; color: red', 0, null, [ 'none' ] ], static fn( mixed $value ): bool => \Nino\Components::validValue( $choice, $value ) === true ) === []
	&& \Nino\Components::validValue( [ 'kind' => 'choice' ], 'none' ) === false );

$colours = [ 'ink' => 'var(--brand-ink)', 'ink-quiet' => 'var(--brand-ink-quiet)', 'accent' => 'var(--brand-accent)', 'second' => 'var(--brand-second)', 'line' => 'var(--brand-line)', 'ground' => 'var(--brand-ground)' ];
$fonts = [ 'title' => 'var(--brand-font-title)', 'text' => 'var(--brand-font-text)', 'button' => 'var(--brand-font-button)', 'mono' => 'var(--brand-font-mono)' ];

check( 'a colour is a role of the brand and is written as the custom property of the role; a font is title, text, button or mono and is written as var(--brand-font-<word>)',
	array_filter( array_keys( $colours ), static fn( string $word ): bool => \Nino\Components::validValue( tokenOf( 'colour' ), $word ) !== true || \Nino\Components::written( tokenOf( 'colour' ), $word ) !== $colours[$word] ) === []
	&& array_filter( array_keys( $fonts ), static fn( string $word ): bool => \Nino\Components::validValue( tokenOf( 'font' ), $word ) !== true || \Nino\Components::written( tokenOf( 'font' ), $word ) !== $fonts[$word] ) === [] );
check( '...and nothing else: no colour value, no other role, no other font, no var()',
	array_filter( [ 'red', '#fff', 'rgb( 0 0 0 )', 'base', 'Ink', 'ink ', 'on-accent', 'color-1', 'var(--brand-ink)', '', 'currentcolor' ], static fn( string $value ): bool => \Nino\Components::validValue( tokenOf( 'colour' ), $value ) === true ) === []
	&& array_filter( [ 'code', 'Mono', 'serif', 'system-ui', 'var(--brand-font-title)', 'title ', '', 'font-title' ], static fn( string $value ): bool => \Nino\Components::validValue( tokenOf( 'font' ), $value ) === true ) === [] );
check( 'a kind that is none, or no kind, has no value',
	\Nino\Components::validValue( [ 'kind' => 'size', 'default' => '1rem' ], '1rem' ) === false && \Nino\Components::validValue( [ 'default' => '1rem' ], '1rem' ) === false && \Nino\Components::validValue( [ 'kind' => 5 ], '1rem' ) === false );

// A gradient is none, or a gradient of the page: its value is the word and what is written is none or var(--page-gradient-<n>), and beside it the writing that is readable on it
$gradient = tokenOf( 'gradient', 'none', [ 'token' => '--tidy-gradient' ] );

check( 'a gradient is none, gradient-1 or gradient-2, written as none or var(--page-gradient-<n>), and nothing else: no other word, no value of a gradient, no number, no other spelling',
	array_filter( [ 'none' => 'none', 'gradient-1' => 'var(--page-gradient-1)', 'gradient-2' => 'var(--page-gradient-2)' ], static fn( string $written, string $word ): bool => \Nino\Components::validValue( $gradient, $word ) !== true || \Nino\Components::written( $gradient, $word ) !== $written, ARRAY_FILTER_USE_BOTH ) === []
	&& array_filter( [ 'gradient-3', 'gradient', 'Gradient-1', 'gradient-1 ', 'initial', 'linear-gradient(red, blue)', 'var(--page-gradient-1)', '1', '', "gradient-1\n" ], static fn( string $value ): bool => \Nino\Components::validValue( $gradient, $value ) === true ) === []
	&& array_filter( [ 1, null, true, [ 'none' ] ], static fn( mixed $value ): bool => \Nino\Components::validValue( $gradient, $value ) === true ) === []
	&& tokenWritten( $gradient, 'gradient-3' ) === \InvalidArgumentException::class );
check( '...siblings(): a gradient has the writing on it, --<token>-on, var(--page-gradient-<n>-on) for a gradient and initial for none - a custom property is inherited, so that none that left it out would keep the writing of :root',
	\Nino\Components::siblings( $gradient, 'gradient-1' ) === [ '--tidy-gradient-on' => 'var(--page-gradient-1-on)' ] && \Nino\Components::siblings( $gradient, 'gradient-2' ) === [ '--tidy-gradient-on' => 'var(--page-gradient-2-on)' ]
	&& \Nino\Components::siblings( $gradient, 'none' ) === [ '--tidy-gradient-on' => 'initial' ] );
check( '...and every other kind has none: a space, a text, a length, a number, a time, a choice, a colour and a font give an empty list, and a value that is none throws like written() does',
	\Nino\Components::siblings( tokenOf( 'space' ), '120%' ) === [] && \Nino\Components::siblings( tokenOf( 'text' ), '2rem' ) === [] && \Nino\Components::siblings( tokenOf( 'length' ), '2px' ) === []
	&& \Nino\Components::siblings( tokenOf( 'number', '1', [ 'min' => 1, 'max' => 2, 'step' => 1 ] ), '2' ) === [] && \Nino\Components::siblings( tokenOf( 'time' ), '1s' ) === [] && \Nino\Components::siblings( $choice, 'none' ) === []
	&& \Nino\Components::siblings( tokenOf( 'colour' ), 'ink' ) === [] && \Nino\Components::siblings( tokenOf( 'font' ), 'mono' ) === []
	&& ( static function() use ( $gradient ): string { try { \Nino\Components::siblings( $gradient, 'gradient-3' ); } catch( \InvalidArgumentException ) { return 'thrown'; } return 'silent'; } )() === 'thrown' );
check( 'validateGroup() takes a token of the kind gradient with no key but token, label and kind, and keeps it',
	is_array( $group( 'gradient' ) ) === true && array_keys( $group( 'gradient' )['tokens']['one.name'] ) === [ 'token', 'label', 'kind' ] && is_string( $group( 'gradient', [ 'options' => [ 'a' => 'A', 'b' => 'B' ] ] ) ) === true
	&& is_string( $group( 'gradient', [ 'min' => 0 ] ) ) === true && str_contains( (string) $group( 'nothing' ), 'gradient' ) === true );

echo "\n";
echo "Components::written() - the tokens of a group as the register gives them, and the tokens of the page\n";

$read = \Nino\Features::readComponents( __DIR__. '/fixtures/kit/Kit', 'kit' );
$lever = is_array( $read ) === true ? ( $read['groups']['lever']['tokens'] ?? [] ) : [];

check( 'a token as the register gives it - with the default of the first :root rule of its part - takes a share of that default: lever.space is var(--page-space-2), and 150% of it is calc( ( var(--page-space-2) ) * 1.5 )',
	is_array( $read ) === true && $read['rejected'] === [] && ( $lever['lever.space']['default'] ?? '' ) === 'var(--page-space-2)' && \Nino\Components::validValue( $lever['lever.space'], '150%' ) === true
	&& \Nino\Components::written( $lever['lever.space'], '150%' ) === 'calc( ( var(--page-space-2) ) * 1.5 )' && \Nino\Components::written( $lever['lever.size'], '2rem' ) === 'calc( 2rem * var(--brand-scale-text) )'
	&& \Nino\Components::written( $lever['lever.radius'], '999px' ) === '999px' );

$page = \Nino\Components::PAGE;

check( 'the page has 30 tokens, each with a kind, a label that is a path of the texts of the workbench, and a value; a number has min, max and step, a choice has options, no other has either',
	count( $page ) === 30 && array_filter( $page, static fn( array $token ): bool => in_array( $token['kind'], \Nino\Components::KINDS, true ) === false || is_string( $token['label'] ) === false || \Nino\Components::isPageLabel( $token['label'] ) === false || $token['value'] === '' ) === []
	&& array_keys( array_filter( $page, static fn( array $token ): bool => isset( $token['min'] ) === true ) ) === [ '--page-space-spread', '--page-leading', '--page-weight-title', '--page-weight-text', '--page-gradient-1-angle', '--page-gradient-1-start', '--page-gradient-1-end', '--page-gradient-2-angle', '--page-gradient-2-start', '--page-gradient-2-end' ]
	&& array_keys( array_filter( $page, static fn( array $token ): bool => $token['kind'] === 'number' ) ) === [ '--page-space-spread', '--page-leading', '--page-weight-title', '--page-weight-text', '--page-gradient-1-angle', '--page-gradient-1-start', '--page-gradient-1-end', '--page-gradient-2-angle', '--page-gradient-2-start', '--page-gradient-2-end' ]
	&& array_keys( array_filter( $page, static fn( array $token ): bool => isset( $token['options'] ) === true ) ) === [ '--page-field-fill', '--page-gradient-1', '--page-gradient-2' ] && array_keys( array_filter( $page, static fn( array $token ): bool => $token['kind'] === 'choice' ) ) === [ '--page-field-fill', '--page-gradient-1', '--page-gradient-2' ]
	&& array_keys( $page )[4] === '--page-space-spread' && array_keys( $page )[3] === '--page-space-1' && array_intersect_key( $page, array_flip( [ '--page-space-2', '--page-space-3', '--page-space-4', '--page-space-5', '--page-space-6' ] ) ) === []
	&& $page['--page-space-spread']['min'] === .25 && $page['--page-space-spread']['max'] === 2 && $page['--page-space-spread']['step'] === .05 && $page['--page-space-spread']['value'] === '1'
	&& $page['--page-leading']['min'] === .8 && $page['--page-leading']['max'] === 2.4 && $page['--page-leading']['step'] === .05 && $page['--page-weight-title']['min'] === 100 && $page['--page-weight-text']['max'] === 900 && $page['--page-weight-text']['step'] === 100 );
check( '...the value of a number of the list is a value of its own grid',
	array_filter( $page, static fn( array $token ): bool => $token['kind'] === 'number' && \Nino\Components::validValue( $token, $token['value'] ) !== true ) === [] );
check( 'the four tokens of the fields follow --page-line: field-radius, field-line, field-height and field-fill, a choice among ground, tint, ink and none that is ground, with the path of a label for each word; the value of a choice is one of its words, and a word outside them is no value',
	array_slice( array_keys( $page ), 14, 6 ) === [ '--page-radius', '--page-line', '--page-field-radius', '--page-field-line', '--page-field-height', '--page-field-fill' ]
	&& $page['--page-field-radius']['value'] === 'var(--page-radius)' && $page['--page-field-line']['value'] === 'var(--page-line)' && $page['--page-field-height']['value'] === '2.75rem'
	&& array_keys( $page['--page-field-fill']['options'] ) === [ 'ground', 'tint', 'ink', 'none' ] && $page['--page-field-fill']['value'] === 'ground'
	&& array_filter( $page['--page-field-fill']['options'], static fn( mixed $label ): bool => is_string( $label ) === false || \Nino\Components::isPageLabel( $label ) === false ) === []
	&& \Nino\Components::validValue( $page['--page-field-fill'], 'tint' ) === true && \Nino\Components::validValue( $page['--page-field-fill'], 'line' ) === false
	&& \Nino\Components::written( $page['--page-field-fill'], 'ink' ) === 'ink' && \Nino\Components::validValue( $page['--page-field-radius'], '2rem' ) === true && \Nino\Components::written( $page['--page-field-radius'], '150%' ) === 'calc( ( var(--page-radius) ) * 1.5 )' );

$text = [ 'de_DE' => (array) include __DIR__. '/../_admin/text/de_DE.php', 'en_US' => (array) include __DIR__. '/../_admin/text/en_US.php' ];
$paths = [];

foreach( $page as $token ) {
	$paths[] = $token['label'];

	foreach( $token['options'] ?? [] as $path )
		$paths[] = $path;
}

check( 'every label of a token of the page and of its options is a text of the workbench, in de_DE and en_US, not empty and different in the two languages',
	count( $paths ) > 30 && array_filter( $paths, static fn( mixed $path ): bool => is_string( $path ) === false || in_array( '', [ trim( (string) ( $text['de_DE']['[['. $path. ']]'] ?? '' ) ), trim( (string) ( $text['en_US']['[['. $path. ']]'] ?? '' ) ) ], true )
		|| $text['de_DE']['[['. $path. ']]'] === $text['en_US']['[['. $path. ']]'] ) === []
	&& count( array_unique( array_filter( $paths, static fn( mixed $path ): bool => is_string( $path ) === true && str_starts_with( $path, \Nino\Components::PAGE_TEXT ) ) ) ) === count( array_filter( $paths, static fn( mixed $path ): bool => is_string( $path ) === true && str_starts_with( $path, \Nino\Components::PAGE_TEXT ) ) ) );
check( '...a path is read from the file of the kernel in the language asked for, else in en_US, and a path with no text there is no word: \'\', never the path',
	\Nino\Components::pageLabel( $page['--page-leading']['label'], 'de_DE' ) === $text['de_DE']['[['. $page['--page-leading']['label']. ']]']
	&& \Nino\Components::pageLabel( $page['--page-leading']['label'], 'en_US' ) === $text['en_US']['[['. $page['--page-leading']['label']. ']]']
	&& \Nino\Components::pageLabel( $page['--page-leading']['label'], 'xx_XX' ) === $text['en_US']['[['. $page['--page-leading']['label']. ']]']
	&& \Nino\Components::pageLabel( $page['--page-leading']['label'], '../text/de_DE' ) === $text['en_US']['[['. $page['--page-leading']['label']. ']]']
	&& \Nino\Components::pageLabel( \Nino\Components::PAGE_TEXT. 'no-such-word', 'de_DE' ) === '' && \Nino\Components::pageLabel( \Nino\Components::PAGE_TEXT. 'no-such-word', 'xx_XX' ) === ''
	&& \Nino\Components::pageLabel( $page['--page-gradient-1']['options']['none'], 'de_DE' ) === $text['de_DE']['[['. $page['--page-gradient-1']['options']['none']. ']]'] );
check( '...\\Nino\\Features::localized() reads a string that starts with exactly that path (and the two words of a switch) as such a path, and leaves every other string and every map as it is',
	\Nino\Features::localized( $page['--page-radius']['label'], 'de_DE' ) === $text['de_DE']['[['. $page['--page-radius']['label']. ']]']
	&& \Nino\Features::localized( $page['--page-radius']['label'], 'xx_XX' ) === $text['en_US']['[['. $page['--page-radius']['label']. ']]']
	&& \Nino\Features::localized( \Nino\Components::PAGE_TEXT. 'no-such-word', 'de_DE' ) === ''
	&& \Nino\Features::localized( $page['--page-gradient-2']['options']['initial'], 'de_DE' ) !== $page['--page-gradient-2']['options']['initial']
	&& \Nino\Features::localized( '/_admin/common/pages/radius', 'de_DE' ) === '/_admin/common/pages/radius' && \Nino\Features::localized( rtrim( \Nino\Components::PAGE_TEXT, '/' ), 'de_DE' ) === '/_admin/common/page'
	&& \Nino\Features::localized( '/_admin/common/label/on/x', 'de_DE' ) === '/_admin/common/label/on/x' && \Nino\Features::localized( ' '. $page['--page-radius']['label'], 'de_DE' ) === ' '. $page['--page-radius']['label']
	&& \Nino\Features::localized( 'A label', 'de_DE' ) === 'A label' && \Nino\Features::localized( [ 'de_DE' => 'Ein Wort', 'en_US' => 'A word' ], 'en_US' ) === 'A word' );

check( 'a share of a space or a text of the page has the factor of the brand once: calc( ( <value> ) * <N / 100> * var(--brand-scale-space or text) )',
	\Nino\Components::written( $page['--page-space-1'], '150%' ) === 'calc( ( .25rem ) * 1.5 * var(--brand-scale-space) )'
	&& \Nino\Components::written( $page['--page-space-1'], '100%' ) === 'calc( ( .25rem ) * 1 * var(--brand-scale-space) )'
	&& \Nino\Components::written( $page['--page-text-6'], '110%' ) === 'calc( ( clamp( 2rem, 1.3rem + 3.2vw, 3.5rem ) ) * 1.1 * var(--brand-scale-text) )'
	&& \Nino\Components::written( $page['--page-text-1'], '12.5%' ) === 'calc( ( .875rem ) * 0.125 * var(--brand-scale-text) )' );
check( '...a fixed rem, px, ch, vw or vh of a space or a text of the page has it once as well, and em has none, a 0 is 0px',
	\Nino\Components::written( $page['--page-space-1'], '3rem' ) === 'calc( 3rem * var(--brand-scale-space) )' && \Nino\Components::written( $page['--page-text-2'], '999px' ) === 'calc( 999px * var(--brand-scale-text) )'
	&& \Nino\Components::written( $page['--page-space-1'], '0' ) === '0px' && \Nino\Components::written( $page['--page-text-2'], '2em' ) === '2em'
	&& \Nino\Components::written( $page['--page-space-1'], '4vw' ) === 'calc( 4vw * var(--brand-scale-space) )' && \Nino\Components::written( $page['--page-text-2'], '70ch' ) === 'calc( 70ch * var(--brand-scale-text) )'
	&& \Nino\Components::written( $page['--page-gutter'], '10vh' ) === 'calc( 10vh * var(--brand-scale-space) )' );
check( '...the gutter and the scroll pad read --page-space-3, which has the factor in it through space 1: a share of them is a share of that, and a length of their own gets it once',
	\Nino\Components::written( $page['--page-gutter'], '150%' ) === 'calc( ( var(--page-space-3) ) * 1.5 )' && \Nino\Components::written( $page['--page-scroll-pad'], '120%' ) === 'calc( ( calc( 3rem + 2 * var(--page-space-3) ) ) * 1.2 )'
	&& \Nino\Components::written( $page['--page-gutter'], '2rem' ) === 'calc( 2rem * var(--brand-scale-space) )' && \Nino\Components::written( $page['--page-scroll-pad'], '6rem' ) === 'calc( 6rem * var(--brand-scale-space) )' );

$bad = [];

foreach( $page as $name => $token )
	if( in_array( $token['kind'], [ 'space', 'text' ], true ) === true )
		foreach( [ '100%', '37.5%', '3rem', '12px', '4vw', '50vh', '60ch' ] as $value ) {

			$written = \Nino\Components::written( $token, $value );

			// The factor of the brand is in what is written once - on its own, or through the value of the token when that reads a space or a text of the page - never twice
			$count = preg_match_all( '/--brand-scale-/', $written ) + ( preg_match( '/var\(--page-(?:space|text)-\d\)/', $written ) === 1 ? 1 : 0 );

			if( $count !== 1 )
				$bad[] = $name. ' '. $value. ' -> '. $written;
		}

check( 'for every space and text of the page, what is written for a share or a fixed length has the factor of the brand once'. ( $bad === [] ? '' : ' - taken: '. implode( '; ', $bad ) ), $bad === [] );
check( 'a length of the page has none: a share of the radius is calc( ( .375rem ) * 2 ), 999px and 90ch are as written, the size of the page is a share of 100%',
	\Nino\Components::written( $page['--page-radius'], '200%' ) === 'calc( ( .375rem ) * 2 )' && \Nino\Components::written( $page['--page-radius'], '999px' ) === '999px' && \Nino\Components::written( $page['--page-width'], '90ch' ) === '90ch'
	&& \Nino\Components::written( $page['--page-size'], '112.5%' ) === 'calc( ( 100% ) * 1.125 )' && \Nino\Components::written( $page['--page-line'], '2px' ) === '2px' );
check( 'the other kinds of the page are written as the kinds of a group are: a time, a number',
	\Nino\Components::written( $page['--page-motion'], '200ms' ) === '200ms' && \Nino\Components::validValue( $page['--page-motion'], '1m' ) === false
	&& \Nino\Components::written( $page['--page-weight-title'], '600' ) === '600' && \Nino\Components::validValue( $page['--page-weight-title'], '650' ) === false && \Nino\Components::validValue( $page['--page-leading'], '2.45' ) === false );
check( 'the multiplier of the spaces is a number on the grid of .05 from .25 to 2, written as it is given with no factor of the brand: 1, 1.5, .5, 0.25 and 2 are values, .2, 2.05, 1.27, 0, -1 and a text are not',
	array_filter( [ '1', '1.5', '.5', '0.25', '2', '1.05' ], static fn( string $value ): bool => \Nino\Components::validValue( $page['--page-space-spread'], $value ) !== true ) === []
	&& array_filter( [ '.2', '2.05', '1.27', '0', '-1', '3', 'wide', '1.5rem', '150%' ], static fn( string $value ): bool => \Nino\Components::validValue( $page['--page-space-spread'], $value ) !== false ) === []
	&& \Nino\Components::written( $page['--page-space-spread'], '1.5' ) === '1.5' && \Nino\Components::written( $page['--page-space-spread'], '.5' ) === '.5' && \Nino\Components::written( $page['--page-space-spread'], '2' ) === '2' );

echo "\n";

// --- B. The list and Nino.css ---------------------------------------------------------------------------

echo "Components::PAGE and the first :root rule of Nino.css\n";

$css = (string) file_get_contents( __DIR__. '/../_nino/Nino.css' );
$root = \Nino\Components::rootRule( $css, '@layer nino.reset' );

check( 'Nino.css has a first :root rule in the layer nino.reset, with custom properties in it', is_array( $root ) === true && count( $root ) > 22 && isset( $root['--brand-scale-space'] ) === true );

$root = (array) $root;
$missing = [];
$differing = [];

foreach( \Nino\Components::PAGE as $name => $token ) {

	// Space 1 and the six texts are written with the factor of the brand of their kind; the others - the gutter and the scroll pad, which read a space that has it - as they are
	$expected = preg_match( '/^--page-(?:(space)-1|(text)-\d)$/D', $name, $kind ) === 1 ? 'calc( '. $token['value']. ' * var(--brand-scale-'. ( $kind[1] !== '' ? $kind[1] : $kind[2] ). ') )' : $token['value'];

	// An entry whose custom property is not its key says 'token': the switch of a gradient is read at --page-gradient-<n>-off, and its key is the gradient that Nino.css works out
	$property = $token['token'] ?? $name;

	if( isset( $root[$property] ) === false )
		$missing[] = $property;
	elseif( $root[$property] !== $expected )
		$differing[] = $property. ': "'. $root[$property]. '" is not "'. $expected. '"';
}

check( 'every token of the list is in the first :root rule of Nino.css'. ( $missing === [] ? '' : ' - missing: '. implode( ', ', $missing ) ), $missing === [] );
check( '...with the value the list gives it - the factor of the brand put on a space and a text'. ( $differing === [] ? '' : ' - '. implode( '; ', $differing ) ), $differing === [] );

// Space 2 to 6 are no tokens: the rule works each out of space 1 and the multiplier, with the ratio 2 : 4 : 6 : 10 : 16 - the factor of the brand sits in space 1 alone
$ratios = [ 2 => 1, 3 => 3, 4 => 5, 5 => 9, 6 => 15 ];
$spaces = [];

foreach( $ratios as $step => $more )
	if( ( $root['--page-space-'. $step] ?? '' ) !== 'calc( var(--page-space-1) * ( 1 + '. $more. ' * var(--page-space-spread) ) )' )
		$spaces[] = '--page-space-'. $step. ': "'. ( $root['--page-space-'. $step] ?? 'missing' ). '"';

check( 'space 2 to 6 are in the rule with the formula calc( var(--page-space-1) * ( 1 + <ratio - 1> * var(--page-space-spread) ) ), the ratio - 1 being 1, 3, 5, 9 and 15, and none of them is a token of the list'. ( $spaces === [] ? '' : ' - '. implode( '; ', $spaces ) ),
	$spaces === [] && array_intersect_key( \Nino\Components::PAGE, array_flip( array_map( static fn( int $step ): string => '--page-space-'. $step, array_keys( $ratios ) ) ) ) === []
	&& preg_match_all( '/--brand-scale-space/', implode( ' ', array_intersect_key( $root, array_flip( array_map( static fn( int $step ): string => '--page-space-'. $step, array_keys( $ratios ) ) ) ) ) ) === 0 );
check( 'space 1 has the factor of the brand once, and the rule has the multiplier at 1', preg_match( '/^calc\( [\d.]+rem \* var\(--brand-scale-space\) \)$/', $root['--page-space-1'] ?? '' ) === 1 && ( $root['--page-space-spread'] ?? '' ) === '1' );

$known = array_merge( array_keys( \Nino\Components::PAGE ), array_filter( array_column( \Nino\Components::PAGE, 'token' ) ) );
$unknown = array_values( array_filter( array_keys( $root ), static fn( string $name ): bool => str_starts_with( $name, '--page-' ) === true && in_array( $name, $known, true ) === false && preg_match( '/^--page-(?:space-[2-6]|gradient-[12]-on)$/D', $name ) !== 1 ) );
// The writing on a gradient of the page is no token of the list either: Nino.css sets it to the writing of the brand, the switch of the gradient sets it beside itself (siblings())
$gradientInk = [];

foreach( [ 1, 2 ] as $number )
	if( ( $root['--page-gradient-'. $number. '-on'] ?? '' ) !== 'var(--brand-on-gradient-'. $number. ')' || isset( \Nino\Components::PAGE['--page-gradient-'. $number. '-on'] ) === true )
		$gradientInk[] = '--page-gradient-'. $number. '-on: "'. ( $root['--page-gradient-'. $number. '-on'] ?? 'missing' ). '"';

check( 'the writing on each gradient of the page is --page-gradient-<n>-on in the rule, var(--brand-on-gradient-<n>), and no token of the list'. ( $gradientInk === [] ? '' : ' - '. implode( '; ', $gradientInk ) ), $gradientInk === [] );

check( 'every token of the page in that rule is in the list - by its key, or by its token where the entry says one - but space 2 to 6'. ( $unknown === [] ? '' : ' - not in it: '. implode( ', ', $unknown ) ), $unknown === [] );
// The gradients of the page: the shape is three numbers each, the value is worked out of them and the colours of the brand, a no of the brand before a no of the page, and the entry of the list that
// has the key of the value is the switch, which sets the no of the page
$gradientShape = [];
$gradientValues = [];

foreach( [ 1, 2 ] as $number ) {

	foreach( [ 'angle' => '135', 'start' => '0', 'end' => '100' ] as $part => $value )
		if( ( $root['--page-gradient-'. $number. '-'. $part] ?? '' ) !== $value )
			$gradientShape[] = '--page-gradient-'. $number. '-'. $part. ': "'. ( $root['--page-gradient-'. $number. '-'. $part] ?? 'missing' ). '"';

	$formula = 'var(--brand-gradient-'. $number. '-off, var(--page-gradient-'. $number. '-off, linear-gradient( calc( var(--page-gradient-'. $number. '-angle) * 1deg ), var(--brand-gradient-'. $number. '-from) calc( var(--page-gradient-'. $number. '-start) * 1% ), var(--brand-gradient-'. $number. '-to) calc( var(--page-gradient-'. $number. '-end) * 1% ) )))';

	if( ( $root['--page-gradient-'. $number] ?? '' ) !== $formula )
		$gradientValues[] = '--page-gradient-'. $number. ': "'. ( $root['--page-gradient-'. $number] ?? 'missing' ). '"';
}

$gradientEntries = array_intersect_key( \Nino\Components::PAGE, array_flip( [ '--page-gradient-1', '--page-gradient-2', '--page-gradient-1-angle', '--page-gradient-1-start', '--page-gradient-1-end', '--page-gradient-2-angle', '--page-gradient-2-start', '--page-gradient-2-end' ] ) );
$gradientKinds = array_map( static fn( array $token ): string => $token['kind']. ' '. ( $token['token'] ?? '' ). ' '. $token['value'], $gradientEntries );

check( 'the gradients of the page: angle 135, start 0 and end 100 without a unit, in the rule, and in the list as numbers of 0 to 360 and 0 to 100 by 1 and as the switch of each gradient, a choice of initial and none that sets --page-gradient-<n>-off'. ( $gradientShape === [] ? '' : ' - '. implode( '; ', $gradientShape ) ),
	$gradientShape === [] && array_values( $gradientKinds ) === [ 'choice --page-gradient-1-off initial', 'number  135', 'number  0', 'number  100', 'choice --page-gradient-2-off initial', 'number  135', 'number  0', 'number  100' ]
	&& array_keys( $gradientEntries['--page-gradient-1']['options'] ) === [ 'initial', 'none' ] && array_keys( $gradientEntries['--page-gradient-2']['options'] ) === [ 'initial', 'none' ]
	&& $gradientEntries['--page-gradient-1-angle']['min'] === 0 && $gradientEntries['--page-gradient-1-angle']['max'] === 360 && $gradientEntries['--page-gradient-2-end']['max'] === 100 && $gradientEntries['--page-gradient-2-start']['step'] === 1 );
check( 'each gradient of the page is the linear gradient of the shape (the unit in the value) and the colours of the brand, behind the no of the brand and the no of the page: the page says initial, which leaves the fallback, the brand sets no no'. ( $gradientValues === [] ? '' : ' - '. implode( '; ', $gradientValues ) ),
	$gradientValues === [] && array_intersect_key( $root, array_flip( [ '--brand-gradient-1-off', '--brand-gradient-2-off' ] ) ) === [] && ( $root['--page-gradient-1-off'] ?? '' ) === 'initial' && ( $root['--page-gradient-2-off'] ?? '' ) === 'initial' );
check( 'a switch of the gradients of the page takes initial and none, and a theme can set none: the word is written as it is, and no other word, nor the gradient itself, is a value',
	array_filter( [ '--page-gradient-1', '--page-gradient-2' ], static fn( string $key ): bool => \Nino\Components::validValue( $gradientEntries[$key], 'initial' ) !== true || \Nino\Components::validValue( $gradientEntries[$key], 'none' ) !== true
		|| \Nino\Components::written( $gradientEntries[$key], 'none' ) !== 'none' || \Nino\Components::written( $gradientEntries[$key], 'initial' ) !== 'initial' || \Nino\Components::validValue( $gradientEntries[$key], 'inherit' ) !== false
		|| \Nino\Components::validValue( $gradientEntries[$key], 'linear-gradient(red, blue)' ) !== false || \Nino\Components::siblings( $gradientEntries[$key], 'none' ) !== [ '--page-gradient-'. $key[-1]. '-on' => 'initial' ] || \Nino\Components::siblings( $gradientEntries[$key], 'initial' ) !== [ '--page-gradient-'. $key[-1]. '-on' => 'var(--brand-on-gradient-'. $key[-1]. ')' ] ) === []
	&& \Nino\Components::validValue( $gradientEntries['--page-gradient-1-angle'], '90' ) === true && \Nino\Components::validValue( $gradientEntries['--page-gradient-1-angle'], '361' ) === false
	&& \Nino\Components::validValue( $gradientEntries['--page-gradient-1-angle'], '90deg' ) === false && \Nino\Components::validValue( $gradientEntries['--page-gradient-1-start'], '0' ) === true
	&& \Nino\Components::validValue( $gradientEntries['--page-gradient-1-end'], '101' ) === false && \Nino\Components::written( $gradientEntries['--page-gradient-2-end'], '60' ) === '60' );
check( '...what the rules of Nino.css set outside of it, --page-bleed and --page-motion under reduced motion, are no tokens of the list', isset( \Nino\Components::PAGE['--page-bleed'] ) === false && isset( $root['--page-bleed'] ) === false );

// --- C. The names of the kernel and the tokens of a feature -------------------------------------------

echo "\nComponents::PAGE_NAMES - the custom properties --page-* that Nino.css declares\n";

// Every custom property --page-* the file sets, in any rule and any layer, comments left out: what a feature's --page-<key>-<name> may not be
$declared = [];

if( preg_match_all( '/(?:^|[;{\s])(--page-[a-z0-9-]+)\s*:/', (string) preg_replace( '~/\*.*?\*/~s', '', $css ), $found ) > 0 )
	$declared = array_values( array_unique( $found[1] ) );

$listed = \Nino\Components::PAGE_NAMES;
sort( $declared );

check( 'the list of names the kernel has holds every custom property --page-* that Nino.css declares, and nothing that it does not'
	. ( array_diff( $declared, $listed ) === [] ? '' : ' - missing: '. implode( ', ', array_diff( $declared, $listed ) ) ). ( array_diff( $listed, $declared ) === [] ? '' : ' - not in the file: '. implode( ', ', array_diff( $listed, $declared ) ) ),
	array_diff( $declared, $listed ) === [] && array_diff( $listed, $declared ) === [] && count( array_unique( $listed ) ) === count( $listed ) && count( $declared ) > count( \Nino\Components::PAGE ) );
check( '...and the keys of the list of the page and the properties its entries set are among them',
	array_diff( array_merge( array_keys( \Nino\Components::PAGE ), array_filter( array_column( \Nino\Components::PAGE, 'token' ) ) ), $listed ) === [] );
check( 'a feature may name tokens of the kinds that need no ground: none of colour, font and gradient, and every other kind of a token is among them',
	array_diff( \Nino\Components::PAGE_KINDS, \Nino\Components::KINDS ) === [] && array_values( array_diff( \Nino\Components::KINDS, \Nino\Components::PAGE_KINDS ) ) === [ 'colour', 'font', 'gradient' ] );

ninoDone( $app );
