<?php
declare(strict_types=1);

/**
 *	Nino								A compact filesystembased php framework
 *	admin-guide-smoke.php	The workbench interface (docs/admin-ui.md) held by structure and by nothing
 *											it says - no word is compared, no sentence of the chapter and no value or
 *											declaration of a stylesheet. It reads the sources of _admin and holds the
 *											rules of the chapter that structure can hold: the scales of the design
 *											system are declared; every --nino-admin-* and --editor-* token that a
 *											stylesheet or a script of the workbench reads is declared; every
 *											nino-admin-* class that a script of the workbench names has a rule in
 *											style.css; the stylesheets write type, weight and space only through the
 *											tokens, apart from a short list of named places; the words of a danger
 *											button, of the head of a table and of a hint of the tree hold their contrast
 *											in every scheme, in the colours the rules themselves name; a target is sized
 *											by a token of the controls that is 24 px or more; the panels, the wizard and
 *											the pages beside the workbench draw with the blocks and with no control,
 *											question or bar of their own; what the chapter names of a block - an option,
 *											a kind of cell, an icon - is what the block has; and the chapter is linked
 *											from the guide and the panel recipe and its own links land.
 *											What a rule looks like - which colour, which size, which wording - is the
 *											stylesheet's, the text files' and the chapter's to say, and a change to it
 *											is no change to this suite. A rule of the chapter that structure can hold is
 *											added here by the change that brings the block it needs.
 *											Reads the checkout and writes nothing.
 *
 *	Usage: php tests/admin-guide-smoke.php
 */

require __DIR__. '/harness.php';

$root = dirname( __DIR__ );

echo "Workbench interface: $root\n\n";

/*	The files of a directory tree with one of the extensions, as paths relative to the root	*/
$files = static function( string $base, array $extensions ) use ( $root ): array {

	$found = [];

	foreach( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root. '/'. $base, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
		if( $file->isFile() === true && in_array( $file->getExtension(), $extensions, true ) === true )
			$found[] = substr( $file->getPathname(), strlen( $root ) + 1 );
	}

	sort( $found );

	return $found;
};

$read = static function( string $relative ) use ( $root ): string {
	return (string) file_get_contents( $root. '/'. $relative );
};

/*	A stylesheet or a script without its comments	*/
$bare = static function( string $source ): string {
	return (string) preg_replace( '~/\*.*?\*/~s', '', $source );
};

$style		= $bare( $read( '_admin/assets/style.css' ) );
$sheets		= $files( '_admin/assets', [ 'css' ] );
$scripts	= $files( '_admin', [ 'js' ] );

check( 'the stylesheets and scripts of the workbench are found', in_array( '_admin/assets/style.css', $sheets, true ) === true && count( $scripts ) > 20 );

// --- the scales are declared ---------------------------------------------------------------------

/*	The custom properties the design system declares: every name that stands before a colon in style.css	*/
preg_match_all( '/(?<![\w-])(--[a-z][a-z0-9-]*)\s*:/', $style, $declared );
$declared = array_flip( $declared[1] );

$scales = [];

foreach( [ 'xs', 'sm', 'md', 'lg', 'xl', '2xl' ] as $step )
	$scales[] = '--nino-admin-text-'. $step;

foreach( [ 'normal', 'medium', 'strong', 'heavy' ] as $step )
	$scales[] = '--nino-admin-weight-'. $step;

foreach( range( 1, 8 ) as $step )
	$scales[] = '--nino-admin-space-'. $step;

$scales = array_merge( $scales, [ '--nino-admin-space-legend', '--nino-admin-control-height', '--nino-admin-control-small', '--nino-admin-control-icon', '--nino-admin-control-icon-small', '--nino-admin-row-height', '--nino-admin-row-dense', '--nino-admin-row-compact', '--nino-admin-radius-pill' ] );

$missing = array_values( array_filter( $scales, static fn( string $name ): bool => isset( $declared[$name] ) === false ) );

check( 'the scales are declared: six steps of type, four of weight, eight of space and the room of a legend, the heights of a control and of a row, and the pill radius'. ( $missing === [] ? '' : ' - not '. implode( ', ', $missing ) ), $missing === [] );

// --- a token that is read is declared --------------------------------------------------------------

/*	What a script sets by hand on an element is declared where it is set	*/
$set = [];

foreach( $scripts as $script ) {
	preg_match_all( '/setProperty\(\s*[\'"](--[a-z][a-z0-9-]*)[\'"]/', $read( $script ), $names );
	foreach( $names[1] as $name )
		$set[$name] = true;
}

$undeclared = [];
$reads			= 0;

foreach( array_merge( $sheets, $scripts ) as $file ) {

	preg_match_all( '/var\(\s*(--(?:nino-admin|editor)-[a-z0-9-]+)/', $bare( $read( $file ) ), $names );

	foreach( $names[1] as $name ) {
		$reads++;

		if( isset( $declared[$name] ) === false && isset( $set[$name] ) === false )
			$undeclared[$name] = $file;
	}
}

check( 'the workbench reads tokens, and every --nino-admin-* and --editor-* token it reads is declared in style.css or set by a script'. ( $undeclared === [] ? '' : ' - not '. implode( ', ', array_keys( $undeclared ) ) ), $reads > 200 && $undeclared === [] );

// --- a class that a script names has a rule ---------------------------------------------------------

preg_match_all( '/\.(nino-admin-[a-z0-9_-]+)/', $style, $ruled );
$ruled = array_flip( $ruled[1] );

/*	Classes that only mark a part for a script and for the suites that look for it, and carry no style: the one place such a name is
	allowed without a rule. A name is added here when it marks a part and nothing about it is to look different	*/
$hooks = [
	'nino-admin-tile--',						// the tile of a panel: the name of the panel after it, for the Dashboard's script and its suite
	'nino-admin-meter-label',				// the label of a meter in the Dashboard
	'nino-admin-elementlist-add',		// the add button of an element list, found by its suite
	'nino-admin-table-wrap',				// a mount that holds a table(), so that it is destroyed once
	'nino-admin-split-title',				// the title of the preview in the bar of a split()
	'nino-admin-split-port',				// the frame of a preview; only its --scaled state has a rule
	'nino-admin-color-mark',				// the mark of a colour field, found by its suite
];

$classless = [];
$named		 = 0;

foreach( $scripts as $script ) {

	// A class is named where a script sets one: className, classList, the second argument of el(), a class attribute of a markup
	preg_match_all( '/(?:className\s*[=:]|classList\.\w+\(|\bel\(\s*[\'"][a-z0-9]+[\'"]\s*,|\bclass=\\?["\'])\s*([\'"])(.*?)\1/', $bare( $read( $script ) ), $literals );

	preg_match_all( '/(?<![\w.-])(nino-admin-[a-z0-9_-]+)/', implode( ' ', $literals[2] ), $names );

	foreach( array_unique( $names[1] ) as $name ) {
		$named++;

		// A name that ends on a hyphen is the beginning of one that is put together: some class begins with it
		$found = isset( $ruled[$name] ) === true
			|| ( str_ends_with( $name, '-' ) === true && array_filter( array_keys( $ruled ), static fn( string $class ): bool => str_starts_with( $class, $name ) ) !== [] );

		if( $found === false && in_array( $name, $hooks, true ) === false )
			$classless[$name] = $script;
	}
}

check( 'the scripts of the workbench name classes, and every nino-admin-* class they name has a rule in style.css'. ( $classless === [] ? '' : ' - not '. implode( ', ', array_keys( $classless ) ) ), $named > 50 && $classless === [] );

// --- style.css names type, weight and space through the tokens ---------------------------------------

/*	What a stylesheet writes for type, weight and space that is no token: the declarations that are no custom property - [ selector, property,
	value ] in the order they stand, a rule inside a media query by its own selector - read for font-size, font, font-weight and the properties of
	space, apart from the named exceptions, each [ selector, property ] at the place it stands. Answers [ sizes of type read, declarations
	of space read, what is stray ]	*/
