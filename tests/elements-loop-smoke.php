<?php
declare(strict_types=1);

/**
 *	Nino
 *	elements-loop-smoke.php	Contract test for the service that draws a loop of elements, \Nino\Modules\Elements::loop(),
 *													rounds(), markContext() and drawMarked(), through components of the test that call it:
 *
 *														A. The rounds: the element of the context, the fills of each round, the numbers, the tokens of an outer
 *															 loop, and the context that goes on as it is
 *														B. The ids of the components: left out in every depth, kept outside the loop, and left out for a
 *															 component that is added in the same request
 *														C. The budget: all loops inside each other draw ROUNDS rounds and say so once, a loop beside them has its own,
 *															 and a loop that has nothing left does not ask for its elements
 *														D. The mark: the value of the field of each round, '' and null, the values that are seen, the mark of an
 *															 inner loop, and the token that goes to nobody below
 *														E. The language of a round
 *														F. loop(): the type, the query and the sort of a call, the notes in the log and their cap
 *
 *	Usage: php tests/elements-loop-smoke.php
 */

require __DIR__. '/harness.php';

ninoWarnings();

/**
 *	A project with the types the test draws and the components that call the service
 *
 *	@param		string		$locale				The language of the page
 *
 *	@return 	array										$appData
 */
function loopSite( string $locale = 'de_DE' ): array {

	$appData = ninoSandbox( 'elements-loop' );
	$appData['./nino/locales/current'] = $locale;
	$appData['/nino/modules'] = [ '\\Nino\\Modules\\Elements' ];

	$put = static function( string $type, array $model, array $global, array $locales ) use ( &$appData ): void {
		\Nino\Filesystem::putFileContent( $appData, '/elements/'. $type. '.php', [ 'model' => $model, '*' => [ '*' => [] ] + $global ] + $locales );
	};

	$put( 'cards', [ 'title' => [ 'type' => 'string', 'locale' => true ], 'category' => [ 'type' => 'string' ] ],
		[ 'c1' => [ 'category' => 'Bau' ], 'c2' => [ 'category' => 'Fenster' ], 'c3' => [ 'category' => 'Bau' ], 'c4' => [ 'category' => 'Ä[x]"<b>' ] ],
		[ 'de_DE' => [ 'c1' => [ 'title' => 'Holz' ], 'c2' => [ 'title' => 'Glas' ], 'c3' => [ 'title' => 'Stein' ], 'c4' => [ 'title' => 'Nur deutsch' ] ],
		  'en_US' => [ 'c1' => [ 'title' => 'Wood' ], 'c2' => [ 'title' => 'Glass' ], 'c3' => [ 'title' => 'Stone' ] ] ] );
	$put( 'tags', [ 'title' => [ 'type' => 'string', 'locale' => true ] ], [ 't1' => [], 't2' => [] ],
		[ 'de_DE' => [ 't1' => [ 'title' => 'Neu' ], 't2' => [ 'title' => 'Beliebt' ] ], 'en_US' => [ 't1' => [ 'title' => 'New' ], 't2' => [ 'title' => 'Popular' ] ] ] );

	$put( 'pairs', [ 'title' => [ 'type' => 'string', 'locale' => true ], 'summary' => [ 'type' => 'string', 'locale' => true ] ], [ 'p1' => [] ],
		[ 'de_DE' => [ 'p1' => [ 'title' => 'Nur Deutsch' ] ], 'en_US' => [ 'p1' => [ 'summary' => 'Only English' ] ] ] );

	foreach( [ 'many' => 30, 'big' => 999 ] as $type => $count ) {

		$rows = [];

		for( $i = 0; $i < $count; $i++ )
			$rows['r'. $i] = [ 'title' => 'R'. $i ];

		$put( $type, [ 'title' => [ 'type' => 'string', 'locale' => true ] ], array_map( static fn(): array => [], $rows ), [ 'de_DE' => $rows ] );
	}

	\Nino\Html::init( $appData );
	\Nino\Modules\Elements::init( $appData );

	$string = static fn( string $label ): array => [ 'type' => 'string', 'default' => '', 'label' => $label ];

	// The loop: each round in a tag that says its mark and its lang, then what the children drew
	\Nino\Components::addComponent( $appData, 'probe-loop', [
		'label' => 'Loop', 'in' => [ 'page' ], 'offers' => [ 'page' ], 'through' => true, 'children' => 'nodes', 'template' => '',
		'attributes' => [ 'query' => $string( 'Query' ), 'sort' => $string( 'Sort' ), 'offset' => $string( 'Offset' ), 'limit' => $string( 'Limit' ) ],
	], static function( array &$appData, array $args, string $content, array $context ): string {

		$html = '';

		foreach( \Nino\Modules\Elements::loop( $appData, '', $args, (array) $context['children'], $context ) as $round )
			$html .= '<r m="'. ( $round['mark'] ?? '-' ). '"'. ( $round['lang'] === '' ? '' : ' lang="'. \Nino\Components::escape( $round['lang'] ). '"' ). '>'. $round['html']. '</r>';

		return $html;
	} );

	// The same, drawn from elements it asks for itself: what the service does for a loop that has its own query
	\Nino\Components::addComponent( $appData, 'probe-rounds', [
		'label' => 'Rounds', 'in' => [ 'page' ], 'offers' => [ 'page' ], 'through' => true, 'children' => 'nodes', 'template' => '',
		'attributes' => [ 'limit' => $string( 'Limit' ) ],
	], static function( array &$appData, array $args, string $content, array $context ): string {

		$html = '';
		$elements = \Nino\Modules\Elements::queryLoop( $appData, [ $args['source'], 'limit' => (int) $args['limit'] ], true );

		foreach( \Nino\Modules\Elements::rounds( $appData, $args['source'], $elements, null, (array) $context['children'], $context ) as $round )
			$html .= '<r e="'. ( $round['element']['.uri'] ?? '' ). '">'. $round['html']. '</r>';

		return $html;
	} );

	// The same with a shape: the elements of two types, or of one, and each round of the type, the element and the model of its own
	\Nino\Components::addComponent( $appData, 'probe-shaped', [
		'label' => 'Shaped', 'in' => [ 'page' ], 'offers' => [ 'page' ], 'through' => true, 'children' => 'nodes', 'template' => '',
		'attributes' => [ 'kind' => $string( 'Kind' ), 'through' => $string( 'Through' ) ],
	], static function( array &$appData, array $args, string $content, array $context ): string {

		$elements = $args['kind'] === 'many'
			? \Nino\Modules\Elements::queryLoop( $appData, [ '/many', 'limit' => 30 ], true )
			: array_merge( \Nino\Modules\Elements::queryLoop( $appData, [ '/cards', 'sort' => 'title', 'limit' => 2 ], true ), \Nino\Modules\Elements::queryLoop( $appData, [ '/tags', 'sort' => 'title' ], true ) );

		// The type of each element is its own and the model has two fields that no type has, one of them a field of html
		$shape = static function( array $element, int $index ) use ( &$appData ): array {

			$type = '/'. explode( '/', (string) $element['.uri'] )[1];

			return [ $type, $element + [ 'shaped' => 'S'. $index, 'rich' => '<em>e</em>' ], \Nino\Elements::getElementModel( $appData, $type ) + [ 'shaped' => [ 'type' => 'string' ], 'rich' => [ 'type' => 'string', 'html' => true ] ] ];
		};

		$html = '';

		foreach( \Nino\Modules\Elements::rounds( $appData, '', $elements, null, (array) $context['children'], $context, $shape, $args['through'] === '1' ) as $round )
			$html .= '<r m="'. ( $round['mark'] ?? '-' ). '" e="'. ( $round['element']['shaped'] ?? '' ). '">'. $round['html']. '</r>';

		return $html;
	} );

	// The one end of a mark and the other
	\Nino\Components::addComponent( $appData, 'probe-mark', [
		'label' => 'Mark', 'in' => [ 'page' ], 'offers' => [ 'page' ], 'through' => true, 'children' => 'nodes', 'template' => '',
		'attributes' => [ 'by' => $string( 'Field' ) ],
	], static function( array &$appData, array $args, string $content, array $context ): string {

		$drawn = \Nino\Modules\Elements::drawMarked( $appData, (array) $context['children'], \Nino\Modules\Elements::markContext( $context, $args['by'] ) );

		return '<m>'. $drawn['html']. '</m><seen>'. json_encode( $drawn['seen'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ). '</seen>';
	} );

	// What a component sees of the context
	\Nino\Components::addComponent( $appData, 'probe-ctx', [ 'label' => 'Context', 'in' => [ 'page' ], 'attributes' => [ 'token' => $string( 'Token' ) ] ],
		static function( array &$appData, array $args, string $content, array $context ): string {

			$fills = (array) $context['fills'];

			return '<ctx>'. json_encode( [
				'place' => $context['place'], 'depth' => $context['depth'], 'scope' => $context['scope'], 'template' => $context['template'],
				'element' => is_array( $context['element'] ) === true ? [ $context['element']['uri'], $context['element']['id'], array_keys( $context['element']['model'] ) ] : null,
				'mark' => $fills[\Nino\Modules\Elements::MARK] ?? null, 'outer' => $fills['[[outer]]'] ?? null, 'title' => $fills['[[title]]'] ?? null, 'id' => $fills['[[.id]]'] ?? null,
			], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ). '</ctx>';
		} );

	// A box with an id of its own and a text of the field of the round
	\Nino\Components::addComponent( $appData, 'probe-box', [ 'label' => 'Box', 'in' => [ 'page' ], 'offers' => [ 'page' ], 'attributes' => [ 'id' => [ 'type' => 'id', 'default' => '', 'label' => 'Id' ] ] ],
		static fn( array &$appData, array $args, string $content, array $context ): string => '<aside id="'. $args['id']. '">'. $content. '</aside>' );
	\Nino\Components::addComponent( $appData, 'probe-text', [ 'label' => 'Text', 'in' => [ 'page' ], 'source' => 'text', 'template' => '<s>[[value]]</s>' ] );

	return $appData;
}

/**
 *	A source drawn the way a page draws it
 *
 *	@param		array 		&$appData			(reference)
 *	@param		string		$source
 *	@param		array			$context
 *
 *	@return 	string
 */
function loopDraw( array &$appData, string $source, array $context = [] ): string {

	$notes = [];

	return \Nino\Components::render( $appData, \Nino\Markup::parse( $source, \Nino\Components::containers( $appData ), $notes ), $context + [ 'template' => 'page-x' ] );
}

/**
 *	The text of the errors one call raised, level and message
 *
 *	@param		array 		&$appData			(reference)
 *	@param		string		$source
 *	@param		string		&$html				(reference) What was drawn
 *
 *	@return 	array										[ [ level, message ], ... ]
 */
function loopErrors( array &$appData, string $source, ?string &$html = null ): array {

	$run = static function() use ( &$appData, $source, &$html ): void {
		$html = loopDraw( $appData, $source );
	};

	return ninoErrors( $run );
}

$sentence = 'Elements: a loop and the loops inside it drew 20000 rounds - they draw no further one';

// --- A. The rounds -----------------------------------------------------------

echo "A. The rounds\n";

$site = loopSite();
$title = '[probe-text .title]';

check( 'a loop draws its children once for each element, sorted, in the language of the page',
	loopDraw( $site, '[probe-loop /cards sort="title"]'. $title. '[/probe-loop]' ) === '<r m="-"><s>Glas</s></r><r m="-"><s>Holz</s></r><r m="-"><s>Nur deutsch</s></r><r m="-"><s>Stein</s></r>' );

check( 'offset and limit cut what is asked',
	loopDraw( $site, '[probe-loop /cards sort="title" offset="1" limit="2"]'. $title. '[/probe-loop]' ) === '<r m="-"><s>Holz</s></r><r m="-"><s>Nur deutsch</s></r>' );

check( 'a query selects: the elements with the value, and a type nobody has is a loop with nothing in it',
	loopDraw( $site, '[probe-loop /cards query="category=Bau" sort="title"]'. $title. '[/probe-loop]' ) === '<r m="-"><s>Holz</s></r><r m="-"><s>Stein</s></r>' );

$round = loopDraw( $site, '[probe-loop /tags sort="title"][probe-ctx][/probe-loop]' );
check( 'the context of a round: the place of the loop, the scope and the template stay, the depth is one deeper, the element is [ uri, id, element, model ], the fills are those of the element and none is the token',
	$round === '<r m="-"><ctx>{"place":"probe-loop","depth":1,"scope":"","template":"page-x","element":["/tags",0,["title"]],"mark":null,"outer":null,"title":"Beliebt","id":"0"}</ctx></r>'
	. '<r m="-"><ctx>{"place":"probe-loop","depth":1,"scope":"","template":"page-x","element":["/tags",1,["title"]],"mark":null,"outer":null,"title":"Neu","id":"1"}</ctx></r>' );

check( 'the number of a round starts at 0 in every loop, the element of the inner loop wins in it and the outer one is back when it is done',
	loopDraw( $site, '[probe-loop /tags sort="title"][probe-text .title][probe-loop /cards limit="1" sort="title"][probe-ctx][/probe-loop][probe-ctx][/probe-loop]' )
	=== '<r m="-"><s>Beliebt</s><r m="-"><ctx>{"place":"probe-loop","depth":2,"scope":"","template":"page-x","element":["/cards",0,["title","category"]],"mark":null,"outer":null,"title":"Glas","id":"0"}</ctx></r><ctx>{"place":"probe-loop","depth":1,"scope":"","template":"page-x","element":["/tags",0,["title"]],"mark":null,"outer":null,"title":"Beliebt","id":"0"}</ctx></r>'
	. '<r m="-"><s>Neu</s><r m="-"><ctx>{"place":"probe-loop","depth":2,"scope":"","template":"page-x","element":["/cards",0,["title","category"]],"mark":null,"outer":null,"title":"Glas","id":"0"}</ctx></r><ctx>{"place":"probe-loop","depth":1,"scope":"","template":"page-x","element":["/tags",1,["title"]],"mark":null,"outer":null,"title":"Neu","id":"1"}</ctx></r>' );

check( 'the tokens of a loop around are fills of the round, and the tokens of the round win over them',
	loopDraw( $site, '[probe-rounds /tags limit="1"][probe-ctx][/probe-rounds]', [ 'fills' => [ '[[outer]]' => 'O', '[[title]]' => 'T' ] ] )
	=== '<r e="/tags/t1"><ctx>{"place":"probe-rounds","depth":1,"scope":"","template":"page-x","element":["/tags",0,["title"]],"mark":null,"outer":"O","title":"Neu","id":"0"}</ctx></r>' );

check( 'rounds() draws elements that were asked for elsewhere: the model is the one of the type, the round says the element it drew, and the place is the one of the caller',
	str_contains( loopDraw( $site, '[probe-rounds /cards limit="2"][probe-ctx][/probe-rounds]' ), '"element":["/cards",1,["title","category"]]' ) === true
	&& substr_count( loopDraw( $site, '[probe-rounds /cards limit="2"][probe-ctx][/probe-rounds]' ), '<r e="/cards/c' ) === 2 );

$errors = loopErrors( $site, '[probe-shaped][probe-ctx][probe-text .shaped][/probe-shaped]', $html );
check( 'rounds() with a shape draws each round with the type, the element and the model of the shape: the type of each round is its own, the model has the field of the shape, and the number is the index of the element - and no model is taken from the type of the call, which is \'\'',
	$errors === [] && substr_count( $html, '"element":["/cards",' ) === 2 && substr_count( $html, '"element":["/tags",' ) === 2
	&& str_contains( $html, '"element":["/cards",0,["title","category","shaped","rich"]]' ) === true && str_contains( $html, '"element":["/cards",1,["title","category","shaped","rich"]]' ) === true
	&& str_contains( $html, '"element":["/tags",2,["title","shaped","rich"]]' ) === true && str_contains( $html, '"element":["/tags",3,["title","shaped","rich"]]' ) === true
	&& str_contains( $html, '<s>S0</s>' ) === true && str_contains( $html, '<s>S3</s>' ) === true );

check( '...and the fills of a round are those of the shaped element and model: the field of html of the shape is not escaped',
	str_contains( loopDraw( $site, '[probe-shaped]f[[shaped]][[rich]][/probe-shaped]' ), '<r m="-" e="S0">fS0<em>e</em></r><r m="-" e="S1">fS1<em>e</em></r>' ) === true );

check( '...and the number of the round is the fill [[.id]] of it, the index of the element',
	str_contains( loopDraw( $site, '[probe-shaped]i[[.id]][/probe-shaped]' ), '<r m="-" e="S0">i0</r><r m="-" e="S1">i1</r><r m="-" e="S2">i2</r><r m="-" e="S3">i3</r>' ) === true );

check( 'a loop with no element draws nothing, and the elements of a type the project does not have are none', loopDraw( $site, '[probe-loop /cards query="category=Nichts"]x[/probe-loop]' ) === '' && loopDraw( $site, '[probe-rounds /nothing]x[/probe-rounds]' ) === '' );

ninoWarnings();

// --- B. The ids --------------------------------------------------------------

echo "\nB. The ids of the components\n";

$site = loopSite();

check( 'a component of a loop carries no id: there would be one in the page for each round - and the id outside the loop stays',
	loopDraw( $site, '[probe-box id="outside"]o[/probe-box][probe-loop /tags][probe-box id="inside"]i[/probe-box][/probe-loop]' )
	=== '<aside id="outside">o</aside><r m="-"><aside id="">i</aside></r><r m="-"><aside id="">i</aside></r>' );

check( '...in every depth below the loop, in a loop inside a loop too',
	loopDraw( $site, '[probe-loop /tags limit="1"][probe-loop /tags limit="1"][probe-box id="deep"][probe-box id="deeper"]i[/probe-box][/probe-box][/probe-loop][/probe-loop]' )
	=== '<r m="-"><r m="-"><aside id=""><aside id="">i</aside></aside></r></r>' );

$notes = [];
$nodes = \Nino\Markup::parse( '[probe-box id="a"][probe-box id="b"]i[/probe-box][/probe-box]', \Nino\Components::containers( $site ), $notes );
check( 'unid() hands a feature with a loop of its own the nodes without the ids, in every depth',
	\Nino\Components::render( $site, \Nino\Modules\Elements::unid( $site, $nodes ), [ 'template' => 'page-x' ] ) === '<aside id=""><aside id="">i</aside></aside>' );

\Nino\Components::addComponent( $site, 'probe-late', [ 'label' => 'Late', 'in' => [ 'page' ], 'offers' => [ 'page' ], 'attributes' => [ 'id' => [ 'type' => 'id', 'default' => '', 'label' => 'Id' ] ] ],
	static fn( array &$appData, array $args, string $content, array $context ): string => '<late id="'. $args['id']. '">'. $content. '</late>' );

check( 'a component added after the first loop of the request is known to the next one: its id is left out, too',
	loopDraw( $site, '[probe-loop /tags limit="2"][probe-late id="y"]i[/probe-late][/probe-loop]' ) === '<r m="-"><late id="">i</late></r><r m="-"><late id="">i</late></r>' );

// --- C. The budget -----------------------------------------------------------

echo "\nC. The budget\n";

$site = loopSite();
$html = '';
$errors = loopErrors( $site, '[probe-loop /many][probe-loop /many][probe-loop /many]x[/probe-loop][/probe-loop][/probe-loop]', $html );
check( 'three loops of 30 inside each other draw 20000 rounds in all - and the one sentence is said, as a warning',
	substr_count( $html, '<r' ) === 20000 && $errors === [ [ E_USER_WARNING, $sentence ] ] );

$html = '';
$errors = loopErrors( $site, '[probe-loop /many]x[/probe-loop]', $html );
check( 'a loop beside them is no part of the budget: it draws its 30 rounds and the sentence is not said a second time', substr_count( $html, '<r' ) === 30 && $errors === [] );

$site = loopSite();
$html = '';
$errors = loopErrors( $site, '[probe-shaped kind="many"][probe-loop /many][probe-loop /many]x[/probe-loop][/probe-loop][/probe-shaped]', $html );
check( 'the rounds of a shape count in the budget of the loops inside each other: a loop of 30 shaped rounds with two loops of 30 inside draws 20000 rounds in all, the shaped ones among them, and the sentence is said once',
	substr_count( $html, '<r' ) === 20000 && $errors === [ [ E_USER_WARNING, $sentence ] ] );

$site = loopSite();
$html = '';
$errors = loopErrors( $site, '[probe-loop /many][probe-shaped kind="many" through="1"][probe-shaped kind="many"]x[/probe-shaped][/probe-shaped][/probe-loop]', $html );
check( '...in every depth, shaped rounds inside shaped rounds and with the mark passed through as well',
	substr_count( $html, '<r' ) === 20000 && $errors === [ [ E_USER_WARNING, $sentence ] ] );

$site = loopSite();
$html = '';
$errors = loopErrors( $site, '[probe-loop /many limit="20"][probe-loop /big]x[/probe-loop][/probe-loop]', $html );
check( 'rounds that fit the budget exactly are drawn all and nothing is said', substr_count( $html, '<r' ) === 20000 && $errors === [] );

$site = loopSite();
$html = '';
$errors = loopErrors( $site, '[probe-loop /many limit="20"][probe-loop /big]x[/probe-loop][probe-loop /many query="title=nobody"]y[/probe-loop][/probe-loop]', $html );
check( 'a loop that comes when the budget is spent says so before it asks for its elements, even where there are none: the sentence, once',
	substr_count( $html, '<r' ) === 20000 && $errors === [ [ E_USER_WARNING, $sentence ] ] );

$site = loopSite();
$html = '';
$errors = loopErrors( $site, '[probe-loop /many limit="20"][probe-loop /big]x[/probe-loop][probe-loop /nothing]y[/probe-loop][/probe-loop]', $html );
check( '...and it asks for nothing then: the type the project does not have is noted as unreadable each time it is asked for, in 19 of the 20 rounds, and not in the last, where the budget is spent',
	substr_count( $html, '<r' ) === 20000 && count( array_filter( $errors, static fn( array $error ): bool => $error[0] === E_USER_NOTICE ) ) === 19 && array_values( array_filter( $errors, static fn( array $error ): bool => $error[0] === E_USER_WARNING ) ) === [ [ E_USER_WARNING, $sentence ] ] );

$site = loopSite();
$html = '';
$errors = loopErrors( $site, '[probe-loop /big][probe-loop /big]x[/probe-loop][/probe-loop]', $html );
check( 'the budget is counted before a round is drawn: 999 rounds that draw 999 inside each are cut where the 20000th is - and the sentence is said once',
	substr_count( $html, '<r' ) === 20000 && $errors === [ [ E_USER_WARNING, $sentence ] ] );

// --- D. The mark -------------------------------------------------------------

echo "\nD. The mark\n";

$site = loopSite();
$marked = loopDraw( $site, '[probe-mark by="category"][probe-loop /cards sort="title"]'. $title. '[/probe-loop][/probe-mark]' );
check( 'a loop below a mark says the value of the field of each round: escaped, a [ as an entity, the quote and the tag of it too',
	str_contains( $marked, '<m><r m="Fenster"><s>Glas</s></r><r m="Bau"><s>Holz</s></r><r m="Ä&#91;x]&quot;&lt;b&gt;"><s>Nur deutsch</s></r><r m="Bau"><s>Stein</s></r></m>' ) === true );
check( '...and the values it saw are the list of the mark, in the order of the rounds, as often as they are', str_ends_with( $marked, '<seen>["Fenster","Bau","Ä&#91;x]&quot;&lt;b&gt;","Bau"]</seen>' ) === true );

check( 'a field the elements do not have is the mark \'\' - not null - and no value is seen',
	loopDraw( $site, '[probe-mark by="nothing"][probe-loop /tags sort="title"]x[/probe-loop][/probe-mark]' ) === '<m><r m="">x</r><r m="">x</r></m><seen>[]</seen>' );

check( 'a loop with no mark above has none: null, and nothing is seen where no list is open', loopDraw( $site, '[probe-loop /tags limit="1"]x[/probe-loop]' ) === '<r m="-">x</r>' );
check( 'a mark that names no field marks nothing', loopDraw( $site, '[probe-mark by=""][probe-loop /tags limit="1"]x[/probe-loop][/probe-mark]' ) === '<m><r m="-">x</r></m><seen>[]</seen>' );

check( 'a token in the context of a loop with no mark above marks it, and a list that nobody opened collects nothing',
	loopDraw( $site, '[probe-loop /cards limit="1" sort="title"]x[/probe-loop]', [ 'fills' => [ \Nino\Modules\Elements::MARK => 'category' ] ] ) === '<r m="Fenster">x</r>'
	&& loopDraw( $site, '[probe-mark by="category"][probe-loop /tags]x[/probe-loop][/probe-mark]' ) === '<m><r m="">x</r><r m="">x</r></m><seen>[]</seen>' );

check( 'the token goes to nobody below: the loop inside a round of a marked loop has no mark, and a component of the round does not see the token',
	loopDraw( $site, '[probe-mark by="category"][probe-loop /cards limit="1" sort="title"][probe-loop /tags limit="1"]x[/probe-loop][probe-ctx][/probe-loop][/probe-mark]' )
	=== '<m><r m="Fenster"><r m="-">x</r><ctx>{"place":"probe-loop","depth":2,"scope":"","template":"page-x","element":["/cards",0,["title","category"]],"mark":null,"outer":null,"title":"Glas","id":"0"}</ctx></r></m><seen>["Fenster"]</seen>' );

check( 'a component right below the mark, not in a round, sees the token',
	str_contains( loopDraw( $site, '[probe-mark by="category"][probe-ctx][/probe-mark]' ), '"mark":"category"' ) === true );

$nested = loopDraw( $site, '[probe-mark by="category"][probe-loop /cards limit="2" sort="title"][probe-mark by="title"][probe-loop /tags sort="title"]x[/probe-loop][/probe-mark][/probe-loop][/probe-mark]' );
check( 'a mark inside a mark has a list of its own - the titles of the loop it holds - and the outer list is the one of its own loop, with the value of the rounds that came after the inner mark',
	$nested === '<m><r m="Fenster"><m><r m="Beliebt">x</r><r m="Neu">x</r></m><seen>["Beliebt","Neu"]</seen></r><r m="Bau"><m><r m="Beliebt">x</r><r m="Neu">x</r></m><seen>["Beliebt","Neu"]</seen></r></m><seen>["Fenster","Bau"]</seen>' );

$through = '[probe-mark by="title"][probe-shaped through="%s"][probe-loop /tags sort="title"]x[/probe-loop][/probe-shaped][/probe-mark]';
$rounds = loopDraw( $site, sprintf( $through, '' ) );
$passed = loopDraw( $site, sprintf( $through, '1' ) );
check( 'rounds() with a shape marks its rounds as the loops do: the value of the field of each, in the list of the mark',
	str_contains( $rounds, '<r m="Glas" e="S0">' ) === true && str_ends_with( $rounds, '<seen>["Glas","Holz","Beliebt","Neu"]</seen>' ) === true );

$added = loopDraw( $site, '[probe-mark by="shaped"][probe-shaped]x[/probe-shaped][/probe-mark]' );
check( '...from the element the shape answers: a field only the shape adds is the mark of the round and is in the list',
	str_contains( $added, '<r m="S0" e="S0">' ) === true && str_ends_with( $added, '<seen>["S0","S1","S2","S3"]</seen>' ) === true );

check( '...and with the mark passed through the rounds are not marked and put nothing into the list, and the loop inside a round is the loop of the mark: it marks its rounds and the list holds theirs, once for each round',
	str_contains( $passed, '<r m="-" e="S0"><r m="Beliebt">x</r><r m="Neu">x</r></r>' ) === true && str_starts_with( $passed, '<m><r m="-" e="S0">' ) === true
	&& str_ends_with( $passed, '<seen>["Beliebt","Neu","Beliebt","Neu","Beliebt","Neu","Beliebt","Neu"]</seen>' ) === true );

check( '...and with nothing inside the rounds the list is empty',
	str_ends_with( loopDraw( $site, '[probe-mark by="title"][probe-shaped through="1"]x[/probe-shaped][/probe-mark]' ), '<seen>[]</seen>' ) === true );

check( 'a mark that names no field takes the mark of the one above from the loops below it: the field is its own or none',
	loopDraw( $site, '[probe-mark by="category"][probe-mark by=""][probe-loop /tags limit="1"]x[/probe-loop][/probe-mark][/probe-mark]' ) === '<m><m><r m="-">x</r></m><seen>[]</seen></m><seen>[]</seen>' );

check( 'the list is closed with the mark: a mark after another one starts empty',
	loopDraw( $site, '[probe-mark by="category"][probe-loop /cards limit="1" sort="title"]x[/probe-loop][/probe-mark][probe-mark by="category"][probe-loop /tags]x[/probe-loop][/probe-mark]' )
	=== '<m><r m="Fenster">x</r></m><seen>["Fenster"]</seen><m><r m="">x</r><r m="">x</r></m><seen>[]</seen>' );

// --- E. The language of a round ----------------------------------------------

echo "\nE. The language of a round\n";

$site = loopSite( 'en_US' );
check( 'an element that has no text in the language of the page and has all its text from one other has the lang attribute of that language, and the others have none',
	loopDraw( $site, '[probe-loop /cards sort="title"]'. $title. '[/probe-loop]' )
	=== '<r m="-"><s>Glass</s></r><r m="-" lang="de-DE"><s>Nur deutsch</s></r><r m="-"><s>Stone</s></r><r m="-"><s>Wood</s></r>' );
check( '...and on a page in the language of the elements there is none', str_contains( loopDraw( loopSite(), '[probe-loop /cards]x[/probe-loop]' ), 'lang=' ) === false );

// --- F. loop(): the call ------------------------------------------------------

echo "\nF. loop(): the type, the query and the sort of a call\n";

$site = loopSite();
$html = '';
$errors = loopErrors( $site, '[probe-loop /Cards]x[/probe-loop][probe-loop /cards query="category"]x[/probe-loop][probe-loop /cards sort="title;x"]x[/probe-loop][probe-loop /cards sort="title;x"]x[/probe-loop]', $html );
check( 'a type, a query and a sort that cannot be read are said in the log, once each, with the words of the call - and the loops with the first two are empty, the one with the sort is drawn unsorted',
	$errors === [
		[ E_USER_NOTICE, 'Elements: the type of elements "/Cards" is none - a call names it as /services - and the loop is empty' ],
		[ E_USER_NOTICE, 'Elements: the query "category" cannot be read - a loop with such a query is empty' ],
		[ E_USER_NOTICE, 'Elements: the sort "title;x" holds a character no field has - the elements are not sorted' ],
	] && substr_count( $html, '<r' ) === 8 );

$html = '';
$errors = loopErrors( $site, '[probe-loop /cards query="'. str_repeat( 'a=b&', 300 ). 'a=b"]x[/probe-loop][probe-loop /cards query="a=b&#13;"]x[/probe-loop]', $html );
check( 'a query longer than 1000 bytes or with a control character is none - and the words are shortened', $html === '' && count( $errors ) === 2 && str_contains( $errors[0][1], '"a=b&a=b&' ) === true );

$html = loopDraw( $site, '[probe-loop /_placeholder limit="2"]x[/probe-loop]' );
check( 'the type of the example elements the kernel brings is a type', substr_count( $html, '<r' ) === 2 );

$site = loopSite();
$source = '';

for( $i = 0; $i < 30; $i++ )
	$source .= '[probe-loop /Bad'. $i. ']x[/probe-loop]';

$errors = loopErrors( $site, $source );
check( 'no more than 20 notes are written to the log in a request', count( $errors ) === 20 && $errors[19][1] === 'Elements: the type of elements "/Bad19" is none - a call names it as /services - and the loop is empty' );

$html = '';
$errors = loopErrors( $site, '[probe-loop /many][probe-loop /many][probe-loop /many]x[/probe-loop][/probe-loop][/probe-loop]', $html );
check( 'the sentence of the budget is said after the 20 notes, too', $errors === [ [ E_USER_WARNING, $sentence ] ] && substr_count( $html, '<r' ) === 20000 );

// --- G. The functions called directly --------------------------------------

echo "\nG. The functions called directly\n";

$site = loopSite();
$notes = [];
$nodes = \Nino\Markup::parse( '[probe-text .title][probe-ctx]', \Nino\Components::containers( $site ), $notes );
$call = static fn( array $args, string $uri = '' ): array => [ $args + [ 'source' => '', 'query' => '', 'sort' => 'title', 'offset' => '0', 'limit' => '0' ], $uri ];

[ $args, $uri ] = $call( [], '/cards' );
check( 'loop() takes the type it is given for a call whose source is empty - the register hands it as \'\' - and a source of the call wins over it',
	count( \Nino\Modules\Elements::loop( $site, $uri, $args, $nodes, [] ) ) === 4 && count( \Nino\Modules\Elements::loop( $site, '/cards', [ 'source' => '/tags' ] + $args, $nodes, [] ) ) === 2 );

$errors = ninoErrors( static function() use ( &$site, $call, $nodes ): void {
	\Nino\Modules\Elements::loop( $site, '', $call( [ 'source' => '/cards', 'query' => "a=b\x01" ] )[0], $nodes, [] );
} );
check( 'a control character is all that is wrong with a query: the loop is empty and the log says so, the character as a ?',
	$errors === [ [ E_USER_NOTICE, 'Elements: the query "a=b?" cannot be read - a loop with such a query is empty' ] ] );

$errors = ninoErrors( static function() use ( &$site, $call, $nodes ): void {
	\Nino\Modules\Elements::loop( $site, '', $call( [ 'source' => '/cards', 'query' => '1x=b' ] )[0], $nodes, [] );
} );
check( 'a key of a query that is no name of a field is a note and a loop with nothing in it',
	$errors === [ [ E_USER_NOTICE, 'Elements: the query "1x=b" cannot be read - a loop with such a query is empty' ] ] );

$long = '/'. str_repeat( 'a', 100 );
$errors = ninoErrors( static function() use ( &$site, $call, $nodes, $long ): void {
	\Nino\Modules\Elements::loop( $site, '', $call( [ 'source' => $long. 'ä' ] )[0], $nodes, [] );
} );
check( 'the words of a note are 80 bytes at most and printable ascii',
	$errors === [ [ E_USER_NOTICE, 'Elements: the type of elements "'. substr( $long, 0, 80 ). '" is none - a call names it as /services - and the loop is empty' ] ]
	&& strlen( substr( $long, 0, 80 ) ) === 80 );

$errors = ninoErrors( static function() use ( &$site, $call, $nodes ): void {
	\Nino\Modules\Elements::loop( $site, '', $call( [ 'source' => '/ä' ] )[0], $nodes, [] );
} );
check( 'a character that is no printable ascii is a ? in the words of a note', $errors === [ [ E_USER_NOTICE, 'Elements: the type of elements "/??" is none - a call names it as /services - and the loop is empty' ] ] );

// The mark of a field, as the rounds write it
$marks = [];
$element = [ '.uri' => '/cards/z', 'long' => str_repeat( 'é', 130 ), 'pad' => "  x  ", 'yes' => true, 'no' => false, 'list' => [ 1 ], 'open' => 'a[b' ];

foreach( [ 'long', 'pad', 'yes', 'no', 'list', 'missing', 'open' ] as $field )
	$marks[$field] = \Nino\Modules\Elements::rounds( $site, '/cards', [ $element ], [], [], [ 'fills' => [ \Nino\Modules\Elements::MARK => $field ] ] )[0]['mark'];

check( 'the mark is the value cut at 120 characters, trimmed, true as 1 and false as 0, and nothing for what is no scalar or is not there; a [ is an entity',
	$marks === [ 'long' => str_repeat( 'é', 120 ), 'pad' => 'x', 'yes' => '1', 'no' => '0', 'list' => '', 'missing' => '', 'open' => 'a&#91;b' ] );

$cards = \Nino\Modules\Elements::queryLoop( $site, [ '/cards', 'sort' => 'title' ], true );
$round = \Nino\Modules\Elements::rounds( $site, '/cards', array_slice( $cards, 0, 1 ), [ 'only' => [ 'type' => 'string' ] ], $nodes, [] );
check( 'rounds() draws with the model it is given, not with the one of the type', str_contains( $round[0]['html'], '"element":["/cards",0,["only"]]' ) === true );

$round = \Nino\Modules\Elements::rounds( $site, '/cards', array_slice( $cards, 0, 1 ), null, $nodes, [] );
check( '...and takes the model of the type where it is given none', str_contains( $round[0]['html'], '"element":["/cards",0,["title","category"]]' ) === true );

// The language of a shaped round is that of the element and the model the shape answers
$site = loopSite( 'en_US' );
$pairs = \Nino\Modules\Elements::queryLoop( $site, [ '/pairs' ], true );
$pairModel = \Nino\Elements::getElementModel( $site, '/pairs' );
$langOf = static function( array $element, array $model ) use ( &$site ): string {
	return \Nino\Modules\Elements::rounds( $site, '', [ $element ], null, [], [], static fn(): array => [ '/pairs', $element, $model ] )[0]['lang'];
};
check( 'the lang of a shaped round is read with the model of the shape: with the model of the type an element that took one field of another language has none, and with a model that has no field of a language it has that language',
	$langOf( $pairs[0], $pairModel ) === '' && $langOf( $pairs[0], [] ) === 'de-DE' );

$both = [ 'title' => 'de-DE', 'summary' => 'de-DE' ];
$drawn = \Nino\Modules\Elements::rounds( $site, '', [ [ '.langs' => [] ] + $pairs[0], [ '.langs' => $both ] + $pairs[0] ], null, [], [],
	static fn( array $element, int $index ): array => [ '/pairs', [ '.langs' => $index === 0 ? $both : [] ] + $element, $pairModel ] );
check( '...and with the element the shape answers, not the one the round was asked with', array_column( $drawn, 'lang' ) === [ 'de-DE', '' ] );

// The shape is asked for the rounds the budget leaves, no more
// A site of its own: the budget it leaves spent is no budget of the checks below
$spent = loopSite();
$spent['./nino/loop/depth'] = 1;
$spent['./nino/loop/rounds'] = \Nino\Modules\Elements::ROUNDS - 10;
$calls = 0;
$many = \Nino\Modules\Elements::queryLoop( $spent, [ '/many' ], true );
$drawn = \Nino\Modules\Elements::rounds( $spent, '', $many, null, [], [], static function( array $element ) use ( &$calls ): array {
	$calls++;

	return [ '/many', $element, [ 'title' => [ 'type' => 'string' ] ] ];
} );
check( 'the shape is called once for each round the budget leaves and for no element beyond it: 10 rounds of 30 elements, 10 calls',
	count( $drawn ) === 10 && $calls === 10 );

// The list of the values that were seen
$site['./nino/loop/seen'] = [ 'outer' ];
\Nino\Modules\Elements::drawMarked( $site, $nodes, [] );
$kept = $site['./nino/loop/seen'] ?? null;
unset( $site['./nino/loop/seen'] );
\Nino\Modules\Elements::drawMarked( $site, $nodes, [] );
check( 'drawMarked() leaves the list that was open as it was, and no list where none was', $kept === [ 'outer' ] && array_key_exists( './nino/loop/seen', $site ) === false );

\Nino\Modules\Elements::rounds( $site, '/cards', $cards, null, [], [ 'fills' => [ \Nino\Modules\Elements::MARK => 'category' ] ] );
check( 'rounds() opens no list: where none is open nothing is collected', array_key_exists( './nino/loop/seen', $site ) === false );

// The language of an element that has some of its text from the language of the page and some from another
$site = loopSite( 'en_US' );
$pairs = \Nino\Modules\Elements::queryLoop( $site, [ '/pairs' ], true );
check( 'an element with a field taken from another language and a field of the language of the page has no one language: lang is \'\'',
	count( $pairs ) === 1 && ( $pairs[0]['.langs'] ?? null ) === [ 'title' => 'de-DE' ] && \Nino\Modules\Elements::rounds( $site, '/pairs', $pairs, null, [], [] )[0]['lang'] === '' );

ninoDone( $site );