$strays = static function( string $css, array $exceptions ): array {

	$declarations = [];

	preg_match_all( '/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER );

	foreach( $rules as $rule ) {
		foreach( explode( ';', $rule[2] ) as $declaration ) {

			$parts = explode( ':', $declaration, 2 );

			if( count( $parts ) === 2 && str_starts_with( trim( $parts[0] ), '--' ) === false )
				$declarations[] = [ trim( (string) preg_replace( '/\s+/', ' ', $rule[1] ) ), trim( $parts[0] ), trim( (string) preg_replace( '/\s+/', ' ', $parts[1] ) ) ];
		}
	}

	$stray = [];
	$typed = 0;
	$spaced = 0;

	foreach( $declarations as [ $selector, $property, $value ] ) {

		$named = in_array( [ $selector, $property ], $exceptions, true );

		if( $property === 'font-size' ) {
			$typed++;

			if( preg_match( '/^(var\(--nino-admin-text-(xs|sm|md|lg|xl|2xl)\)|inherit|0)$/', $value ) !== 1 && $named === false )
				$stray[] = "$selector: font-size: $value";
		}

		if( $property === 'font' && preg_match( '/^(var\(--nino-admin-text-(xs|sm|md|lg|xl|2xl)\)|inherit)(\/|$)/', $value ) !== 1 )
			$stray[] = "$selector: font: $value";

		if( $property === 'font-weight' && preg_match( '/^(var\(--nino-admin-weight-(normal|medium|strong|heavy)\)|inherit)$/', $value ) !== 1 )
			$stray[] = "$selector: font-weight: $value";

		if( preg_match( '/^(gap|row-gap|column-gap|(margin|padding)(-[a-z]+)*)$/', $property ) === 1 ) {
			$spaced++;

			if( $named === true )
				continue;

			// What is left of a value without its tokens: a length of a rem that is a step or more, or of more than 4px, is a space written by hand
			$rest = (string) preg_replace( '/var\(--[a-z0-9-]+\)/', '', $value );

			preg_match_all( '/(\d*\.?\d+)(rem|px)/', $rest, $lengths, PREG_SET_ORDER );

			foreach( $lengths as $length ) {
				if( ( $length[2] === 'rem' && (float) $length[1] >= .125 ) || ( $length[2] === 'px' && (float) $length[1] > 4 ) ) {
					$stray[] = "$selector: $property: $value";
					break;
				}
			}
		}
	}

	return [ $typed, $spaced, $stray ];
};

/*	The named exceptions of the scale, by the place they stand - selector and property; what the value is there is the stylesheet's to say. Each is
	written at its place with a comment that says why, and a value that stands anywhere else is not one	*/
$exceptions = [
	[ 'html', 'font-size' ],																																						// the root size, which the steps count from
	[ 'body', 'font-size' ],
	[ ':where(.nino-admin) .nino-admin-tile-value', 'font-size' ],																			// a date of ten characters wraps at 390px one step higher
	[ ':where(.nino-admin) .nino-admin-manual code', 'font-size' ],																			// code inside a text follows the text
	[ ':where(.nino-admin) .nino-admin-richtext-content code', 'font-size' ],
	[ ':where(.nino-admin) .nino-admin-checkbox-fieldset', 'font-size' ],
	[ ':where(.nino-admin) :is(.nino-admin-dialog--form, .nino-admin-dialog--wide, .nino-admin-dialog--large) .nino-admin-dialog-fields > .nino-admin-field-error', 'margin-left' ],	// the label column of a dialog's form
	[ '.nino-admin-auth', 'margin' ],																																		// the top of the login card
	[ '#admin-page-wrap #admin-localepicker, #form-login #admin-localepicker', 'padding' ],							// the room of the chevron in the login's language select
];

[ $typed, $spaced, $stray ] = $strays( $style, $exceptions );

check( 'style.css has sizes of type and declarations of space to read', $typed > 80 && $spaced > 250 );
check( 'style.css writes type, weight and space only through the tokens, apart from the named exceptions'. ( $stray === [] ? '' : ' - '. implode( '; ', array_slice( $stray, 0, 8 ) ) ), $stray === [] );

// --- the word of a danger button holds 4.5 : 1 --------------------------------------------------------

/*	The custom properties of the block that begins at the selector, as name => value	*/
$block = static function( string $selector ) use ( $style ): array {

	$at = strpos( $style, $selector );

	if( $at === false )
		return [];

	$open	= (int) strpos( $style, '{', $at );
	$body	= substr( $style, $open + 1, (int) strpos( $style, '}', $open ) - $open - 1 );

	preg_match_all( '/(--[a-z0-9-]+)\s*:\s*([^;]+);/', $body, $pairs, PREG_SET_ORDER );

	$map = [];

	foreach( $pairs as $pair )
		$map[$pair[1]] = trim( $pair[2] );

	return $map;
};

/*	A colour of a token as [ r, g, b, a ], a token that points at another one followed through the schemes' blocks	*/
$colour = static function( string $value, array $schemes ) use ( &$colour ): ?array {

	if( preg_match( '/^var\((--[a-z0-9-]+)\)$/', $value, $pointer ) === 1 ) {
		foreach( $schemes as $map ) {
			if( isset( $map[$pointer[1]] ) === true )
				return $colour( $map[$pointer[1]], $schemes );
		}

		return null;
	}

	if( preg_match( '/^#([0-9a-f])([0-9a-f])([0-9a-f])$/i', $value, $short ) === 1 )
		return [ hexdec( $short[1]. $short[1] ), hexdec( $short[2]. $short[2] ), hexdec( $short[3]. $short[3] ), 1.0 ];

	if( preg_match( '/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i', $value, $hex ) === 1 )
		return [ hexdec( $hex[1] ), hexdec( $hex[2] ), hexdec( $hex[3] ), 1.0 ];

	if( preg_match( '/^rgba\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*,\s*([\d.]+)\s*\)$/', $value, $rgba ) === 1 )
		return [ (int) $rgba[1], (int) $rgba[2], (int) $rgba[3], (float) $rgba[4] ];

	return null;
};

$over = static function( array $tint, array $ground ): array {
	return array_map( static fn( int $i ): int => (int) round( $tint[$i] * $tint[3] + $ground[$i] * ( 1 - $tint[3] ) ), [ 0, 1, 2 ] );
};

$luminance = static function( array $rgb ): float {

	$channel = static function( int $value ): float {
		$value /= 255;
		return $value <= .03928 ? $value / 12.92 : ( ( $value + .055 ) / 1.055 ) ** 2.4;
	};

	return .2126 * $channel( $rgb[0] ) + .7152 * $channel( $rgb[1] ) + .0722 * $channel( $rgb[2] );
};

$contrast = static function( array $a, array $b ) use ( $luminance ): float {
	$high	= max( $luminance( $a ), $luminance( $b ) );
	$low	= min( $luminance( $a ), $luminance( $b ) );
	return ( $high + .05 ) / ( $low + .05 );
};

$light	= $block( ':root {' );
$system	= $block( ':root:not([data-theme="light"])' );
$chosen	= $block( ':root[data-theme="dark"]' );

foreach( [ 'light' => [ $light, [ $light ] ], 'dark (system)' => [ $system, [ $system, $light ] ], 'dark (chosen)' => [ $chosen, [ $chosen, $light ] ] ] as $name => [ $own, $schemes ] ) {

	$ink	= $colour( $own['--nino-admin-danger-ink'] ?? ( $light['--nino-admin-danger-ink'] ?? '' ), $schemes );
	$soft	= $colour( $own['--editor-red-soft'] ?? $light['--editor-red-soft'], $schemes );
	$page	= $colour( $own['--editor-bg'] ?? $light['--editor-bg'], $schemes );
	$card	= $colour( $own['--editor-bg-elevated'] ?? $light['--editor-bg-elevated'], $schemes );

	check( "$name: the tokens of the danger button are colours", $ink !== null && $soft !== null && $page !== null && $card !== null );

	if( $ink === null || $soft === null || $page === null || $card === null )
		continue;

	foreach( [ 'the page' => $page, 'a card' => $card ] as $ground => $rgb )
		check( "$name: the word of a danger button holds 4.5 : 1 on its pale red over $ground", $contrast( $ink, $over( $soft, $rgb ) ) >= 4.5 );
}

// --- the icon of an empty list holds 3 : 1 on its circle, in every scheme -------------------------------

/*	The tokens the rule of the circle names for its ink and its tint are read from the stylesheet; the circle stands on the ground of a card	*/
preg_match( '/\.nino-admin-none-icon\s*\{([^}]*)\}/', $style, $circle );
preg_match( '/(?<![-a-z])color:\s*var\((--[a-z0-9-]+)\)/', $circle[1] ?? '', $circleInk );
preg_match( '/background:\s*var\((--[a-z0-9-]+)\)/', $circle[1] ?? '', $circleTint );

check( 'the circle of the icon of an empty list names a token for its ink and one for its tint', isset( $circleInk[1], $circleTint[1] ) === true );

foreach( [ 'light' => [ $light, [ $light ] ], 'dark (system)' => [ $system, [ $system, $light ] ], 'dark (chosen)' => [ $chosen, [ $chosen, $light ] ] ] as $name => [ $own, $schemes ] ) {

	if( isset( $circleInk[1], $circleTint[1] ) === false )
		break;

	$ink	= $colour( $own[$circleInk[1]] ?? $light[$circleInk[1]], $schemes );
	$tint	= $colour( $own[$circleTint[1]] ?? $light[$circleTint[1]], $schemes );
	$card	= $colour( $own['--editor-bg-grouped'] ?? $light['--editor-bg-grouped'], $schemes );

	check( "$name: the ink and the tint of the circle of an empty list are colours", $ink !== null && $tint !== null && $card !== null );

	if( $ink === null || $tint === null || $card === null )
		continue;

	$ground = $over( $tint, $card );

	check( "$name: the icon of an empty list holds 3 : 1 on its circle over the card", $contrast( $over( $ink, $ground ), $ground ) >= 3 );
}

// --- the heads of a table hold 4.5 : 1, in every scheme and in every state -------------------------------

/*	The surface of the column heads is a mix of two tokens: color-mix( in srgb, A p%, B ), as the scheme writes it	*/
$mixed = static function( string $value, array $own, array $schemes ) use ( $colour ): ?array {

	if( preg_match( '/^color-mix\(in srgb, var\((--[a-z0-9-]+)\) (\d+)%, var\((--[a-z0-9-]+)\)\)$/', $value, $mix ) !== 1 )
		return null;

	$a = $colour( $own[$mix[1]] ?? ( $schemes[0][$mix[1]] ?? ( $schemes[1][$mix[1]] ?? '' ) ), $schemes );
	$b = $colour( $own[$mix[3]] ?? ( $schemes[0][$mix[3]] ?? ( $schemes[1][$mix[3]] ?? '' ) ), $schemes );

	if( $a === null || $b === null )
		return null;

	$share = (int) $mix[2] / 100;

	return array_map( static fn( int $i ): int => (int) round( $a[$i] * $share + $b[$i] * ( 1 - $share ) ), [ 0, 1, 2 ] );
};

$sortRule	= static function( string $selector ) use ( $style ): string {
	return preg_match( '/'. preg_quote( $selector, '/' ). ' \{([^}]*)\}/', $style, $found ) === 1 ? $found[1] : '';
};

/*	The token a rule names as the whole value of a property, '' where the value is anything else	*/
$tokenOf = static function( string $rule, string $property ): string {
	return preg_match( '/(?:^|[;\s])'. preg_quote( $property, '/' ). ':\s*var\((--[a-z0-9-]+)\)\s*(?:;|$)/', $rule, $found ) === 1 ? $found[1] : '';
};

/*	Which colour the word of a head has - at rest, sorted, under the pointer -, on which surface, and which tint lies over it under the pointer: what the rules of the
	stylesheet name, whatever they name	*/
$headWords = [
	'at rest'						=> $tokenOf( $sortRule( ':where(.nino-admin) .nino-admin-table-sort' ), 'color' ),
	'sorted'						=> $tokenOf( $sortRule( ':where(.nino-admin) .nino-admin-table th.is-sorted .nino-admin-table-sort' ), 'color' ),
	'under the pointer'	=> $tokenOf( $sortRule( ':where(.nino-admin) .nino-admin-table-sort:hover:not(:disabled)' ), 'color' ),
];
$headSurface	= $tokenOf( $sortRule( ':where(.nino-admin) .nino-admin-table thead th' ), 'background' );
$headTint			= $tokenOf( $sortRule( ':where(.nino-admin) .nino-admin-table-sort:hover:not(:disabled)' ), 'background' );

check( 'the word of a head of a column names its colour as a token at rest, sorted and under the pointer, and the head names its surface as one', in_array( '', $headWords, true ) === false && $headSurface !== '' );

foreach( [ 'light' => [ $light, [ $light ] ], 'dark (system)' => [ $system, [ $system, $light ] ], 'dark (chosen)' => [ $chosen, [ $chosen, $light ] ] ] as $name => [ $own, $schemes ] ) {

	$value	= static fn( string $token ): string => (string) ( $own[$token] ?? $light[$token] ?? '' );
	$ground	= $mixed( $value( $headSurface ), $own, $schemes ) ?? $colour( $value( $headSurface ), $schemes );
	$tint		= $headTint === '' ? [ 0, 0, 0, 0.0 ] : $colour( $value( $headTint ), $schemes );
	$words	= array_map( static fn( string $token ): ?array => $colour( $value( $token ), $schemes ), $headWords );

	check( "$name: the surface of a head and its words are colours", $ground !== null && $tint !== null && in_array( null, $words, true ) === false );

	if( $ground === null || $tint === null || in_array( null, $words, true ) === true )
		continue;

	$ground = array_slice( $ground, 0, 3 );

	check( "$name: the words of a head of a column hold 4.5 : 1 on its surface (". round( $contrast( $words['at rest'], $ground ), 2 ). ")", $contrast( $words['at rest'], $ground ) >= 4.5 );
	check( "$name: so does a sorted one (". round( $contrast( $words['sorted'], $ground ), 2 ). ")", $contrast( $words['sorted'], $ground ) >= 4.5 );
	check( "$name: and one under the pointer, on what the pointer lays over the surface (". round( $contrast( $words['under the pointer'], $over( $tint, $ground ) ), 2 ). ")", $contrast( $words['under the pointer'], $over( $tint, $ground ) ) >= 4.5 );
}

// --- the icons of a row are quiet where a pointer can hover, and they hold their contrast in every scheme --------------

/*	A selector or a condition without its white space: the pins below read the structure, so that a line broken or a space added is no change to them	*/
$squeeze = static fn( string $text ): string => (string) preg_replace( '/\s+/', '', $text );

/*	Every rule of the stylesheet as [ selector, body ], one level deep: the rule inside an at-rule is a rule of its own with the selector it names, so that the media
	conditions of a rule are found by the position of the rule in the sheet	*/
preg_match_all( '/([^{}]+)\{([^{}]*)\}/', $style, $ruleMatches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );

$quietRules = [];

foreach( $ruleMatches as $found ) {

	$selector = $squeeze( $found[1][0] );

	/*	The quiet rules are the ones that name an icon button, the row it stands in and the state of that row in one selector	*/
	if( str_contains( $selector, '.nino-admin-btn-icon' ) === true && str_contains( $selector, ':focus-within' ) === true && str_contains( $selector, ':hover' ) === true )
		$quietRules[] = [ 'selector' => $selector, 'body' => $found[2][0], 'at' => $found[1][1] ];
}

/*	The extent of every block of the sheet that a media query opens, with the condition it names	*/
$mediaBlocks = [];

preg_match_all( '/@media([^{]+)\{/', $style, $mediaOpens, PREG_OFFSET_CAPTURE );

foreach( $mediaOpens[0] as $index => $open ) {

	$depth	= 1;
	$at		= $open[1] + strlen( $open[0] );

	while( $depth > 0 && $at < strlen( $style ) ) {
		$depth += $style[$at] === '{' ? 1 : ( $style[$at] === '}' ? -1 : 0 );
		$at++;
	}

	$mediaBlocks[] = [ 'condition' => $squeeze( $mediaOpens[1][$index][0] ), 'from' => $open[1], 'to' => $at ];
}

$conditionOf = static function( int $position ) use ( $mediaBlocks ): string {

	$all = [];

	foreach( $mediaBlocks as $block ) {
		if( $position > $block['from'] && $position < $block['to'] )
			$all[] = $block['condition'];
	}

	return implode( '|', $all );
};

$quietPlain	= array_values( array_filter( $quietRules, static fn( array $rule ): bool => str_contains( $rule['selector'], '.nino-admin-btn-danger' ) === false ) );
$quietRed		= array_values( array_filter( $quietRules, static fn( array $rule ): bool => str_contains( $rule['selector'], '.nino-admin-btn-danger' ) === true ) );
$everyOf		= static fn( array $rules, callable $test ): bool => $rules !== [] && count( array_filter( $rules, $test ) ) === count( $rules );

check( 'the icons of a row have a quiet rule for the button and one for the dangerous button', $quietPlain !== [] && $quietRed !== [] );
check( 'every quiet rule stands under a pointer that hovers and is fine, so that a touch screen has the buttons of the base rule', $everyOf( $quietRules, static fn( array $rule ): bool => str_contains( $conditionOf( $rule['at'] ), '(hover:hover)' ) === true && str_contains( $conditionOf( $rule['at'] ), '(pointer:fine)' ) === true ) );

foreach( [ '.nino-admin-reset', '.nino-admin-help-button', '.nino-admin-fills-button', ':hover,:focus-visible' ] as $left )
	check( "every quiet rule of the button leaves out $left", $everyOf( $quietPlain, static fn( array $rule ): bool => str_contains( $rule['selector'], $left ) === true ) );

check( 'a quiet rule never takes the focus ring away', array_filter( $quietRules, static fn( array $rule ): bool => preg_match( '/(?:^|[;\s])outline/', $rule['body'] ) === 1 ) === [] );
check( 'a quiet rule of a table is for the row that is neither hovered nor holds the focus', $everyOf( $quietPlain, static fn( array $rule ): bool => str_contains( $rule['selector'], 'tr:not(:hover,:focus-within)td' ) === true ) );
check( 'the quiet rule of a list is for the list row that is neither hovered nor holds the focus', count( array_filter( $quietPlain, static fn( array $rule ): bool => str_contains( $rule['selector'], '.nino-admin-list-row:not(:hover,:focus-within)' ) === true ) ) >= 1 );

/*	The ordered rows of a draft: the cluster of up, down and delete is quiet in a list row and nowhere else, so that the same cluster in a field of a form stays as it is	*/
$clusterIn	= 0;
$clusterAny	= 0;

foreach( $quietPlain as $rule ) {
	$clusterIn	+= preg_match_all( '/\.nino-admin-list-row:not\(:hover,:focus-within\):is\([^)]*\.nino-admin-move[^)]*\)/', $rule['selector'] );
	$clusterAny	+= substr_count( $rule['selector'], '.nino-admin-move' );
}

check( 'the cluster of an ordered row is quiet in a list row', $clusterIn >= 1 );
check( 'the cluster of an ordered row is named nowhere but under a list row that is not hovered', $clusterAny === $clusterIn );

foreach( [ 'the dangerous button' => $quietRed ] as $what => $rules )
	check( "$what: the quiet rule has the same selector as the quiet rule of the button, state for state", $rules !== [] && $quietPlain !== [] && $rules[0]['selector'] === str_replace( ':not(.nino-admin-reset,.nino-admin-help-button,.nino-admin-fills-button,:hover,:focus-visible)', '.nino-admin-btn-danger:not(:hover,:focus-visible)', $quietPlain[0]['selector'] ) );

/*	A quiet rule says every property the base rule of a button says for its frame, its ground and its shadow, whatever those are: the properties are read from the base rule, and a
	rule that left one out would show the frame of the base rule on a quiet icon. The button of a danger kind says its own, as the red one has its own rule	*/
$propertiesOf = static function( string $body, string $match ): array {
	preg_match_all( '/(?:^|[;\s])((?:'. $match. ')[a-z-]*)\s*:/', $body, $names );
	return array_values( array_unique( $names[1] ) );
};
$framed		= '(?:border(?!-radius)|background|box-shadow)';
$baseWants	= $propertiesOf( $sortRule( ':where(.nino-admin) button' ), $framed );
$redWants		= $propertiesOf( $sortRule( ':where(.nino-admin) .nino-admin-btn-danger' ), $framed );
$says			= static function( array $rule, string $property ): bool {

	preg_match_all( '/(?:^|[;\s])([a-z-]+)\s*:/', $rule['body'], $set );

	foreach( $set[1] as $name ) {
		if( $name === $property || str_starts_with( $name, $property. '-' ) === true )
			return true;
	}

	return false;
};

check( 'the base rule of a button says a frame, a ground and a shadow, and so does the rule of a danger button', $baseWants !== [] && $redWants !== [] );
check( 'the quiet rule says every property of frame, ground and shadow the base rule of a button says', $quietPlain !== [] && $baseWants !== [] && count( array_filter( $baseWants, static fn( string $name ): bool => $says( $quietPlain[0], $name ) === true ) ) === count( $baseWants ) );
check( 'so does it for every property the rule of a danger button says', $quietPlain !== [] && $redWants !== [] && count( array_filter( $redWants, static fn( string $name ): bool => $says( $quietPlain[0], $name ) === true ) ) === count( $redWants ) );

/*	The cards keep their buttons: a table that draws cards is left out of the rule that has no media condition on the width, and the rule that is for a table of cards that is a table stands in
	the media condition of the cards, mirrored, and leaves out the mount that has switched to cards	*/
$cardFree		= array_filter( $quietPlain, static fn( array $rule ): bool => str_contains( $conditionOf( $rule['at'] ), 'min-width' ) === false );
$cardTables	= array_filter( $quietPlain, static fn( array $rule ): bool => str_contains( $conditionOf( $rule['at'] ), 'min-width' ) === true );

check( 'the quiet rule of the rows that are never cards leaves out the table that can be cards', $everyOf( $cardFree, static fn( array $rule ): bool => str_contains( $rule['selector'], ':not(.nino-admin-table--cards)' ) === true ) );
check( 'the quiet rule of a table that can be cards stands only above the width the cards begin at and leaves out the mount that is cards', $everyOf( $cardTables, static fn( array $rule ): bool => str_contains( $rule['selector'], '.nino-admin-table--cards' ) === true && str_contains( $rule['selector'], ':not(.is-cards)' ) === true ) );

/*	The width the cards begin at is the one the stylesheet draws them under: the quiet rule of a table of cards that is a table begins where the max-width of the cards ends	*/
preg_match( '/@media\s*\(max-width:\s*([\d.]+)rem\)\s*\{\s*:where\(\.nino-admin\) \.nino-admin-table-scroll--cards/', $style, $cardsUnder );
preg_match( '/min-width:([\d.]+)rem/', implode( '|', array_map( static fn( array $rule ): string => $conditionOf( $rule['at'] ), array_values( $cardTables ) ) ), $quietFrom );

check( 'the table of cards that is a table is quiet from the width the cards end at', isset( $cardsUnder[1], $quietFrom[1] ) === true && (float) $quietFrom[1] > (float) $cardsUnder[1] && (float) $quietFrom[1] - (float) $cardsUnder[1] < .1 );

/*	The symbol of a quiet icon holds 4.5 : 1 on the ground of the cell of the actions and on the tint a row takes under the pointer, in every scheme: the colours the rules name. An ink
	with an alpha is laid over the ground first and the contrast is the one of what is drawn	*/
$quietInk		= $quietPlain === [] ? '' : $tokenOf( $quietPlain[0]['body'], 'color' );
$quietRedInk	= $quietRed === [] ? '' : $tokenOf( $quietRed[0]['body'], 'color' );
$markRule		= $sortRule( ':where(.nino-admin) .nino-admin-localestates > .nino-admin-badge[data-state="ok"]' );
$markInk		= $tokenOf( $markRule, 'color' );
$cellGround	= $tokenOf( $sortRule( ':where(.nino-admin) .nino-admin-table :is(th, td).nino-admin-table-actions' ), 'background' );
preg_match( '/tbody tr:is\(:hover, :focus-visible\) td\.nino-admin-table-actions \{[^}]*background:\s*linear-gradient\(\s*var\((--[a-z0-9-]+)\)/', $style, $rowTintToken );
$rowTint		= $rowTintToken[1] ?? '';

check( 'the quiet rules name a token for the symbol, the cell of the actions one for its ground and the row under the pointer one for its tint', $quietInk !== '' && $quietRedInk !== '' && $cellGround !== '' && $rowTint !== '' );
check( 'the symbol of a quiet delete icon is another token than the symbol of a quiet icon', $quietInk !== '' && $quietRedInk !== '' && $quietInk !== $quietRedInk );
check( 'the mark of a language that has its value is plain text: a rule for it names a token for its ink and takes the frame away', $markInk !== '' && preg_match( '/(?:^|[;\s])border:\s*0\s*(?:;|$)/', $markRule ) === 1 );

foreach( [ 'light' => [ $light, [ $light ] ], 'dark (system)' => [ $system, [ $system, $light ] ], 'dark (chosen)' => [ $chosen, [ $chosen, $light ] ] ] as $name => [ $own, $schemes ] ) {

	$value	= static fn( string $token ): string => (string) ( $own[$token] ?? $light[$token] ?? '' );
	$ground	= $colour( $value( $cellGround ), $schemes );
	$tint		= $colour( $value( $rowTint ), $schemes );
	$ink		= $colour( $value( $quietInk ), $schemes );
	$red		= $colour( $value( $quietRedInk ), $schemes );
	$mark		= $colour( $value( $markInk ), $schemes );

	check( "$name: the ground of the cell, the tint of the row and the inks of a quiet icon and of a plain mark are colours", $ground !== null && $tint !== null && $ink !== null && $red !== null && $mark !== null );

	if( $ground === null || $tint === null || $ink === null || $red === null || $mark === null )
		continue;

	check( "$name: a quiet delete icon is not the colour of a quiet icon (a delete that looks like an edit)", $red !== $ink );

	$ground	= array_slice( $ground, 0, 3 );
	$tinted	= $over( $tint, $ground );

	foreach( [ 'a quiet icon' => $ink, 'a quiet delete icon' => $red, 'a plain mark of a language' => $mark ] as $what => $rgb ) {

		$onCell	= $over( $rgb, $ground );
		$onTint	= $over( $rgb, $tinted );

		check( "$name: $what holds 4.5 : 1 on the cell (". round( $contrast( $onCell, $ground ), 2 ). ")", $contrast( $onCell, $ground ) >= 4.5 );
		check( "$name: $what holds 4.5 : 1 on the tint of the row under the pointer (". round( $contrast( $onTint, $tinted ), 2 ). ")", $contrast( $onTint, $tinted ) >= 4.5 );
	}
}

// --- the tree: the row that is pointed at, the chosen row and the sentence of a hint hold their contrast ------------

$hintRule = $sortRule( ':where(.nino-admin) .nino-admin-tree-hint' );
preg_match( '/color: (color-mix\([^;]*\));/', $hintRule, $hintInk );

foreach( [ 'light' => [ $light, [ $light ] ], 'dark (system)' => [ $system, [ $system, $light ] ], 'dark (chosen)' => [ $chosen, [ $chosen, $light ] ] ] as $name => [ $own, $schemes ] ) {

	$accent	= $colour( $own['--editor-blue'] ?? $light['--editor-blue'], $schemes );
	$tint		= $colour( $own['--editor-blue-soft'] ?? $light['--editor-blue-soft'], $schemes );
	$ink		= $mixed( $hintInk[1] ?? '', $own, $schemes );
	$grounds	= [ 'the page' => $colour( $own['--editor-bg'] ?? $light['--editor-bg'], $schemes ), 'a card' => $colour( $own['--editor-bg-elevated'] ?? $light['--editor-bg-elevated'], $schemes ) ];

	check( "$name: the accent, the tint of the chosen row and the ink of a hint are colours", $accent !== null && $tint !== null && $ink !== null && $grounds['the page'] !== null && $grounds['a card'] !== null );

	if( $accent === null || $tint === null || $ink === null || $grounds['the page'] === null || $grounds['a card'] === null )
		continue;

	foreach( $grounds as $label => $ground ) {
		check( "$name: the line of a row that is pointed at is 3 : 1 against $label (". round( $contrast( $accent, $ground ), 2 ). ")", $contrast( $accent, $ground ) >= 3.0 );
		check( "$name: the sentence of a hint holds 4.5 : 1 on $label and on the tint of the chosen row over it (". round( $contrast( $ink, $over( $tint, $ground ) ), 2 ). ")", $contrast( $ink, $ground ) >= 4.5 && $contrast( $ink, $over( $tint, $ground ) ) >= 4.5 );
	}
}

// --- a switch keeps its words in the spelling of the words, a target its size ------------------------------------

check( 'the written state of a switch is not turned into capitals by the stylesheet', $sortRule( ':where(.nino-admin) .nino-admin-switch-state' ) !== '' && str_contains( $sortRule( ':where(.nino-admin) .nino-admin-switch-state' ), 'text-transform' ) === false );

// --- the form of a view is bound, a field has the width of what it holds ------------------------------------------

/*	The width a token holds, in rem, where it is one	*/
$rem = static fn( string $token ): float => preg_match( '/^(\d*\.?\d+)rem$/', trim( $light[$token] ?? '' ), $found ) === 1 ? (float) $found[1] : 0.0;

/*	A rule of the stylesheet by the words its selector holds, with the whitespace of the selector and the body made one: [ selector, body ] of each	*/
$rulesOf = static function( string $css ): array {
	preg_match_all( '/([^{}]+)\{([^{}]*)\}/', $css, $found, PREG_SET_ORDER );
	return array_map( static fn( array $rule ): array => [ trim( (string) preg_replace( '/\s+/', ' ', $rule[1] ) ), trim( (string) preg_replace( '/\s+/', ' ', $rule[2] ) ) ], $found );
};

$formLimit = array_values( array_filter( $rulesOf( $style ), static fn( array $rule ): bool => preg_match( '/\.nino-admin-pane form:not\( ?:is\( ?dialog, ?\.nino-admin-split ?\) form ?\)$/', $rule[0] ) === 1 && preg_match( '/(?:^|;) ?max-width: ?var\((--nino-admin-form-max)\)/', $rule[1] ) === 1 ) );

check( 'the form of a view in the column has a maximum width, and a form of a dialog and of a split view is not bound by it', count( $formLimit ) === 1 && $rem( '--nino-admin-form-max' ) > 0 );

$limit = [ 1 => $rem( '--nino-admin-form-max' ) ];

/*	The bar of such a form is its child and ends its buttons where the form ends: the padding at its right is what the screen leaves right of the form, read from the same token, for the rail open and
	for the rail folded, and the usual one where that is less	*/
$barRules = array_values( array_filter( $rulesOf( $style ), static fn( array $rule ): bool => preg_match( '/\.nino-admin-pane form:not\( ?:is\( ?dialog, ?\.nino-admin-split ?\) form ?\) > \.nino-admin-actionbar$/', $rule[0] ) === 1 ) );

$barRails = array_map( static fn( array $rule ): string => preg_match( '/padding-right: ?max\( ?var\(--nino-admin-content-inline\), ?calc\( ?100% - var\(--nino-admin-(sidebar|rail-folded)-width\) - var\(--nino-admin-content-inline\) - var\(--nino-admin-form-max\) ?\) ?\)/', $rule[1], $found ) === 1 ? $found[1] : '', $barRules );
sort( $barRails );

check( 'the bar of a form that is bound ends its buttons at the form: one rule for the rail open and one for the rail folded, each from the width of the screen less the rail, the inline room and the maximum of the form', $barRails === [ 'rail-folded', 'sidebar' ] );

$steps = [ 'short' => '--nino-admin-field-short', 'medium' => '--nino-admin-field-medium' ];

foreach( $steps as $step => $token ) {

	$rule = array_values( array_filter( $rulesOf( $style ), static fn( array $rule ): bool => str_ends_with( $rule[0], ':is(input, select).nino-admin-input--'. $step ) ) );

	check( "the $step step of the width of a field is a token of the workbench, in rem", $rem( $token ) > 0 );
	check( "the control of the $step step is bound by its token and never wider than its column", count( $rule ) >= 1 && preg_match( '/(?:^|;) ?(?:min-)?width: ?(?:min\( ?100%, ?)?var\('. preg_quote( $token, '/' ). '\)/', $rule[0][1] ) === 1 );
}

$short = array_values( array_filter( $rulesOf( $style ), static fn( array $rule ): bool => str_ends_with( $rule[0], ':is(input, select).nino-admin-input--short' ) ) );
$medium = array_values( array_filter( $rulesOf( $style ), static fn( array $rule ): bool => str_ends_with( $rule[0], ':is(input, select).nino-admin-input--medium' ) ) );

check( 'the short step is the width of its token', count( $short ) === 1 && preg_match( '/(?:^|;) ?width: ?min\( ?100%, ?var\(--nino-admin-field-short\) ?\)/', $short[0][1] ) === 1 );
check( 'a select of the medium step is as wide as its longest option, at least as wide as the token, and never wider than its column', count( $medium ) === 2
	&& preg_match( '/(?:^|;) ?width: ?fit-content/', $medium[0][1] ) === 1 && preg_match( '/(?:^|;) ?min-width: ?min\( ?100%, ?var\(--nino-admin-field-medium\) ?\)/', $medium[0][1] ) === 1 && preg_match( '/(?:^|;) ?max-width: ?100%/', $medium[0][1] ) === 1 );
check( 'where the name stands above the field the select of the medium step is the row (a grid that holds it would take the width of its longest option)', count( $medium ) === 2 && preg_match( '/(?:^|;) ?width: ?100%/', $medium[1][1] ) === 1 && preg_match( '/@media \(max-width: ?[\d.]+rem\) ?\{\s*:where\(\.nino-admin\) :is\(input, select\)\.nino-admin-input--medium/', $style ) === 1 );

/*	The cell of a field in the grid of a form has min-width 0, at a weight that outweighs a plain rule: a select of the medium step has its least width in a rule of the same weight after it, for the grid of a form
	and for the grid of the settings of a split view	*/
$cells = array_keys( array_filter( $rulesOf( $style ), static fn( array $rule ): bool => str_contains( $rule[0], '> :not(span):not(.nino-admin-field-header)' ) && preg_match( '/(?:^|;) ?min-width: ?0/', $rule[1] ) === 1 ) );
$least = array_keys( array_filter( $rulesOf( $style ), static fn( array $rule ): bool => str_contains( $rule[0], '> select.nino-admin-input--medium' ) && preg_match( '/(?:^|;) ?min-width: ?min\( ?100%, ?var\(--nino-admin-field-medium\) ?\)/', $rule[1] ) === 1 ) );

check( 'the select of the medium step keeps its least width in the cell of a field, in the form and in the settings of a split view: a rule after each rule of the cell', count( $cells ) === 2 && count( $least ) === 2 && $least[0] > $cells[0] && $least[1] > $cells[1] );

/*	What a selector weighs: ids, classes with attributes and pseudo-classes, then types - the :where() nothing, :is() and :not() what the heaviest of their arguments weighs	*/
$weight = static function( string $selector ) use ( &$weight ): array {

	$selector = (string) preg_replace( '/:where\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*\)/', '', $selector );
	$sum = [ 0, 0, 0 ];

	while( preg_match( '/:(?:is|not)\(((?:[^()]|\((?:[^()]|\([^()]*\))*\))*)\)/', $selector, $found, PREG_OFFSET_CAPTURE ) === 1 ) {

		$heaviest = [ 0, 0, 0 ];

		foreach( preg_split( '/,(?![^()]*\))/', $found[1][0] ) ?: [] as $argument ) {

			$one = $weight( $argument );

			if( $one > $heaviest )
				$heaviest = $one;
		}

		$sum = [ $sum[0] + $heaviest[0], $sum[1] + $heaviest[1], $sum[2] + $heaviest[2] ];
		$selector = substr( $selector, 0, $found[0][1] ). substr( $selector, $found[0][1] + strlen( $found[0][0] ) );
	}

	return [ $sum[0] + substr_count( $selector, '#' ), $sum[1] + preg_match_all( '/\.[a-z_-]|\[|:[a-z-]+/i', $selector ), $sum[2] + preg_match_all( '/(?:^|[\s>+~])[a-z][a-z0-9]*/i', $selector ) ];
};

/*	A step of the width of a field stands in the layer of its rule and outweighs the rules that set the width of a control - the group of the inputs by type, the select - by weight or, where it weighs as much, by standing after them	*/
$all = $rulesOf( $style );
$stepAt = array_keys( array_filter( $all, static fn( array $rule ): bool => str_ends_with( $rule[0], ':is(input, select).nino-admin-input--short' ) || str_ends_with( $rule[0], ':is(input, select).nino-admin-input--medium' ) ) )[0] ?? -1;
$sets = array_keys( array_filter( $all, static fn( array $rule ): bool => preg_match( '/(?:^|;) ?width: ?100%/', $rule[1] ) === 1 && ( str_contains( $rule[0], 'input[type="number"]' ) || preg_match( '/^:where\(\.nino-admin\) select$/', $rule[0] ) === 1 ) ) );
$beaten = 0;

foreach( $sets as $at )
	if( $stepAt > $at && $weight( $all[$stepAt][0] ) >= $weight( $all[$at][0] ) )
		$beaten++;

check( 'the step of the width of a field is not inside a :where() and weighs as much as the rule of the inputs by type and the rule of the select, after both', $stepAt >= 0 && count( $sets ) === 2 && $beaten === 2 && $weight( $all[$stepAt][0] ) > [ 0, 0, 0 ] );

check( 'the steps of the width of a field grow from short to medium, and the form is wider than both', $rem( $steps['short'] ) > 0 && $rem( $steps['short'] ) < $rem( $steps['medium'] ) && $limit[1] > $rem( $steps['medium'] ) );

/*	The word of a switch stands between its track and its name: the track has no order of its own (0), the word has one above it and the name one above the word's; the first line of a name of
	two lines is where the track and the word stand	*/
$orderOf = static fn( string $selector ): int => preg_match( '/(?:^|[;\s])order:\s*(-?\d+)/', $sortRule( $selector ), $found ) === 1 ? (int) $found[1] : 0;
$word = $orderOf( ':where(.nino-admin) .nino-admin-switch-state' );
$name = $orderOf( ':where(.nino-admin) .nino-admin-switch-copy' );

check( 'the word of a switch stands behind its track and before its name', $word > 0 && $name > $word );
check( 'the track and the word of a switch stand at the first line of its name', preg_match( '/(?:^|[;\s])align-items:\s*flex-start/', $sortRule( ':where(.nino-admin) .nino-admin-switch' ) ) === 1 );

/*	The switch of the follow window keeps the word behind its name and everything in the middle of the bar: the word has an order above the name's, and the switch is aligned to the centre	*/
$followWord = $orderOf( '.nino-admin-follow-switch .nino-admin-switch-state' );

check( 'the switch of the follow window has its word behind the name', $followWord > $name && $name > 0 );
check( 'the switch of the follow window is aligned to the middle of its bar, not to the first line of a name', preg_match( '/(?:^|[;\s])align-items:\s*center/', $sortRule( '.nino-admin-follow-switch .nino-admin-switch' ) ) === 1 );

$dashboard = $bare( $read( '_admin/Nino/Modules/Dashboard/assets/admin.css' ) );

/*	Whether a rule of a stylesheet whose selector ends with these words reads the token: how the rule uses it - as a height, as the room round a line - is the stylesheet's to say	*/
$reads = static function( string $css, string $ending, string $token ): bool {
	return preg_match( '/'. preg_quote( $ending, '/' ). '\s*\{[^}]*var\('. preg_quote( $token, '/' ). '\)/', $css ) === 1;
};

/*	A token of the light scheme that is a number of px, 0 where it is none	*/
$px = static function( string $token ) use ( $light ): int {
	return preg_match( '/^(\d+)px$/', $light[$token] ?? '', $found ) === 1 ? (int) $found[1] : 0;
};

// A target is 24 px at least by a token, and no number of its own: the link of a notice, the title of a row that is a link, the tick that stands alone with its name, a link of the
// Dashboard, the cell round the box of a tick in a row and in the head of a directory, and the row of a list of ticks, which has the height of a control
$targets = [
	'the link of a notice'							=> [ $style, '.nino-admin-notice a', '--nino-admin-control-icon-small' ],
	'the title-link of a row of a list'	=> [ $style, '.nino-admin-list-copy > strong > a', '--nino-admin-control-icon-small' ],
	'the tick of a field'								=> [ $style, '.nino-admin-field-check', '--nino-admin-control-icon-small' ],
	'the cell of a tick of a row'				=> [ $style, '.nino-admin-table-selectcell', '--nino-admin-control-icon-small' ],
	'a row of a list of ticks'					=> [ $style, '.nino-admin-checklist label', '--nino-admin-control-height' ],
	'a line of the stock of the Dashboard'	=> [ $dashboard, '.admin-dashboard-stock-link', '--nino-admin-control-icon-small' ],
	'the way on of a line to do'					=> [ $dashboard, '.admin-dashboard-todo-link', '--nino-admin-control-icon-small' ],
	'the way on of the Dashboard'				=> [ $dashboard, '.admin-dashboard-more', '--nino-admin-control-icon-small' ],
];
$small = array_keys( array_filter( $targets, static fn( array $target ): bool => $reads( $target[0], $target[1], $target[2] ) === false || $px( $target[2] ) < 24 ) );

check( 'the targets of the blocks of the kernel and of the Dashboard are sized by a token of the controls, and that token is 24 px or more'. ( $small === [] ? '' : ' - not '. implode( ', ', $small ) ), $small === [] );
check( 'an option of the command palette is at least as high as a control, by the token and by no number of its own', preg_match( '/\.nino-admin-palette-option\s*\{[^}]*(?:^|[;\s])min-height:\s*var\(--nino-admin-control-height\)/', $style ) === 1 && $px( '--nino-admin-control-height' ) >= 24 );

// --- a save that went well is said by the toast and the badge, in no line --------------------------------------

$spoken = [];

foreach( array_merge( $files( '_admin/Nino/Modules', [ 'js' ] ), $files( '_nino/Nino/Modules', [ 'js' ] ) ) as $script ) {

	if( str_contains( $script, '/assets/' ) === false )
		continue;

	// The success sentence set as the text of a line: the status of a bar, the line of a form, an element of its own
	if( preg_match( '/\.textContent\s*=\s*Nino\.content\.getText\(\s*\'[^\']*\/msg\/saved\'\s*\)|_pendingMsg/', $bare( $read( $script ) ) ) === 1 )
		$spoken[] = $script;
}

check( 'no script of a panel writes "Saved." as the text of a line, or keeps one to write after a reload'. ( $spoken === [] ? '' : ' - '. implode( ', ', $spoken ) ), $spoken === [] );
$leading = [];

foreach( array_merge( $files( '_admin/Nino/Modules', [ 'js' ] ), $files( '_nino/Nino/Modules', [ 'js' ] ) ) as $script ) {
	if( str_contains( $script, '/assets/' ) === true && preg_match( '/adminUi\.hint\([^)]*,\s*\'lead\'\s*\)/', $bare( $read( $script ) ) ) === 1 )
		$leading[] = $script;
}

check( 'no panel opens a view with a paragraph of its own: the lead of hint() is the setup wizard\'s alone'. ( $leading === [] ? '' : ' - '. implode( ', ', $leading ) ), $leading === [] );
check( 'a status line that was saved has no words of its own in the shared fills: there is no "saved at" fill', str_contains( $read( '_admin/text/en_US.php' ), 'msg/savedat' ) === false && str_contains( $read( '_admin/text/de_DE.php' ), 'msg/savedat' ) === false );

// --- every block of the second part of the forms is built, guided, put into a recipe and tested ---------------------

$blocks = [ 'localeRows', 'checkField', 'checklist', 'fileField', 'codeField', 'dateTime' ];
$script = $bare( $read( '_admin/assets/Nino.admin.js' ) );
$recipe = $read( 'docs/recipes/admin-panel.md' );
$suites = $read( 'tests/nino-ui-fields-js-smoke.js'). $read( 'tests/nino-ui-dialog-js-smoke.js' );
$unbuilt = [];

foreach( $blocks as $block ) {
	if( preg_match( '/^\t\t'. $block. ' : function\(/m', $script ) !== 1 || str_contains( $read( 'docs/admin-ui.md' ), '`'. $block. '(' ) === false || str_contains( $recipe, 'Nino.adminUi.'. $block. '(' ) === false || str_contains( $suites, 'ui.'. $block. '(' ) === false )
		$unbuilt[] = $block;
}

check( 'localeRows, checkField, checklist, fileField, codeField and dateTime are in the script, in the chapter, in the recipe and in a suite'. ( $unbuilt === [] ? '' : ' - not '. implode( ', ', $unbuilt ) ), $unbuilt === [] );
check( 'a dialog of a form takes each of them as a type of field, and a question takes the list of what it is about', preg_match( '/field\.type === \'locales\'/', $script ) === 1 && preg_match( '/field\.type === \'datetime\'/', $script ) === 1 && str_contains( $script, 'options.details' ) === true );

// --- the panels that have gone over to the blocks of the bar ------------------------------------------

/*	The panels that draw their bar and their way back with actionBar() and contextBar() and not by hand. The list grows: the
	patch that brings another panel over adds its script here, and from then on the panel keeps to it	*/
$converted = [
	'_nino/Nino/Modules/Navigation/assets/admin.js',
	'_admin/Nino/Modules/Users/assets/roles.js',
	'_admin/Nino/Modules/Images/assets/slots.js',
	'_admin/Nino/Modules/Elements/assets/admin.js',
	'_admin/Nino/Modules/Elements/assets/types.js',
	'_admin/Nino/Modules/Text/assets/keys.js',
	'_admin/Nino/Modules/Features/assets/admin.js',
];

$byHand = [];
$lacking = [];

foreach( $converted as $script ) {

	$source = $bare( $read( $script ) );

	if( preg_match( '/className\s*=\s*[\'"][^\'"]*nino-admin-(actionbar|btn-primary|btn-danger|back-link)|listActions\(|formToolbar\(/', $source ) === 1 )
		$byHand[] = $script;

	if( str_contains( $source, 'adminUi.actionBar(' ) === false || str_contains( $source, 'adminUi.contextBar(' ) === false || str_contains( $source, 'adminUi.say(' ) === false )
		$lacking[] = $script;
}

check( 'the panels that have gone over to the blocks of the bar build neither the bar, its buttons by class, the way back nor the list bar by hand'. ( $byHand === [] ? '' : ' - '. implode( ', ', $byHand ) ), $byHand === [] );
check( '...and use actionBar(), contextBar() and say()'. ( $lacking === [] ? '' : ' - not '. implode( ', ', $lacking ) ), $lacking === [] );

// --- the panels that have gone over to the blocks of a list ------------------------------------------------

/*	The panels whose lists are drawn by the blocks: the groups of Text and Keys by list(), their filter by filterBar() and
	chip(), the four tabs of Features by table(). Each script names the block it draws with, and no script or stylesheet of
	them names a class of a list row, a chip, a search bar or a group of a panel's own. The list grows: the patch that brings
	another panel over adds its script here	*/
$listed = [
	'_admin/Nino/Modules/Text/assets/admin.js'		=> 'adminUi.list(',
	'_admin/Nino/Modules/Text/assets/keys.js'			=> 'adminUi.list(',
	'_admin/Nino/Modules/Text/assets/textkeys.js'	=> 'adminUi.filterBar(',
	'_admin/Nino/Modules/Features/assets/admin.js'	=> 'adminUi.table(',
	'_admin/Nino/Modules/Users/assets/admin.js'		=> 'adminUi.directory(',
	'_admin/Nino/Modules/Users/assets/roles.js'		=> 'adminUi.list(',
	'_admin/Nino/Modules/Users/assets/lockout.js'	=> 'adminUi.list(',
	'_admin/Nino/Modules/Routes/assets/admin.js'		=> 'adminUi.list(',
	'_nino/Nino/Modules/Navigation/assets/admin.js'	=> 'adminUi.list(',
	'_admin/Nino/Modules/Logs/assets/admin.js'			=> 'adminUi.directory(',
	'_admin/Nino/Modules/Backups/assets/admin.js'		=> 'adminUi.list(',
	'_nino/Nino/Modules/Form/assets/admin.js'				=> 'adminUi.directory(',
	'_admin/Nino/Modules/Images/assets/admin.js'		=> 'adminUi.directory(',
	'_admin/Nino/Modules/Images/assets/slots.js'		=> 'adminUi.directory(',
	'_admin/Nino/Modules/Elements/assets/admin.js'	=> 'adminUi.directory(',
	'_admin/Nino/Modules/Elements/assets/types.js'	=> 'adminUi.directory(',
];

$ownClass = '/admin-type-btn|admin-view-button-chev|admin-text-chip|admin-text-search|admin-text-block|nino-admin-list-buttons/';
$unlisted = [];
$ownLists = [];

foreach( $listed as $script => $block ) {

	$source = $bare( $read( $script ) );

	if( str_contains( $source, $block ) === false )
		$unlisted[] = $script;

	if( preg_match( $ownClass, $source ) === 1 )
		$ownLists[] = $script;
}

foreach( [ '_admin/Nino/Modules/Text/assets/admin.css', '_admin/Nino/Modules/Features/assets/admin.css' ] as $sheet ) {
	if( preg_match( $ownClass, $bare( $read( $sheet ) ) ) === 1 )
		$ownLists[] = $sheet;
}

check( 'the panels that have gone over to the blocks of a list draw with them'. ( $unlisted === [] ? '' : ' - not '. implode( ', ', $unlisted ) ), $unlisted === [] );
check( '...and name no list row, chip, search bar or group of their own, in script or stylesheet'. ( $ownLists === [] ? '' : ' - '. implode( ', ', $ownLists ) ), $ownLists === [] );
check( 'the chip and the search bar of the Text panel are the blocks', str_contains( $bare( $read( '_admin/Nino/Modules/Text/assets/textkeys.js' ) ), 'adminUi.chip(' ) === true );

// --- the forms drawn from a schema keep their help behind the (?) ------------------------------------------

/*	The scripts that draw a form from a schema - the Config panel, Maintenance, the login protection, Language and the
	settings of a feature. The sentence of a field is its help (behind the (?) at the name, see fieldHelp()), never a line
	under the field: no script of the list names a hint for a field, builds a small hint line of its own for one, or writes the explanation of a section as a line under its title. The list
	grows: the patch that brings another form over adds its script here	*/
$schemaForms = [
	'_admin/Nino/Modules/Config/assets/admin.js',
	'_nino/Nino/Modules/Maintenance/assets/admin.js',
	'_admin/Nino/Modules/Users/assets/lockout.js',
	'_admin/Nino/Modules/Language/assets/admin.js',
	'_admin/Nino/Modules/Features/assets/admin.js',
	'_admin/Nino/Modules/Features/assets/settings.js',
	'_admin/Nino/Modules/Routes/assets/admin.js',
	'_admin/Nino/Modules/Users/assets/admin.js',
	'_nino/Nino/Modules/Navigation/assets/admin.js',
	'_admin/Nino/Modules/Images/assets/admin.js',
	'_admin/Nino/Modules/Images/assets/slots.js',
	'_admin/Nino/Modules/Images/assets/favicon.js',
	'_admin/Nino/Modules/Elements/assets/admin.js',
	'_admin/Nino/Modules/Elements/assets/types.js',
];

$underneath = [];

foreach( $schemaForms as $script ) {

	// Without the comments of both kinds: a comment may say the word
	$source = (string) preg_replace( '~^\s*//.*$~m', '', $bare( $read( $script ) ) );

	if( preg_match( '/\bhint\s*:|\bconst\s+hint\s*=\s*dc\.createElement\(\s*\'small\'/', $source ) === 1 )
		$underneath[] = $script;

	if( preg_match( '/\bintro\.className\s*=\s*\'nino-admin-hint\'/', $source ) === 1 )
		$underneath[] = $script;
}

check( 'no form drawn from a schema puts the sentence of a field, or the explanation of a section, under it'. ( $underneath === [] ? '' : ' - '. implode( ', ', $underneath ) ), $underneath === [] );

// --- the forms of Users, Roles, Login protection and the Recovery password are built from the blocks ----------------

/*	The four scripts of the Users panel draw their forms as the chapter asks: every form is novalidate, every field is a block (a
	label, a select, an input of their own is none), the bar is the block's with one main button, what is wrong is said under the
	field, and what went well is a toast. The list grows: the patch that brings another form over adds its script here	*/
$guideForms = [
	'_admin/Nino/Modules/Users/assets/roles.js',
	'_admin/Nino/Modules/Users/assets/lockout.js',
	'_admin/Nino/Modules/Users/assets/recoverypw.js',
	'_nino/Nino/Modules/Navigation/assets/admin.js',
	'_admin/Nino/Modules/Images/assets/slots.js',
	'_admin/Nino/Modules/Images/assets/favicon.js',
	'_admin/Nino/Modules/Elements/assets/admin.js',
	'_admin/Nino/Modules/Elements/assets/types.js',
	'_admin/Nino/Modules/Text/assets/keys.js',
	'_admin/Nino/Modules/Features/assets/admin.js',
];

// The form of the record is made by the block of the record: the script of the elements draws none of its own, and is held by what else applies to a form
$formOfTheRecord = [ '_admin/Nino/Modules/Elements/assets/admin.js' ];

/*	The comments of a script that stand at the beginning of a line: a script that writes the string '/*' (the permission of full access) is no comment	*/
$comments = static function( string $source ): string {
	return (string) preg_replace( '~^[ \t]*/\*.*?\*/~ms', '', $source );
};

$handmade		= [];
$unchecked	= [];
$unbarred		= [];

foreach( $guideForms as $script ) {

	$source = $comments( $read( $script ) );
	$forms	= substr_count( $source, "createElement('form')" );

	// A form that the browser checks speaks in its own language, and a field that is built by hand is none of the blocks
	if( ( $forms < 1 && in_array( $script, $formOfTheRecord, true ) === false ) || substr_count( $source, '.noValidate = true' ) !== $forms || preg_match( "/createElement\(\s*'(label|input|select|textarea|button)'\s*\)/", $source ) === 1 )
		$handmade[] = $script;

	if( str_contains( $source, 'adminUi.fieldError(' ) === false || str_contains( $source, 'adminUi.clearFieldErrors(' ) === false )
		$unchecked[] = $script;

	// The bar is the block's: a status line, one main button, and nothing is shown as a bar of its own
	if( str_contains( $source, 'adminUi.actionBar(' ) === false || preg_match( '/(className\s*=|classList\.(add|toggle)\()\s*[\'"][^\'"]*nino-admin-(actionbar|btn-)/', $source ) === 1 )
		$unbarred[] = $script;
}

check( 'every form of the panels that follow the guide here (Users, Navigations) is novalidate and made of the blocks of the workbench'. ( $handmade === [] ? '' : ' - '. implode( ', ', $handmade ) ), $handmade === [] );
check( '...says what is wrong under the field and clears it again'. ( $unchecked === [] ? '' : ' - '. implode( ', ', $unchecked ) ), $unchecked === [] );
check( '...and has the one bar of the blocks, with no class of a button or a bar written in the script'. ( $unbarred === [] ? '' : ' - '. implode( ', ', $unbarred ) ), $unbarred === [] );

// The permissions of a role are lists of ticks: a target of the list is the height of a control, never the 23 px of the picker's buttons
$rolesScript = $comments( $read( '_admin/Nino/Modules/Users/assets/roles.js' ) );
$rowRule = $sortRule( ':where(.nino-admin) .nino-admin-checklist label' );

check( 'the permissions of a role are lists of ticks, not the picker with its small buttons', str_contains( $rolesScript, 'adminUi.checklist(' ) === true && str_contains( $rolesScript, 'adminUi.elementList(' ) === false );
check( '...a row of such a list is at least 28 px high: its rule reads the height of a control, and that token is 28 px or more', str_contains( $rowRule, 'var(--nino-admin-control-height)' ) === true && $px( '--nino-admin-control-height' ) >= 28 );
check( '...and full access is a switch', str_contains( $rolesScript, 'adminUi.switchField(' ) === true );
// --- the pages that stand beside the workbench: the login, the setup wizard and the recovery page ----------------------------------

/*	The three pages outside the panels keep the chapter as the panels do, held by structure: every form is novalidate and its fields, its buttons and its dialogs are
	the blocks of the workbench - the browser's own checking, question and bar never appear -, what is wrong is said at the field with fieldError() and the focus goes
	there, an explanation stands behind the (?) and no open paragraph over a field, the wizard's bar is actionBar(), and the sheet of the wizard names type, weight and space
	only through the tokens. Their words are one table each (tests/page-text-js-smoke.js holds that no sentence stands in a script or a template). The one thing the wizard
	draws by hand is the choice of an application, which is a radio group of rows with a description for which the workbench has no block: applications.js is left out of
	the list of scripts that draw no input of their own, and is the only one that may write a hint of its own, for what a locked choice says	*/
$pageScripts = [
	'_admin/assets/login.js', '_admin/assets/recovery.js', '_admin/assets/pagetext.js',
	'_admin/install/assets/script.js', '_admin/install/assets/checks.js', '_admin/install/assets/setup.js', '_admin/install/assets/personalinfos.js', '_admin/install/assets/accounts.js',
	'_admin/install/assets/applications.js', '_admin/install/assets/finish.js',
];
$pageTemplates = [ '_admin/templates/page-login.tpl', '_admin/templates/page-recovery.tpl', '_admin/install/templates/page-wizard.tpl', '_admin/install/templates/page-locked.tpl' ];
$pageForms = [ '_admin/assets/login.js', '_admin/assets/recovery.js', '_admin/install/assets/accounts.js', '_admin/install/assets/finish.js' ];

$ownControls = [];
$browserAsks = [];
$notNovalidate = [];
$unchecked = [];
$ownButtons = [];
$hinted = [];

foreach( $pageScripts as $script ) {

	$source = $comments( $read( $script ) );
	$source = (string) preg_replace( '~^\s*//.*$~m', '', $source );

	// A field, a select and a button that a script makes by hand is none of the blocks - but for the rows of the choice of an application, of which there is no block
	if( $script !== '_admin/install/assets/applications.js' && preg_match( "/createElement\(\s*'(label|input|select|textarea|button)'\s*\)/", $source ) === 1 )
		$ownControls[] = $script;

	if( preg_match( "/createElement\(\s*'(button)'\s*\)/", $source ) === 1 && $script !== '_admin/install/assets/applications.js' )
		$ownButtons[] = $script;

	// The questions and the dialogs of the browser, and a dialog of the page's own
	if( preg_match( '/(?<![\w.])(confirm|alert|prompt)\s*\(|window\.(confirm|alert|prompt)\s*\(|createElement\(\s*\'dialog\'\s*\)|\.showModal\(/', $source ) === 1 )
		$browserAsks[] = $script;

	// A class of a button, a bar or a hint that is written in a script
	if( preg_match( '/nino-admin-(actionbar|btn-primary|btn-danger|btn-secondary)/', $source ) === 1 || ( $script !== '_admin/install/assets/applications.js' && preg_match( '/adminUi\.hint\(|nino-admin-hint/', $source ) === 1 ) )
		$hinted[] = $script;
}

foreach( $pageForms as $script ) {

	$source = $comments( $read( $script ) );
	$forms = preg_match_all( "/(createElement\(\s*'form'\s*\)|adminUi\.el\(\s*'form')/", $source );

	// The form of the login is the template's, and its script draws none; every form a script draws is held by the browser to nothing
	if( $forms > 0 && substr_count( $source, 'noValidate = true' ) < $forms )
		$notNovalidate[] = $script;

	if( str_contains( $source, 'adminUi.fieldError(' ) === false || str_contains( $source, 'adminUi.clearFieldErrors(' ) === false )
		$unchecked[] = $script;
}

foreach( $pageTemplates as $template ) {

	$markup = (string) preg_replace( '/<!--.*?-->/s', '', $read( $template ) );

	preg_match_all( '/<form\b[^>]*>/', $markup, $formTags );
	foreach( $formTags[0] as $tag )
		if( str_contains( $tag, 'novalidate' ) === false )
			$notNovalidate[] = $template;

	// A control the browser checks, a dialog of the page's own, a bar and a button written into the markup
	if( preg_match( '/\srequired[\s>=]|\sminlength=|<dialog\b|nino-admin-actionbar|<button\b/', $markup ) === 1 )
		$ownControls[] = $template;
}

check( 'the scripts and templates of the login, the wizard and the recovery page draw no field, select or button of their own, and write no required, no minlength, no <dialog> and no bar'. ( $ownControls === [] ? '' : ' - '. implode( ', ', array_unique( $ownControls ) ) ), $ownControls === [] );
check( '...ask nothing with the browser\'s confirm(), alert() or prompt() and draw no dialog of their own: a question is the block\'s'. ( $browserAsks === [] ? '' : ' - '. implode( ', ', $browserAsks ) ), $browserAsks === [] );
check( '...every form they have is novalidate, in the template or by the script that draws it'. ( $notNovalidate === [] ? '' : ' - '. implode( ', ', array_unique( $notNovalidate ) ) ), $notNovalidate === [] );
check( '...the forms say what is wrong under the field with fieldError() and clear it again'. ( $unchecked === [] ? '' : ' - not '. implode( ', ', $unchecked ) ), $unchecked === [] );
check( '...name no class of a button or a bar, and write no hint of their own but the one of the choice of an application that is locked'. ( $hinted === [] ? '' : ' - '. implode( ', ', $hinted ) ), $hinted === [] );

$wizardScript = $comments( $read( '_admin/install/assets/script.js' ) );
check( 'the bar of the wizard is the block of the workbench: drawn by the script with actionBar(), with its line, Back as the button of the second kind and one main button; the template draws none', str_contains( $wizardScript, 'adminUi.actionBar(' ) === true
	&& preg_match( "/kind\s*:\s*'secondary'.*?id\s*:\s*'install-back'/s", $wizardScript ) === 1 && substr_count( $wizardScript, "kind : 'primary'" ) === 1 && str_contains( $read( '_admin/install/templates/page-wizard.tpl' ), 'actionbar' ) === false );
check( '...the language of every page is a picker of the blocks - a button of the kind of a link - at the top right, and a page outside the workbench carries the scope root on its body, so that the blocks of a dialog are drawn as they are in the workbench',
	str_contains( $comments( $read( '_admin/assets/pagetext.js' ) ), "kind : 'link'" ) === true && array_filter( [ '_admin/templates/page-recovery.tpl', '_admin/install/templates/page-wizard.tpl', '_admin/install/templates/page-locked.tpl' ], fn( string $t ): bool => str_contains( $read( $t ), '<body class="nino-admin">' ) === false || str_contains( $read( $t ), 'id="page-language-mount"' ) === false ) === [] );
check( '...every step of the wizard and every section of the recovery page names itself by a heading or a legend and keeps its explanation behind the (?) of it: sectionHelp() is called where a card is drawn', substr_count( $comments( $read( '_admin/install/assets/setup.js' ) ), 'sectionHelp(' ) >= 2
	&& str_contains( $comments( $read( '_admin/assets/recovery.js' ) ), 'sectionHelp(' ) === true && str_contains( $comments( $read( '_admin/install/assets/accounts.js' ) ), 'sectionHelp(' ) === true && str_contains( $comments( $read( '_admin/install/assets/finish.js' ) ), 'sectionHelp(' ) === true );
check( '...the session dialog of the shell is the dialog of the blocks: no <dialog> in the page of the workbench, and the script asks choiceDialog() for it', str_contains( $read( '_admin/templates/page-index.tpl' ), '<dialog' ) === false && str_contains( $read( '_admin/assets/script.js' ), 'adminUi.choiceDialog(' ) === true
	&& str_contains( $read( '_admin/assets/script.js' ), 'admin-session-dialog' ) === false );

/*	The targets of the pages outside the workbench, held by their rules: a link-button, a link in a row of buttons and the language select of the login are sized by the
	token of the small control, which is 24 px at least */
$outside = [
	'a link-button'												=> ':where(.nino-admin) .nino-admin-linkbutton',
	'a link in a row of buttons'					=> ':where(.nino-admin) .nino-admin-actions > a',
	'the language select of the login'		=> '#form-login #admin-localepicker',
];
$small = array_keys( array_filter( $outside, static fn( string $selector ): bool => str_contains( $sortRule( $selector ), 'var(--nino-admin-control-icon-small)' ) === false ) );

check( 'a link-button, a link in a row of buttons and the language select of the login are sized by the token of the small control - and the token is 24 px or more'. ( $small === [] ? '' : ' - not '. implode( ', ', $small ) ),
	$small === [] && $px( '--nino-admin-control-icon-small' ) >= 24 );

[ , , $wizardStray ] = $strays( $bare( $read( '_admin/install/assets/style.css' ) ), [] );
check( 'the stylesheet of the wizard names type, weight and space only through the tokens'. ( $wizardStray === [] ? '' : ' - '. implode( '; ', array_slice( $wizardStray, 0, 6 ) ) ), $wizardStray === [] );

// --- the panels of the kernel that have gone over to the guide: Backups, Config, Maintenance, Language, Translations, Log, Requests, Dashboard ---

/*	The forms and lists of these eight, and of Routes and Navigations, keep to what the guide asks of a panel, held by structure: the bar of a form or a list is the block's and its
	one main button is the block's too, no sentence stands open over or under a field, a date is written by the one helper, a language is named by the
	one block, and the stylesheets of the panels that still have one name type, weight and space through the tokens. The list grows: the patch that
	brings another panel over adds its script here	*/
$barred = [
	'_admin/Nino/Modules/Backups/assets/admin.js',
	'_admin/Nino/Modules/Config/assets/admin.js',
	'_nino/Nino/Modules/Maintenance/assets/admin.js',
	'_admin/Nino/Modules/Language/assets/admin.js',
	'_admin/Nino/Modules/Language/assets/translations.js',
	'_nino/Nino/Modules/Form/assets/admin.js',
	'_admin/Nino/Modules/Routes/assets/admin.js',
	'_admin/Nino/Modules/Users/assets/admin.js',
	'_nino/Nino/Modules/Navigation/assets/admin.js',
	'_admin/Nino/Modules/Images/assets/slots.js',
	'_admin/Nino/Modules/Images/assets/favicon.js',
	'_admin/Nino/Modules/Elements/assets/admin.js',
	'_admin/Nino/Modules/Elements/assets/types.js',
	'_admin/Nino/Modules/Text/assets/keys.js',
];

$withoutBar = [];
$byHandAgain = [];
$hinted = [];

foreach( $barred as $script ) {

	// Without the comments of both kinds: a comment may say the word
	$source = (string) preg_replace( '~^\s*//.*$~m', '', $bare( $read( $script ) ) );

	if( str_contains( $source, 'adminUi.actionBar(' ) === false )
		$withoutBar[] = $script;

	if( preg_match( '/className\s*=\s*[\'"][^\'"]*nino-admin-(actionbar|btn-primary|btn-danger|back-link)|classList\.add\(\s*[\'"]nino-admin-btn-(primary|danger)|listActions\(|formToolbar\(/', $source ) === 1 )
		$byHandAgain[] = $script;

	// The Requests panel keeps its cards, which say what an entry holds as quiet text; no other of them has a line of hint of its own
	if( str_contains( $script, '/Form/' ) === false && preg_match( '/nino-admin-hint|adminUi\.hint\(/', $source ) === 1 )
		$hinted[] = $script;
}

check( 'the forms and lists that have gone over draw their bar with actionBar()'. ( $withoutBar === [] ? '' : ' - not '. implode( ', ', $withoutBar ) ), $withoutBar === [] );
$unchecked = [];

foreach( [ '_admin/Nino/Modules/Config/assets/admin.js', '_nino/Nino/Modules/Maintenance/assets/admin.js', '_admin/Nino/Modules/Language/assets/admin.js', '_admin/Nino/Modules/Language/assets/translations.js', '_admin/Nino/Modules/Images/assets/slots.js', '_admin/Nino/Modules/Images/assets/favicon.js', '_admin/Nino/Modules/Elements/assets/types.js' ] as $script ) {
	// The Elements script has no form to say it of: the record that holds its fields is novalidate (pinned with the record), and the script checks its fields itself
	if( str_contains( $bare( $read( $script ) ), 'noValidate = true' ) === false )
		$unchecked[] = $script;
}

check( 'the forms that have gone over are checked by the panel, never by the browser: each carries novalidate'. ( $unchecked === [] ? '' : ' - not '. implode( ', ', $unchecked ) ), $unchecked === [] );
check( '...and name no bar, main button or danger button class of their own, nor listActions()'. ( $byHandAgain === [] ? '' : ' - '. implode( ', ', $byHandAgain ) ), $byHandAgain === [] );
check( '...and write no open sentence of their own: what a field or a section does is behind its (?)'. ( $hinted === [] ? '' : ' - '. implode( ', ', $hinted ) ), $hinted === [] );

$dated = [
	'_admin/Nino/Modules/Backups/assets/admin.js',
	'_admin/Nino/Modules/Dashboard/assets/admin.js',
	'_admin/Nino/Modules/Logs/assets/admin.js',
	'_nino/Nino/Modules/Form/assets/admin.js',
	'_admin/Nino/Modules/Images/assets/favicon.js',
];

$ownDates = [];
$noHelper = [];

foreach( $dated as $script ) {

	$source = $bare( $read( $script ) );

	if( preg_match( '/toLocale(Date|Time)?String|Intl\.DateTimeFormat|toISOString|\.slice\(\s*0\s*,\s*1[06]\s*\)/', $source ) === 1 )
		$ownDates[] = $script;

	if( str_contains( $source, 'adminUi.dateText(' ) === false )
		$noHelper[] = $script;
}

$shellScripts = $read( '_admin/Admin.php' );

check( 'a date of the panels that show one is written by dateText() and by no formatting of the browser'. ( $ownDates === [] && $noHelper === [] ? '' : ' - '. implode( ', ', array_merge( $ownDates, $noHelper ) ) ), $ownDates === [] && $noHelper === [] );
check( '...which is a block of the design system itself, loaded with it before the shell and every panel', preg_match( '/^\t\tdateText : function\(/m', $bare( $read( '_admin/assets/Nino.admin.js' ) ) ) === 1
	&& strpos( $shellScripts, "'/_admin/assets/Nino.admin.js'," ) !== false && strpos( $shellScripts, "'/_admin/assets/script.js'," ) !== false && strpos( $shellScripts, "'/_admin/assets/Nino.admin.js'," ) < strpos( $shellScripts, "'/_admin/assets/script.js'," ) );

$unnamed = [];

foreach( [ '_admin/Nino/Modules/Language/assets/admin.js', '_admin/Nino/Modules/Language/assets/translations.js' ] as $script ) {

	$source = $bare( $read( $script ) );

	if( str_contains( $source, 'adminUi.localeName(' ) === false || preg_match( '/\blocale\.name\b|\bentry\.name\b/', $source ) === 1 )
		$unnamed[] = $script;
}

check( 'a language of the Language panel is named by localeName(), never by the name the server sends or by its code alone'. ( $unnamed === [] ? '' : ' - '. implode( ', ', $unnamed ) ), $unnamed === [] );
check( 'the Translations tab is built from the blocks of a form: the file, the code field and the select, and no card of its own', str_contains( $bare( $read( '_admin/Nino/Modules/Language/assets/translations.js' ) ), 'adminUi.fileField(' ) === true
	&& str_contains( $bare( $read( '_admin/Nino/Modules/Language/assets/translations.js' ) ), 'adminUi.codeField(' ) === true && str_contains( $bare( $read( '_admin/Nino/Modules/Language/assets/translations.js' ) ), 'adminUi.selectField(' ) === true
	&& preg_match( '/admin-translation|admin-step-number|nino-admin-card|<h2>/', $bare( $read( '_admin/Nino/Modules/Language/assets/translations.js' ) ) ) === 0 );
check( 'the Dashboard has the head the shell draws for every list: its panel does not answer head() false', str_contains( $bare( $read( '_admin/Nino/Modules/Dashboard/Admin/Admin.php' ) ), 'function head()' ) === false );

$sheeted = [ '_admin/Nino/Modules/Dashboard/assets/admin.css', '_admin/Nino/Modules/Images/assets/admin.css', '_admin/Nino/Modules/Text/assets/admin.css', '_admin/Nino/Modules/Features/assets/admin.css', '_admin/Nino/Modules/Routes/assets/admin.css', '_admin/Nino/Modules/Users/assets/admin.css' ];
$untoken = [];

foreach( $sheeted as $sheet ) {
	[ , , $stray ] = $strays( $bare( $read( $sheet ) ), [] );

	foreach( $stray as $found )
		$untoken[] = $sheet. ': '. $found;
}

$unshipped = array_values( array_filter( $sheeted, static fn( string $sheet ): bool => str_contains( $read( dirname( $sheet, 2 ). '/Admin/Admin.php' ), "'/assets/admin.css'" ) === false ) );

check( 'every one of those stylesheets is named by the assets() of its panel, which is what puts it in the bundle'. ( $unshipped === [] ? '' : ' - not '. implode( ', ', $unshipped ) ), $unshipped === [] );
check( 'the stylesheets of the panels that have gone over name type, weight and space only through the tokens'. ( $untoken === [] ? '' : ' - '. implode( '; ', array_slice( $untoken, 0, 6 ) ) ), $untoken === [] );

// --- Routes and Navigations: the build the guide asks of a list, a form and an address ---------------------------

/*	The two scripts are held by the lists above (bar, list, form, no open sentence). What is held here is what is theirs alone: the
	choice of a block for a tick, an icon and a language, the address of every view, no stylesheet of their own and no question
	of the browser's. Held by structure - the call of the block, never a word	*/
$routing = [ '_admin/Nino/Modules/Routes/assets/admin.js', '_nino/Nino/Modules/Navigation/assets/admin.js' ];
$ticked = [];
$iconless = [];
$unaddressed = [];
$native = [];

foreach( $routing as $script ) {

	$source = (string) preg_replace( '~^\s*(//|\*|/\*).*$~m', '', $bare( $read( $script ) ) );

	if( preg_match( '/type\s*=\s*[\'"]checkbox|nino-admin-checkbox-field|nino-admin-switch\b/', $source ) === 1 )
		$ticked[] = $script;

	if( str_contains( $source, 'adminUi.iconButton(' ) === false || preg_match( '/[↑↓×↗]/u', $source ) === 1 )
		$iconless[] = $script;

	// The Routes panel moves by its records, which write the address of a person's own move (router.go()); the panel keeps it true and asks before it is left
	if( str_contains( $source, 'router.set(' ) === false || str_contains( $source, 'router.href(' ) === false || ( str_contains( $source, 'router.go(' ) === false && str_contains( $script, '/Routes/' ) === false ) || str_contains( $source, 'router.leave(' ) === false )
		$unaddressed[] = $script;

	if( preg_match( '/\b(window|wn)\.(confirm|alert|prompt)\(|(?<![\w.])(alert|prompt|confirm)\(/', $source ) === 1 || str_contains( $source, 'adminUi.confirm(' ) === false )
		$native[] = $script;
}

check( 'Routes and Navigations draw no tick of their own: a yes or no is the switch, several of a set the checklist'. ( $ticked === [] ? '' : ' - '. implode( ', ', $ticked ) ), $ticked === [] );
check( '...an icon in a row is the block\'s, with a name, and no arrow or cross character stands for one'. ( $iconless === [] ? '' : ' - '. implode( ', ', $iconless ) ), $iconless === [] );
check( '...every view has an address: the router is told it, links to it, moves by it and is asked before it is left'. ( $unaddressed === [] ? '' : ' - '. implode( ', ', $unaddressed ) ), $unaddressed === [] );
check( '...a question is the block\'s, never the browser\'s'. ( $native === [] ? '' : ' - '. implode( ', ', $native ) ), $native === [] );

$routesScript = (string) preg_replace( '~^\s*(//|\*|/\*).*$~m', '', $bare( $read( '_admin/Nino/Modules/Routes/assets/admin.js' ) ) );

check( 'the values of every language of a route - name, title and address - are rows of localeRows(), the description follows the working language and says so', substr_count( $routesScript, 'adminUi.localeRows(' ) >= 3
	&& str_contains( $routesScript, 'adminUi.localeBadge(' ) === true && preg_match( '/workLocale\.follow\(\s*\'routes\'/', $routesScript ) === 1 && str_contains( $routesScript, 'adminUi.checklist(' ) === true && str_contains( $routesScript, 'adminUi.switchField(' ) === true );

$withStyle = array_values( array_filter( [ '_nino/Nino/Modules/Navigation' ], static fn( string $dir ): bool => is_file( $root. '/'. $dir. '/assets/admin.css' ) === true
	|| str_contains( $read( $dir. '/Admin/Admin.php' ), "'/assets/admin.css'" ) === true ) );

check( 'Navigations ships no stylesheet of its own: what it draws is the blocks\' and the design system\'s'. ( $withStyle === [] ? '' : ' - '. implode( ', ', $withStyle ) ), $withStyle === [] );
check( 'Routes ships one - the name of a page and its addresses in the table - and the stylesheet is bundled by the assets() of the panel', is_file( $root. '/_admin/Nino/Modules/Routes/assets/admin.css' ) === true && str_contains( $read( '_admin/Nino/Modules/Routes/Admin/Admin.php' ), "'/assets/admin.css'" ) === true );
check( 'the Routes panel is the standard directory of its pages with the record of a page over it, a second record for the pages of features and the list of those; it draws no form, no bar of its own and no back link', str_contains( $routesScript, 'adminUi.directory(' ) === true && substr_count( $routesScript, 'adminUi.record(' ) === 2
	&& str_contains( $routesScript, 'adminUi.list(' ) === true && str_contains( $routesScript, "createElement('form')" ) === false && str_contains( $routesScript, 'adminUi.contextBar(' ) === false );
// --- the Images panel and its two tabs are built of the blocks, and every action of them is said as the guide says it ---------------

/*	The Images panel is the standard directory of the slots with the record of one slot over it - everything in the record is saved with
	its Save, what is wrong stands at the field -, the Image Slots tab a directory of its own with the
	record of one slot, a dialog of a form for a new slot and the scan as a view of its own, the Favicon tab a form with the colour block and the file block. Held by structure: which block
	draws a part, and that no part is drawn by hand, asked with the browser's dialogs or styled with a number	*/
$images = [
	'_admin/Nino/Modules/Images/assets/admin.js'		=> [ 'adminUi.directory(', 'adminUi.record(', 'adminUi.imageFrame(', 'adminUi.readLine(', 'adminUi.localeRows(', 'adminUi.fileField(', 'adminUi.confirm(' ],
	'_admin/Nino/Modules/Images/assets/slots.js'		=> [ 'adminUi.directory(', 'adminUi.record(', 'adminUi.formDialog(', 'adminUi.numberField(', 'adminUi.textField(', 'adminUi.checkField(', 'adminUi.confirm(', 'adminUi.say(' ],
	'_admin/Nino/Modules/Images/assets/favicon.js'	=> [ 'adminUi.color(', 'adminUi.fileField(', 'adminUi.confirm(', 'adminUi.dateText(', 'adminUi.sectionHelp(' ],
];

$unblocked = [];
$browser = [];
$bareFields = [];

foreach( $images as $script => $blocks ) {

	$source = (string) preg_replace( '~^\s*//.*$~m', '', $bare( $read( $script ) ) );

	foreach( $blocks as $block ) {
		if( str_contains( $source, $block ) === false )
			$unblocked[] = $script. ': '. $block;
	}

	if( preg_match( '/\b(?:wn|window)\.(?:alert|confirm|prompt)\(|\bcreateElement\(\s*\'(?:label|input|select|textarea)\'\s*\)|formToolbar\(|\.type\s*=\s*\'file\'|nino-admin-field-image-msg/', $source ) === 1 )
		$browser[] = $script;

	if( preg_match( '/\bhint\s*:|\.className\s*=\s*\'nino-admin-hint/', $source ) === 1 )
		$bareFields[] = $script;
}

check( 'the three scripts of the Images panel draw with the blocks the guide names for each task'. ( $unblocked === [] ? '' : ' - not '. implode( ', ', $unblocked ) ), $unblocked === [] );
check( '...and ask with no dialog of the browser, build no label, input or select by hand, no bare file input, no toolbar of the old build and no line of the image message of the old build'. ( $browser === [] ? '' : ' - '. implode( ', ', $browser ) ), $browser === [] );
check( '...and put the sentence of no field under it: the help is the option of its block'. ( $bareFields === [] ? '' : ' - '. implode( ', ', $bareFields ) ), $bareFields === [] );

$imagesSource = $bare( $read( '_admin/Nino/Modules/Images/assets/admin.js' ) );

check( 'the Images panel draws no bar, no Save and no form of its own: the record has them', str_contains( $imagesSource, 'actionBar(' ) === false && str_contains( $imagesSource, "createElement('form')" ) === false && str_contains( $imagesSource, "'submit'" ) === false );
check( '...and nothing is saved by leaving a field: an alt text and a file wait for the Save of the record, so the script listens for no blur and no change of a control to send a request', preg_match( '/addEventListener\(\s*\'(?:blur|input)\'/', $imagesSource ) === 0 );

$faviconSource = $bare( $read( '_admin/Nino/Modules/Images/assets/favicon.js' ) );

check( 'Undo and Reset of the favicon are asked about as the guide asks for what is overwritten - the set that stands is not kept by Undo, and Reset takes the kept one with it - in development as well', preg_match_all( '/adminUi\.confirm\(\s*\'destructive\'/', $faviconSource ) === 2 && preg_match_all( '/adminUi\.confirm\(\s*\'big\'/', $faviconSource ) === 0 );
check( '...and the colour fields are the colour block, not a text field of their own', preg_match_all( '/adminUi\.color\(/', $faviconSource ) === 1 && str_contains( $faviconSource, 'maxLength = 7' ) === true && str_contains( $faviconSource, "type = 'text'" ) === false );

$faviconSheet = $bare( $read( '_admin/Nino/Modules/Images/assets/favicon.css' ) );
[ , , $faviconStray ] = $strays( $faviconSheet, [] );

check( 'the stylesheet of the Favicon tab is named by its tab, and names type, weight and space only through the tokens'. ( $faviconStray === [] ? '' : ' - '. implode( '; ', array_slice( $faviconStray, 0, 6 ) ) ), $faviconStray === [] && str_contains( $read( '_admin/Nino/Modules/Images/Favicon/Favicon.php' ), "'/assets/favicon.css'" ) === true );

// --- the Elements panel and the Element Types tab are built of the blocks, and every view has an address ------------------------------

/*	The two scripts are held by the lists above (bar, list, no hand-built control, errors at the field, no open sentence; novalidate for the Element Types
	tab - the form of an element is the record's). What is held here is what is theirs alone: the
	block that draws each kind of field, no language switch of their own - the language is the workbench's and the form follows it -, no
	control of the browser's own kind, no character for an icon, an address for every view that is written, moved by and asked about
	before it is left, and no stylesheet that restyles a block. Held by structure - the call of the block, never a word	*/
$elementsPanel = [
	'_admin/Nino/Modules/Elements/assets/admin.js'	=> [ 'adminUi.switchField(', 'adminUi.selectField(', 'adminUi.textareaField(', 'adminUi.codeField(', 'adminUi.fileField(', 'adminUi.dateTime(', 'adminUi.stringList(', 'adminUi.elementList(', 'adminUi.accordion(', 'adminUi.fillsButton(', 'adminUi.localeBadge(', 'adminUi.contextBar(', 'adminUi.directory(', 'adminUi.record(', 'adminUi.confirm(' ],
	'_admin/Nino/Modules/Elements/assets/types.js'	=> [ 'adminUi.selectField(', 'adminUi.checklist(', 'adminUi.numberField(', 'adminUi.switchField(', 'adminUi.iconButton(', 'adminUi.formDialog(', 'adminUi.confirm(', 'adminUi.fieldHelp(', 'adminUi.sectionTitle(' ],
];

$unblocked = [];
$ownKinds = [];
$unaddressed = [];

foreach( $elementsPanel as $script => $blocks ) {

	$source = (string) preg_replace( '~^\s*(//|\*|/\*).*$~m', '', $bare( $read( $script ) ) );

	foreach( $blocks as $block ) {
		if( str_contains( $source, $block ) === false )
			$unblocked[] = $script. ': '. $block;
	}

	// A language switch of the panel's own, the old pair of radios, a bare file input, the browser's dialogs, and the characters that stood for an icon
	if( preg_match( '/localeSelect\(|type\s*=\s*\'(?:radio|file)\'|nino-admin-field-radio|\b(?:wn|window)\.(?:alert|confirm|prompt)\(|[↑↓✕]/u', $source ) === 1 )
		$ownKinds[] = $script;

	if( str_contains( $source, 'router.set(' ) === false || str_contains( $source, 'router.go(' ) === false || str_contains( $source, 'router.leave(' ) === false || str_contains( $source, "router.word('new')" ) === false )
		$unaddressed[] = $script;
}

check( 'the Elements panel and the Element Types tab draw with the blocks the guide names for each task'. ( $unblocked === [] ? '' : ' - not '. implode( ', ', $unblocked ) ), $unblocked === [] );
check( '...with no language switch of their own, no radios, no bare file input, no dialog of the browser and no character for an icon'. ( $ownKinds === [] ? '' : ' - '. implode( ', ', $ownKinds ) ), $ownKinds === [] );
check( '...and every view has an address - the new one is the word @new, which no element or type can be called - that is written, moved by and asked before it is left'. ( $unaddressed === [] ? '' : ' - '. implode( ', ', $unaddressed ) ), $unaddressed === [] );

$elementsSource = (string) preg_replace( '~^\s*(//|\*|/\*).*$~m', '', $bare( $read( '_admin/Nino/Modules/Elements/assets/admin.js' ) ) );

check( 'the form of an element follows the language the workbench edits content in, and shows it in its bar', preg_match( '/workLocale\.follow\(\s*\'elements\'/', $elementsSource ) === 1 && str_contains( $elementsSource, 'adminUi.localeBadge(' ) === true && str_contains( $elementsSource, 'workLocale.set(' ) === false );

$typesSource = (string) preg_replace( '~^\s*(//|\*|/\*).*$~m', '', $bare( $read( '_admin/Nino/Modules/Elements/assets/types.js' ) ) );

check( 'the label of a field of a type is at the left of it like every label: no placeholder stands for a name, and the question for a deletion asks for the identifier to be typed', preg_match( '/placeholder\s*:\s*text\(\s*\'\/_admin\/types\/placeholder\/(?!options)/', $typesSource ) === 0
	&& preg_match( '/typed\s*:\s*uri/', $typesSource ) === 1 );

$elementsSheet = $bare( $read( '_admin/Nino/Modules/Elements/assets/admin.css' ) );

check( 'the stylesheet of the Elements panel restyles no block: it names the ids of its own views only, and no number for type, weight or space', preg_match( '/^(?!#elements-form|#types-form|#types-fields|\s|\/|@|\}|$)/m', $elementsSheet ) === 0 );
// --- the Text panel and its Keys tab: the groups, the language, the one way of saving, the key in a view of its own ------------------

/*	The two tabs draw their groups with the list of the workbench and give each an address; neither has a switch of the language of its own - the
	language is the workbench's, which both follow and show as the pill of the bar; a key of the Text Keys tab is edited in the record over the table of its row, which is the bar's one Save, renamed in a dialog over it and made in the same record, each asking as the guide asks.
	Held by structure - the call of the block, never a word	*/
$textTabs = [ '_admin/Nino/Modules/Text/assets/admin.js', '_admin/Nino/Modules/Text/assets/keys.js', '_admin/Nino/Modules/Text/assets/textkeys.js' ];
$ownLanguage = [];
$nativeAsk = [];
$unaddressed = [];

foreach( $textTabs as $script ) {

	$source = (string) preg_replace( '~^\s*(//|\*|/\*).*$~m', '', $bare( $read( $script ) ) );

	if( str_contains( $source, 'localeSelect(' ) === true || preg_match( '/createElement\(\s*\'select\'\s*\)/', $source ) === 1 )
		$ownLanguage[] = $script;

	if( preg_match( '/\b(window|wn)\.(confirm|alert|prompt)\(|(?<![\w.])(alert|prompt|confirm)\(/', $source ) === 1 )
		$nativeAsk[] = $script;

	if( $script !== $textTabs[2] && ( str_contains( $source, 'router.href(' ) === false || str_contains( $source, 'router.go(' ) === false || ( $script === $textTabs[1] && str_contains( $source, 'router.leave(' ) === false ) || preg_match( '/workLocale\.follow\(\s*\'(text|keys)\'/', $source ) !== 1 || str_contains( $source, 'adminUi.localeBadge(' ) === false ) )
		$unaddressed[] = $script;
}

check( 'neither tab of the Text panel has a switch of a language of its own, and none asks with the browser\'s dialogs'. ( $ownLanguage === [] && $nativeAsk === [] ? '' : ' - '. implode( ', ', array_merge( $ownLanguage, $nativeAsk ) ) ), $ownLanguage === [] && $nativeAsk === [] );
check( '...both follow the language of the workbench by their name, show it as the pill of the bar, and give every view an address that the router is told, links to, moves by and asks before leaving'. ( $unaddressed === [] ? '' : ' - '. implode( ', ', $unaddressed ) ), $unaddressed === [] );

$textSource = (string) preg_replace( '~^\s*(//|\*|/\*).*$~m', '', $bare( $read( '_admin/Nino/Modules/Text/assets/admin.js' ) ) );
$keysSource = (string) preg_replace( '~^\s*(//|\*|/\*).*$~m', '', $bare( $read( '_admin/Nino/Modules/Text/assets/keys.js' ) ) );
$partsSource = (string) preg_replace( '~^\s*(//|\*|/\*).*$~m', '', $bare( $read( '_admin/Nino/Modules/Text/assets/textkeys.js' ) ) );

check( 'the Text Keys tab is the standard directory of the keys of a row with the record of one key over it, and renames in a dialog of the blocks', str_contains( $keysSource, 'adminUi.directory(' ) === true && str_contains( $keysSource, 'adminUi.record(' ) === true
	&& str_contains( $keysSource, 'adminUi.formDialog(' ) === true && preg_match( '/createElement\(\s*\'(table|tr|td)\'\s*\)/', $keysSource ) === 0 );
check( 'the fields of both are the blocks of the workbench - a line, several lines, the switch, the select and the textfills of the field - and the text of a field that is not an editor is no field of the panel\'s own',
	str_contains( $partsSource, 'adminUi.textField' ) === true && str_contains( $partsSource, 'adminUi.textareaField' ) === true && str_contains( $partsSource, 'adminUi.fillsButton(' ) === true && str_contains( $partsSource, 'adminUi.fieldError(' ) === true
	&& str_contains( $keysSource, 'adminUi.switchField(' ) === true && str_contains( $keysSource, 'adminUi.selectField(' ) === true && preg_match( '/createElement\(\s*\'(label|input|textarea|button)\'\s*\)/', $partsSource.$keysSource.$textSource ) === 0 );

// --- the Features panel: one table for every tab, the count of a tab a chip, an address for a feature, a toast and a question for a switch -----------

/*	Held by structure - the call of the block, never a word: the tabs are the block's and each carries its count as the chip of the workbench, not
	as a number in its label; a feature's view has an address the router is told, links to, moves by and is asked before it is left; a switch asks
	with the block and says what went well with the toast, never as a line of its own; the form of the Settings tab of a feature's own panel is
	novalidate, has the bar of the blocks and is saved by the panel's own request	*/
$featuresSource = (string) preg_replace( '~^\s*(//|\*|/\*).*$~m', '', $bare( $read( '_admin/Nino/Modules/Features/assets/admin.js' ) ) );
$featuresTab = (string) preg_replace( '~^\s*(//|\*|/\*).*$~m', '', $bare( $read( '_admin/Nino/Modules/Features/assets/settings.js' ) ) );

check( 'the four tabs of the Features panel, and the two of a feature\'s view, are the tabs block, each of the four with its count as the chip of the workbench and never as a number in its label', substr_count( $featuresSource, 'adminUi.tabs(' ) === 2
	&& str_contains( $featuresSource, 'nino-admin-tab-badge' ) === true && preg_match( '/\'\s*\(\'\s*\+\s*counts/', $featuresSource ) === 0 );
check( 'every tab is the one table of the workbench, its rows have their actions through the block of the row, and the way on to an application is a link', substr_count( $featuresSource, 'adminUi.table(' ) === 1
	&& str_contains( $featuresSource, 'table( {' ) === true && preg_match( '/createElement\(\s*\'(table|tr|td|ul|li)\'\s*\)/', $featuresSource ) === 0 );
check( 'the view of a feature has an address: the router is told it, links to it, moves by it and is asked before it is left', str_contains( $featuresSource, 'router.set(' ) === true && str_contains( $featuresSource, 'router.href(' ) === true
	&& str_contains( $featuresSource, 'router.go(' ) === true && str_contains( $featuresSource, 'router.leave(' ) === true && str_contains( $featuresSource, 'router.current(' ) === true );
check( 'a switch asks with the block, says what went well with the toast, and writes no success line of its own, nor a question of the browser\'s', str_contains( $featuresSource, 'adminUi.confirm(' ) === true && str_contains( $featuresSource, 'adminUi.say(' ) === true
	&& preg_match( '/_said\b|\'features-note\'|\b(window|wn)\.(confirm|alert|prompt)\(/', $featuresSource ) === 0 );
check( 'the Settings tab of a feature\'s own panel is a form that is novalidate, has the bar of the blocks, is checked and saved by the panel\'s own code, and builds no field of its own', substr_count( $featuresTab, '.noValidate = true' ) === 1
	&& str_contains( $featuresTab, 'adminUi.actionBar(' ) === true && str_contains( $featuresTab, 'features._save(' ) === true && str_contains( $featuresTab, 'features._renderSettings(' ) === true
	&& preg_match( "/createElement\\(\\s*'(label|input|select|textarea|button)'\\s*\\)/", $featuresTab ) === 0 );

// --- the pieces the work surfaces draw with: the icons --------------------------------------------------------

/*	Held by structure: the icon table of the script is the list of the kernel, and is listed, name for name, in the panel recipe	*/
preg_match( '/const ICONS = \{\n(.*?)\n\t\};/s', $read( '_admin/assets/Nino.admin.js' ), $table );
$drawn = array_map( static fn( string $line ): string => trim( explode( ' :', trim( $line ), 2 )[0], "'" ), explode( "\n", $table[1] ?? '' ) );
$recipe = $read( 'docs/recipes/admin-panel.md' );
$unlisted = array_values( array_filter( $drawn, static fn( string $name ): bool => $name === '' || str_contains( $recipe, '`'. $name. '`' ) === false ) );

check( 'the icons a component may name are the table of the script, name for name', $drawn !== [] && array_diff( $drawn, \Nino\Components::ICONS ) === [] && array_diff( \Nino\Components::ICONS, $drawn ) === [] );
check( 'every icon of the table of the script is listed in the panel recipe'. ( $unlisted === [] ? '' : ' - '. implode( ', ', $unlisted ) ), count( $drawn ) > 60 && $unlisted === [] );

// --- an error code is the end of a text key: one form in every place that holds it to a form ------------------------

/*	Held by structure: a script of the workbench that reads a code of a server answer for the sentence '/_admin/error/<code>' holds it to letters, digits, underscores and
	hyphens (a hyphen is what the sentences of the packages of a theme have), and the same form stands in \Nino\Elements::refuse()	*/
$narrow = [];

foreach( $scripts as $script )
	if( preg_match( '#/\^\[a-z\]\[a-z0-9_\]\*\$/\.test\(\s*\w+\.code#', $read( $script ) ) === 1 )
		$narrow[] = $script;

check( 'no script of the workbench holds an error code to the form without the hyphen'. ( $narrow === [] ? '' : ' - '. implode( ', ', $narrow ) ), $narrow === [] && substr_count( $read( '_admin/assets/Nino.admin.js' ), '/^[a-z][a-z0-9_-]*$/.test( body.code )' ) === 1 );
check( '...and the register of the elements takes the same form for a code of a refusal, whole', str_contains( $read( '_nino/Nino/Elements/Elements.php' ), "preg_match( '/^[a-z][a-z0-9_-]*$/D', \$code )" ) === true );

// --- the chapter is linked and its links land ----------------------------------------------------------

$chapter = $read( 'docs/admin-ui.md' );

/*	The anchors of a document's headings, as guide-smoke.php reads them	*/
$prose = (string) preg_replace( '/^```.*?^```[^\n]*$/ms', '', $chapter );
preg_match_all( '/^#{1,6}[ \t]+(.+?)[ \t]*$/m', $prose, $headings );

$anchors = [];

foreach( $headings[1] as $heading )
	$anchors[] = str_replace( ' ', '-', (string) preg_replace( '/[^\p{L}\p{N} _-]/u', '', mb_strtolower( $heading, 'UTF-8' ) ) );

preg_match_all( '/\]\(#([^)\s]+)\)/', $prose, $own );

$dead = array_values( array_diff( array_unique( $own[1] ), $anchors ) );

check( 'the chapter has links within itself, and each lands on a heading'. ( $dead === [] ? '' : ' - not '. implode( ', ', $dead ) ), $own[1] !== [] && $dead === [] );
check( 'the agent guide and the panel recipe link to the chapter', str_contains( $read( 'AGENTS.md' ), '(docs/admin-ui.md)' ) === true && str_contains( $read( 'docs/recipes/admin-panel.md' ), '(../admin-ui.md)' ) === true );

// The head, the foot and the frame of a page, and the line round a box, each have a word of the workbench in both languages: which word, the text files say. The last two
// categories of a block the kernel lists are the head and the foot
$words = static function( string $locale ) use ( $read ): array {
	preg_match_all( "/'\\[\\[(\\/_admin\\/common\\/word\\/[a-z-]+)\\]\\]'\\s*=>\\s*'((?:[^'\\\\]|\\\\.)*)'/", $read( '_admin/text/'. $locale. '.php' ), $found, PREG_SET_ORDER );
	return array_column( $found, 2, 1 );
};
$wordless = [];
$frameWords = [ 'de_DE' => $words( 'de_DE' ), 'en_US' => $words( 'en_US' ) ];

foreach( [ 'frame', 'frame-header', 'frame-footer', 'header', 'footer', 'border' ] as $word ) {

	foreach( $frameWords as $locale => $said )
		if( trim( $said['/_admin/common/word/'. $word] ?? '' ) === '' )
			$wordless[] = $locale. ' '. $word;

	// Each language says it in words of its own
	if( ( $frameWords['de_DE']['/_admin/common/word/'. $word] ?? '' ) === ( $frameWords['en_US']['/_admin/common/word/'. $word] ?? '' ) )
		$wordless[] = 'both languages alike: '. $word;
}

// The categories of a block that are a side of a page say the word the head and the foot of a page have in the same language
foreach( $frameWords as $locale => $said )
	foreach( [ 'header', 'footer' ] as $side )
		if( ( $said['/_admin/common/word/'. $side] ?? '' ) !== ( $said['/_admin/common/word/frame-'. $side] ?? '' ) )
			$wordless[] = $locale. ' '. $side. ' is not frame-'. $side;

check( 'the head, the foot and the frame of a page have a word of the workbench in both languages, each language its own, and the categories header and footer of a block - the last two the kernel lists - say the word of the head and of the foot'. ( $wordless === [] ? '' : ' - not '. implode( ', ', $wordless ) ),
	$wordless === [] && array_slice( \Nino\Blocks::CATEGORIES, -2 ) === [ 'header', 'footer' ] );

// --- the directory and the record ----------------------------------------------------------------------

/*	What the chapter "Directory and record" names of the two blocks is what the blocks have: every option of its tables is one the block reads, and every kind
	of cell the table draws is one the chapter names. The chapter is read by its tables and by the names in code - no sentence of it is compared	*/
$guide		= $read( 'docs/admin-ui.md' );
$blocks		= $read( '_admin/assets/Nino.admin.js' );

preg_match( '/^## Directory and record\n(.*?)(?=^## |\z)/ms', $guide, $chapter );
$chapterText = $chapter[1] ?? '';

/*	The options a table of the chapter names in its first column, in code: each is read by the block as options.<name>	*/
$named = static function( string $heading ) use ( $chapterText ): array {

	preg_match( '/^### '. preg_quote( $heading, '/' ). '$(.*?)(?=^### |\z)/ms', $chapterText, $part );
	$names = [];

	preg_match_all( '/^\| (`[^|]+?`)(?: \|)/m', $part[1] ?? '', $cells );

	foreach( $cells[1] as $cell ) {
		preg_match_all( '/`([a-zA-Z]+)/', $cell, $in );
		foreach( $in[1] as $name )
			$names[$name] = true;
	}

	return array_keys( $names );
};

$directoryOptions = $named( 'The directory' );
$recordOptions = $named( 'The record' );
$unread = [];

foreach( [ 'directory' => $directoryOptions, 'record' => $recordOptions ] as $block => $names )
	foreach( $names as $name )
		if( in_array( $name, [ 'Option', 'What' ], true ) === false && str_contains( $blocks, 'options.'. $name ) === false && str_contains( $blocks, '.'. $name. ' ' ) === false && str_contains( $blocks, 'options.category.'. $name ) === false && str_contains( $blocks, 'options.danger.'. $name ) === false && str_contains( $blocks, 'options.directory.'. $name ) === false )
			$unread[] = $block. ' '. $name;

check( 'every option the guide names for the directory and for the record is one that the block reads'. ( $unread === [] ? '' : ' - not '. implode( ', ', $unread ) ), count( $directoryOptions ) > 10 && count( $recordOptions ) > 10 && $unread === [] );

preg_match( '/^### The directory$(.*?)(?=^### |\z)/ms', $chapterText, $directoryText );
preg_match( '/_cell : function\( column, row \) \{(.*?)\n\t\t\},/s', $blocks, $cellBody );
preg_match_all( "/case '([a-z]+)'/", $cellBody[1] ?? '', $cases );
$unsaid = array_values( array_filter( array_unique( $cases[1] ), static fn( string $kind ): bool => str_contains( $directoryText[1] ?? '', '`'. $kind. '`' ) === false ) );

check( 'every kind of cell the table draws is one the guide names for the directory'. ( $unsaid === [] ? '' : ' - not '. implode( ', ', $unsaid ) ), $cases[1] !== [] && $unsaid === [] );

check( 'the dialog of a record is the one dialog that has a cross: no panel script asks choiceDialog() for one',
	array_filter( $scripts, static fn( string $script ): bool => preg_match( '/choiceDialog\(\s*\{[^}]*\bclose\s*:/s', $bare( $read( $script ) ) ) === 1 && $script !== '_admin/assets/Nino.admin.js' && str_contains( $script, '.cache/' ) === false ) === [] );

$none = [];
ninoDone( $none );
