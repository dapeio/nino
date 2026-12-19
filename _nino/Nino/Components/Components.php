<?php
declare(strict_types=1);
/**
 *	Nino								A compact filesystembased php framework
 *	Components					The register of the components a template is written in, and the drawing of a tree of them
 *
 *	@package						Dape/Nino
 *	@author							David Perchermeier <mail@dape.io>
 *	@link								https://github.com/dapeio/nino
 */
namespace Nino {

	/**
	 *	Nino							A compact filesystembased php framework
	 *	Components				The register of the components and the drawing of a tree.
	 *
	 *										A component is described, not programmed: a schema names the
	 *										places it may stand in, the places it offers to what it holds,
	 *										the source of its value, its attributes, its looks and the
	 *										markup it is drawn as; code is for the component that computes
	 *										(a renderer). validate() says what a schema may hold, addComponent()
	 *										registers one, and render() draws the nodes \Nino\Markup read.
	 *
	 *										The schema, every key but label optional:
	 *
	 *											'label'			a text, or a locale => text map
	 *											'group'			a slug a tool offers the component under
	 *											'in'				the places it may stand in; 'page', 'flow' and 'loop' are the kernel's. A container that offers 'loop'
	 *																	says that its renderer copes with children that come from a loop, and a loop that names 'loop' in its
	 *																	own 'in' may stand in it: what stands in the loop is then what the container holds
	 *											'offers'		the places it offers to what it holds - present, even as [],
	 *																	makes it a container; its own name is always one of them
	 *											'once'			true: once in a container, which the caller of a tool enforces
	 *											'through'		true: a container that draws no element of its own, a loop or a filter, and its renderer draws what it holds
	 *																	(it needs 'offers' and 'children' => 'nodes'); what may stand in it is what the container it stands in
	 *																	allows, cut by what the loop lets in - but not where both name 'loop' (a place of the kernel)
	 *											'deep'			a container only: places it offers to every container of the flow below it, however deep, whether a loop stands
	 *																	between the containers or not ('page', 'flow' and 'loop' are the kernel's, no places for it)
	 *																	(a column of a row, a card in it: the place header of a header-wrap), except below a container
	 *																	of the flow that names it in its own 'in' - a part of its own, which keeps what it offers - and
	 *																	in that part's own flow. allowed() without a path does not know them, offer() and check() do
	 *											'block'			a container that stands in the page only: it is the root of a block, of the side of a page the word says,
	 *																	one of SIDES - page, header or footer. \Nino\Blocks reads the roots from here
	 *											'markup'		true: a container whose content is the markup of the page itself, no components. Who may write it is no rule of the
	 *																	register: offer() and check() name it with CODE_HTML and leave the decision to the caller
	 *											'logo'			true: the component draws the logo of the project and its source is an image: the root of a block that is a
	 *																	header or a footer may name the logo of the project as its first word
	 *											'menu'			the component draws a menu of the site, which a tool that asks where a page is linked from reads: [ 'attribute' => the
	 *																	name of an attribute - a choice or a string, whose default is a menu - that names the menu of a call, and the default
	 *																	is the menu where the call names none ] or [ 'name' => the menu it draws whatever the call says ]. A menu is a key
	 *																	of the menus of the project, a lower case word that may hold hyphens and underscores; menus() answers what a source draws
	 *											'source'		text, image, link or none (the default): what its first word is. A component whose source draws
	 *																	nothing draws nothing, and what it holds is not drawn either
	 *											'optional'	true: a container of a text that draws what it holds where its text is empty - a table whose rows
	 *																	come from a loop, or from a text; it draws nothing where it holds nothing as well
	 *											'format'		for a text: plain (the default), inline, lines or blocks; an attribute named
	 *																	format - a choice among them - says it for each call
	 *											'children'	'nodes': the register does not draw what the component holds, its renderer does
	 *											'attributes'	name => [ 'type' => choice|bool|int|string|text|image|link|id, 'default' => ..., ... ]
	 *											'looks'		the words of the one open axis; regular is always there, first
	 *											'labels'		look => text, or a locale => text map: what a tool shows for a look the
	 *																	schema names; a label of a word that is no look, or one that is no label, is left out
	 *											An attribute of a choice may carry 'labels' beside 'options': option => text or locale => text map, what
	 *											a tool shows for an option of the list; one of a word that is no option, or that is no label, is left out
	 *											'template'	the markup, or the name of a *.tpl file in the directory a feature gives
	 *											'icon'			for a tool: the name of an icon of ICONS, the one it draws beside the component; a name the table
	 *																	has not is the neutral one, NEUTRAL_ICON, and is said once in the log
	 *											'preview'		for a tool: one of PREVIEWS
	 *
	 *										The markup of a template has [[class]], [[value]], [[content]],
	 *										[[content:<name>]] (what the children of that name drew), [[id]],
	 *										[[lang]] and [[<attribute>]] for each attribute that is no class.
	 *										It is filled in one pass: what a value brings is never looked at
	 *										again, so a value never becomes a call or a fill, and nothing a
	 *										value holds is written as an entity to keep it from being one.
	 *										A renderer has the template filled for it by fill(), with tokens of its own.
	 *
	 *										Where a tree is drawn from: the context
	 *
	 *											[ 'template' => 'page-home', 'scope' => 'hero', 'place' => 'page', 'root' => '', 'element' => null, 'fills' => [], 'depth' => 0 ]
	 *
	 *										- the template whose words ~name reads, the id of the nearest
	 *										ancestor that has one - a call that has one itself reads its own words in
	 *										it - the place the nodes stand in, the outermost component they stand in (the
	 *										root: 'footer-wrap' for a menu in a column of a row of the foot, where the place is
	 *										'section-col'; '' for nodes that stand directly on the page - the children of a call
	 *										get the root of the context, or the name of the call where that is empty), the element
	 *										of a loop (the shape [ 'uri', 'id', 'element', 'model' ] has), the tokens of the loops the nodes stand
	 *										in ('fills', [ '[[token]]' => text ]: a textfill with no slash reads them before the
	 *										element, the call of a shortcode has them put into its arguments, and a string, a text, a link and the
	 *										fixed text of a component the text of the field - see _fills()) and how
	 *										deep the nodes are.
	 *
	 *										Two more keys are the register's own, for a preview (\Nino\Preview), and are there only
	 *										where the request holds a draft and asked for the trace (\Nino\Preview::trace()): 'trace', true where the drawing writes the comments that say
	 *										which node drew what - a context that says false turns it off, and one that says true is not
	 *										heard by a request that did not ask - and 'path', the position of the first node among
	 *										those of its template: '' for the tree of a file, a source or
	 *										a loop's round, null where the nodes are no part of a tree that has positions (what a shortcode
	 *										draws of its own). The comment of a call is <!--nino:n 0.1.0-->...<!--/nino:n-->, with the
	 *										template before the position where there is one (page-home:0.1.0), and the comment of the
	 *										value of a text source <!--nino:s ~title-->...<!--/nino:s-->. What stands in a comment is the
	 *										digits of a path, a word of a template and the source as it is written where that is a key
	 *										- never a character that ends a comment
	 *
	 *	@package					Dape/Nino
	 *	@author						David Perchermeier <mail@dape.io>
	 *	@link							https://github.com/dapeio/nino
	 */
	class Components {

		// Where the register keeps what it holds in $appData: the clean schemas by name in the order they were
		// registered, the renderers, the [[content:name]] each template names, the lists the methods named by an
		// attribute answered, what has been said in the log (once each), and the version
		public const string REGISTRY = './nino/register/components';
		public const string RENDERERS = './nino/register/renderers';
		public const string SLOTS = './nino/register/slots';
		public const string FILLS = './nino/register/fills';
		public const string OPTIONS = './nino/register/options';
		public const string NOTICED = './nino/register/noticed';
		public const string VERSION = './nino/register/version';

		// What the features that bring components have claimed: the groups by name - the feature, the words, the
		// tokens, whether the group has a standard part and the components in it - and the feature of every
		// name, see restore()
		public const string GROUPS = './nino/register/groups';
		public const string OWNERS = './nino/register/owners';

		// The hook that adds the looks a theme brings, see _looks()
		public const string LOOKS = '/nino/components/looks';

		// What a page of this request has said of its look and of its document: [ 'look' => the word of [page look="..."], 'scaffold' => true where the scaffold was drawn ], see
		// pageChoose(), pageDrawn() and pageClasses()
		public const string PAGE_REGISTER = './nino/register/page';

		// The hook that is asked for the standard part of a group before it goes into the style bundle, see
		// \Nino\Features::registerParts()
		public const string PARTS = '/nino/components/parts';

		// What a group may say of its tokens: how many of a component. FORM is the number of the form groups() gives a group in; it is part of what
		// the register's cache of a feature was written for, so that a file of another form is not served
		public const int TOKENS = 24;
		public const int FORM = 2;

		// The kinds of a token: what a theme may set as its value, see validValue() and written(). A token of the kind gradient takes none or one of
		// the two gradients of the page, GRADIENTS, and writes the writing that stands on it beside it, see siblings()
		public const array KINDS = [ 'space', 'text', 'length', 'number', 'time', 'choice', 'colour', 'font', 'gradient' ];

		// The words a token of the kind gradient takes: none, or the gradient of the page of that number
		public const array GRADIENTS = [ 'none', 'gradient-1', 'gradient-2' ];

		// The words a token of the kind colour and a token of the kind font take: each is written as the custom property of the brand of its name
		public const array COLOURS = [ 'ink', 'ink-quiet', 'accent', 'second', 'line', 'ground' ];
		// mono is the monospaced font of the brand: --brand-font-mono is a stack of its own in Nino.css, it does not follow the title as the text and the button do
		public const array FONTS = [ 'title', 'text', 'button', 'mono' ];

		// The words of the directions a look of a component may carry, in the order a list of them is kept in: the language of form it speaks, see directionsValid()
		public const array DIRECTIONS = [ 'clear', 'soft', 'sharp', 'editorial', 'fine', 'poster', 'playful', 'technical', 'classic', 'modern' ];

		// How many words a token of the kind choice has
		public const int CHOICES = 12;

		// The words of the attribute ground, which a feature's component may only say as a choice among them: the contract of the
		// grounds, which Nino.css answers for the class <name>--ground-<word> of every component alike; gradient-1 and gradient-2 are the gradients of the brand
		public const array GROUNDS = [ 'none', 'base', 'alt', 'tint', 'primary', 'dark', 'gradient-1', 'gradient-2' ];

		// What every element that has a ground is: the classes <name>--ground-<word> of the contract of the grounds in Nino.css, each of which
		// sets the roles of the brand (--brand-ink and the others) anew. A custom property that reads a role is worked out where it is set, so
		// that a token of the kind colour set on :root alone keeps the colour of :root under a ground; groundedRule() sets each such token on
		// this selector as well. :where() gives it no weight of its own
		public const string GROUNDED = ':where( [class*="--ground-"] )';

		// The texts of the workbench a label of a token of the page names: the labels and the options of PAGE are paths that start with this, except the two words of a switch,
		// which are the paths PAGE_SWITCH. \Nino\Features::localized() reads such a path through pageLabel()
		public const string PAGE_TEXT = '/_admin/common/page/';
		public const array PAGE_SWITCH = [ '/_admin/common/label/on', '/_admin/common/label/off' ];

		// The tokens of the page - the first :root rule of Nino.css - by name: the kind, the label - a path of the texts of the workbench, in _admin/text/<locale>.php, see PAGE_TEXT - and the value Nino.css gives the token before
		// the factor of the brand (--brand-scale-text, --brand-scale-space) is put on it. A token cannot be worked out of itself, so that the
		// value is held here, and written() writes it out. Space 2 to 6 are no tokens: Nino.css works them out of space 1 and the multiplier
		// --page-space-spread. A token of the kind choice (--page-field-fill) has 'options', its words to a path of the texts of the workbench: a word is no CSS value, so that a part reads it with a style query. A suite holds Nino.css and this list to each other.
		// The two gradients of the page are the custom properties --page-gradient-<n>, which Nino.css works out of the angle and the two stops, three numbers with no unit,
		// and of the colours of the brand. A theme sets those three and a switch. An entry says 'token' where the custom property it sets is not its key: the switch of a gradient
		// is the entry --page-gradient-<n> (its name as a token of a theme is page.gradient-<n>) and sets --page-gradient-<n>-off, initial for on and none for off, never the
		// gradient itself, so that a no of the theme is a word and no value that could be wrong
		// and says 'beside' for the writing on the gradient, --page-gradient-<n>-on, which Nino.css sets to the writing of the brand and which siblings() sets to initial where the switch is off
		public const array PAGE = [
			'--page-size'	=> [ 'kind' => 'length', 'label' => '/_admin/common/page/size', 'value' => '100%' ],
			'--page-width'	=> [ 'kind' => 'length', 'label' => '/_admin/common/page/width', 'value' => '72rem' ],
			'--page-gutter'	=> [ 'kind' => 'space', 'label' => '/_admin/common/page/gutter', 'value' => 'var(--page-space-3)' ],
			'--page-space-1'	=> [ 'kind' => 'space', 'label' => '/_admin/common/page/space-1', 'value' => '.25rem' ],
			'--page-space-spread'	=> [ 'kind' => 'number', 'label' => '/_admin/common/page/space-spread', 'value' => '1', 'min' => .25, 'max' => 2, 'step' => .05 ],
			'--page-text-1'	=> [ 'kind' => 'text', 'label' => '/_admin/common/page/text-1', 'value' => '.875rem' ],
			'--page-text-2'	=> [ 'kind' => 'text', 'label' => '/_admin/common/page/text-2', 'value' => '1rem' ],
			'--page-text-3'	=> [ 'kind' => 'text', 'label' => '/_admin/common/page/text-3', 'value' => '1.125rem' ],
			'--page-text-4'	=> [ 'kind' => 'text', 'label' => '/_admin/common/page/text-4', 'value' => '1.375rem' ],
			'--page-text-5'	=> [ 'kind' => 'text', 'label' => '/_admin/common/page/text-5', 'value' => 'clamp( 1.6rem, 1.25rem + 1.6vw, 2.25rem )' ],
			'--page-text-6'	=> [ 'kind' => 'text', 'label' => '/_admin/common/page/text-6', 'value' => 'clamp( 2rem, 1.3rem + 3.2vw, 3.5rem )' ],
			'--page-leading'	=> [ 'kind' => 'number', 'label' => '/_admin/common/page/leading', 'value' => '1.6', 'min' => .8, 'max' => 2.4, 'step' => .05 ],
			'--page-weight-title'	=> [ 'kind' => 'number', 'label' => '/_admin/common/page/weight-title', 'value' => '700', 'min' => 100, 'max' => 900, 'step' => 100 ],
			'--page-weight-text'	=> [ 'kind' => 'number', 'label' => '/_admin/common/page/weight-text', 'value' => '400', 'min' => 100, 'max' => 900, 'step' => 100 ],
			'--page-radius'	=> [ 'kind' => 'length', 'label' => '/_admin/common/page/radius', 'value' => '.375rem' ],
			'--page-line'	=> [ 'kind' => 'length', 'label' => '/_admin/common/page/line', 'value' => '1px' ],
			'--page-field-radius'	=> [ 'kind' => 'length', 'label' => '/_admin/common/page/field-radius', 'value' => 'var(--page-radius)' ],
			'--page-field-line'	=> [ 'kind' => 'length', 'label' => '/_admin/common/page/field-line', 'value' => 'var(--page-line)' ],
			// A field smaller than 2.75rem misses the target size for a finger and for the keyboard; validValue() has no lower bound for a length, so every field reads max( 2.75rem, var(--page-field-height) )
			'--page-field-height'	=> [ 'kind' => 'length', 'label' => '/_admin/common/page/field-height', 'value' => '2.75rem' ],
			'--page-field-fill'	=> [ 'kind' => 'choice', 'label' => '/_admin/common/page/field-fill', 'value' => 'ground', 'options' => [
				'ground' => '/_admin/common/page/field-fill/ground', 'tint' => '/_admin/common/page/field-fill/tint',
				'ink' => '/_admin/common/page/field-fill/ink', 'none' => '/_admin/common/page/field-fill/none' ] ],
			'--page-motion'	=> [ 'kind' => 'time', 'label' => '/_admin/common/page/motion', 'value' => '.15s' ],
			'--page-scroll-pad'	=> [ 'kind' => 'space', 'label' => '/_admin/common/page/scroll-pad', 'value' => 'calc( 3rem + 2 * var(--page-space-3) )' ],
			'--page-gradient-1'	=> [ 'kind' => 'choice', 'token' => '--page-gradient-1-off', 'beside' => [ 'property' => '--page-gradient-1-on', 'on' => 'var(--brand-on-gradient-1)' ], 'label' => '/_admin/common/page/gradient-1', 'value' => 'initial', 'options' => [
				'initial' => '/_admin/common/label/on', 'none' => '/_admin/common/label/off' ] ],
			'--page-gradient-1-angle'	=> [ 'kind' => 'number', 'label' => '/_admin/common/page/gradient-1-angle', 'value' => '135', 'min' => 0, 'max' => 360, 'step' => 1 ],
			'--page-gradient-1-start'	=> [ 'kind' => 'number', 'label' => '/_admin/common/page/gradient-1-start', 'value' => '0', 'min' => 0, 'max' => 100, 'step' => 1 ],
			'--page-gradient-1-end'	=> [ 'kind' => 'number', 'label' => '/_admin/common/page/gradient-1-end', 'value' => '100', 'min' => 0, 'max' => 100, 'step' => 1 ],
			'--page-gradient-2'	=> [ 'kind' => 'choice', 'token' => '--page-gradient-2-off', 'beside' => [ 'property' => '--page-gradient-2-on', 'on' => 'var(--brand-on-gradient-2)' ], 'label' => '/_admin/common/page/gradient-2', 'value' => 'initial', 'options' => [
				'initial' => '/_admin/common/label/on', 'none' => '/_admin/common/label/off' ] ],
			'--page-gradient-2-angle'	=> [ 'kind' => 'number', 'label' => '/_admin/common/page/gradient-2-angle', 'value' => '135', 'min' => 0, 'max' => 360, 'step' => 1 ],
			'--page-gradient-2-start'	=> [ 'kind' => 'number', 'label' => '/_admin/common/page/gradient-2-start', 'value' => '0', 'min' => 0, 'max' => 100, 'step' => 1 ],
			'--page-gradient-2-end'	=> [ 'kind' => 'number', 'label' => '/_admin/common/page/gradient-2-end', 'value' => '100', 'min' => 0, 'max' => 100, 'step' => 1 ],
		];

		// The tokens of the page a feature names in its manifest under 'page', see page(): at most PAGE_MAX of one feature; the kinds they may have (a colour, a font and a
		// gradient are not among them: the rule of the defaults sets a token on :root alone, so that a colour would keep the colour of :root under a ground, see GROUNDED); the
		// longest label and the longest word of a choice, in characters
		public const int PAGE_MAX = 12;
		public const array PAGE_KINDS = [ 'space', 'text', 'length', 'number', 'time', 'choice' ];
		public const int PAGE_WORDS = 80;

		// Where the register keeps the tokens of the page the features that are on have brought (property => the entry of PAGE's shape and the key of its feature) and what it
		// refused of them (feature => sentences), see \Nino\Features::registerPage()
		public const string PAGE_LIST = './nino/register/page-list';
		public const string PAGE_REFUSED = './nino/register/page-refused';

		// Every custom property --page-* that Nino.css declares: the keys of PAGE, the switches and the writing of the gradients, space 2 to 6 and --page-bleed. A feature's token
		// is --page-<key of the feature>-<name> and is refused where that is one of these. Held here and not read from Nino.css at a request; tokens-smoke holds the list and the file
		// to each other
		public const array PAGE_NAMES = [
			'--page-size', '--page-width', '--page-gutter', '--page-leading', '--page-radius', '--page-line', '--page-motion', '--page-scroll-pad', '--page-bleed',
			'--page-space-1', '--page-space-2', '--page-space-3', '--page-space-4', '--page-space-5', '--page-space-6', '--page-space-spread',
			'--page-text-1', '--page-text-2', '--page-text-3', '--page-text-4', '--page-text-5', '--page-text-6',
			'--page-weight-title', '--page-weight-text',
			'--page-field-radius', '--page-field-line', '--page-field-height', '--page-field-fill',
			'--page-gradient-1', '--page-gradient-1-off', '--page-gradient-1-on', '--page-gradient-1-angle', '--page-gradient-1-start', '--page-gradient-1-end',
			'--page-gradient-2', '--page-gradient-2-off', '--page-gradient-2-on', '--page-gradient-2-angle', '--page-gradient-2-start', '--page-gradient-2-end',
		];

		// How many levels a block may have, from its first component down: Wrap > Row > Column > Card > Title is five
		public const int LEVELS = 6;

		// What offer() says of a component that may not stand at a place, and what check() calls the same thing where it finds it
		// written. HTML is the answer for a component whose schema says 'markup': the register has no word on who may write the markup of a page, it says that the component is one
		public const string CODE_ONCE = 'once';
		public const string CODE_DEPTH = 'depth';
		public const string CODE_SELF = 'self';
		public const string CODE_HTML = 'html';

		// What check() finds besides: a name that is no component (F1) and one that is a shortcode, which has no schema; a look the
		// component does not know (F2); an addition that is no word of MODS, one the component does not have, two of one axis; a value
		// outside what its attribute takes and an attribute the schema does not name (F3); a component at a place that is not meant
		// for it (F7); an id that stands twice; a text between calls that holds html
		public const string CODE_UNKNOWN = 'unknown';
		public const string CODE_BARE = 'bare';
		public const string CODE_LOOK = 'look';
		public const string CODE_MOD = 'mod';
		public const string CODE_OUTSIDE = 'outside';
		public const string CODE_FOREIGN = 'foreign';
		public const string CODE_PLACE = 'place';
		public const string CODE_DUPLICATE = 'duplicate';
		public const string CODE_FREE = 'free';

		// What a component takes its first word from, see _reference()
		public const array SOURCES = [ 'text', 'image', 'link', 'none' ];

		// What an attribute may be
		public const array TYPES = [ 'choice', 'bool', 'int', 'string', 'text', 'image', 'link', 'id' ];

		// The words a bool is read from. The two lists \Nino\Feature::flag() reads a flag of a shortcode without a schema by as well
		public const array ON = [ '1', 'true', 'yes', 'on' ];
		public const array OFF = [ '0', 'false', 'no', 'off' ];

		// How a tool may draw an attribute, by its type: a hint for the tool and nothing the drawing reads
		public const array INPUTS = [
			'choice'	=> [ 'select', 'segment', 'icons' ],
			'bool'		=> [ 'switch', 'checkbox' ],
		];

		// The pictures a tool draws a component as
		public const array PREVIEWS = [ 'title', 'text', 'image', 'button', 'block', 'cells', 'table' ];

		// The three places the kernel knows - directly in the page, in the flow of content, and in a loop, which a container
		// offers when its renderer copes with children that come from one - which no component may be named for: allowed()
		// reads a name that is none of a component as a place
		public const array PLACES = [ 'page', 'flow', 'loop' ];

		// The names an attribute may not take: what the drawing writes besides the attributes
		// (the fixed text is read from 'text' by a component whose source is a text), and the two marks a tool writes at the root
		// of a block it put into a page - block and variant, which check() takes at such a root and the drawing never writes
		public const array RESERVED = [ 'value', 'source', 'content', 'class', 'text', 'look', 'mod', 'lang', 'block', 'variant' ];

		// The additions a call may name in mod, by axis: an addition only sets token values of its component (a theme says
		// in part.json which additions a component has and their values), at most one word per axis, a word in one axis
		// only. The drawing writes them in this order. Edge, reveal and scroll hold no word until one goes without CSS.
		public const array MODS = [
			'density' => [ 'dense', 'airy', 'slim', 'tall' ],
			'size' => [ 'small', 'large', 'display', 'lead' ],
			'corner' => [ 'square', 'round', 'pill', 'circle' ],
			'type' => [ 'caps', 'italic' ],
			// After type: caps sets a weight of its own, and a weight beside it has to win (caps bold draws bold)
			'weight' => [ 'bold', 'light' ],
			'colour' => [ 'accent', 'quiet', 'ink', 'mono' ],
			'depth' => [ 'shadow' ],
			'layout' => [ 'center', 'stacked', 'spread', 'columns', 'full', 'reverse' ],
			'fill' => [ 'dots', 'spotlight', 'gradient-1', 'gradient-2', 'flat' ],
			'line' => [ 'divider', 'stripe', 'plain', 'line-gradient-1', 'line-gradient-2' ],
			'edge' => [],
			'reveal' => [],
			'scroll' => [],
		];

		// The sides of a page a root of a block may be of: the page itself, its header, its footer
		public const array SIDES = [ 'page', 'header', 'footer' ];

		// The keys of a schema and of an attribute, which is all validate() accepts
		private const array KEYS = [ 'label', 'group', 'in', 'offers', 'once', 'through', 'deep', 'block', 'markup', 'logo', 'menu', 'source', 'optional', 'format', 'children', 'attributes', 'looks', 'labels', 'template', 'icon', 'preview' ];
		private const array ATTRIBUTE_KEYS = [ 'type', 'default', 'options', 'min', 'max', 'responsive', 'class', 'label', 'hint', 'input', 'labels' ];

		// A component's and a place's name; an attribute's name, lowerCamel - \Nino\Markup reads more words than that (Markup::ATTRIBUTE);
		// the word of a look or of an option that is written as a class; the value of an id; a field of an element
		public const string NAME = '/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D';
		private const string ATTRIBUTE = '/^[a-z][a-zA-Z0-9]*$/D';
		private const string WORD = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D';
		private const string ID = '/^[a-z][a-z0-9-]*$/D';
		private const string KEY = '/^([a-z][a-z0-9]*(?:-[a-z0-9]+)*)\.([a-z][a-z0-9]*(?:-[a-z0-9]+)*)$/D';

		// What a value of a token is written as: a number, a length (a number with a unit, or 0), a share of the default, a duration
		private const string NUMBER = '/^-?(?:\d{1,6}(?:\.\d{1,6})?|\.\d{1,6})$/D';
		private const string LENGTH = '/^((?:\d{1,4}(?:\.\d{1,4})?|\.\d{1,4}))(rem|px|em|ch|vw|vh)$/D';
		private const string SIGNED = '/^-(?=[0-9.]*[1-9])((?:\d{1,4}(?:\.\d{1,4})?|\.\d{1,4}))(rem|px|em|ch|vw|vh)$/D';
		private const string SHARE = '/^(\d{1,4})(?:\.(\d{1,2}))?%$/D';
		private const string TIME = '/^(?:\d{1,4}(?:\.\d{1,4})?|\.\d{1,4})(?:s|ms)$/D';
		private const string FIELD = '/^[A-Za-z][A-Za-z0-9_-]*$/D';

		// A menu of the project, as the Navigation panel names one
		private const string MENU = '/^[a-z][a-z0-9_-]*$/D';

		// What a reference to a text is written as: one word, with no bracket, no space and no control character in it
		private const string SHAPE = '/^[^\s\[\]\x00-\x1F\x7F]+$/D';

		// A token of a loop in the value of an attribute, [[title]] or [[.slug]], and what is read there: that, or a key of the site
		private const string TOKEN = '/\[\[(\/[^\[\]]+|\.?[A-Za-z][A-Za-z0-9_-]*)\]\]/';

		// The path of an internal page, as page:/path names it: the Element-URI of the page, with no way out of the site
		private const string PAGE_PATH = '#^/(?:[A-Za-z0-9._~-]+(?:/[A-Za-z0-9._~-]+)*)?$#D';

		// The longest id
		private const int ID_LENGTH = 64;

		// The longest name of a component, of a place and of an attribute
		public const int NAME_LENGTH = 40;

		// The longest template, in bytes. A page is a few KB; a template of 64 KB is something else
		public const int TEMPLATE_LENGTH = 65536;

		// How many things the log is told about in one request: a page of names nobody registered is a log of its
		// own, and the names are an editor's
		private const int NOTICES = 20;

		// The longest label of a comment of the trace of a preview
		private const int TRACE_LENGTH = 200;

		// The value a renderer is handed, with its marked form, for fill() to write: [ name, value, marked ], while the renderer runs
		private const string MARK = './nino/components/mark';

		// The counter of the things said once in a window (the folder /data/.counters/component-notices/), and the window of a name that is no component: an hour
		private const string NOTICE_COUNTER = 'component-notices';
		private const int UNKNOWN_WINDOW = 3600;

		// The alignments an input of icons is for
		private const array ALIGNMENTS = [
			[ 'left', 'center', 'right' ],
			[ 'top', 'middle', 'bottom', 'last-bottom' ],
			[ 'start', 'center', 'end' ],
		];

		// The icon of a component that names none the table has
		public const string NEUTRAL_ICON = 'square';

		// The components whose unknown icon was said in the log, once in a request
		private static array $_iconsSaid = [];

		// The icons a component may name: the table of Nino.adminUi.icon() in _admin/assets/Nino.admin.js, name for name
		public const array ICONS = [
			'align-center', 'align-center-horizontal', 'align-center-vertical', 'align-end-horizontal', 'align-end-vertical',
			'align-horizontal-space-between', 'align-justify', 'align-left', 'align-right', 'align-start-horizontal',
			'align-start-vertical', 'arrow-down', 'arrow-left', 'arrow-left-right', 'arrow-right', 'arrow-up', 'brackets',
			'calendar', 'calendar-plus', 'check', 'chevron-down', 'chevron-left', 'chevron-right', 'chevron-up',
			'chevrons-left', 'chevrons-right', 'circle-help', 'clipboard-copy', 'clipboard-paste', 'clock', 'code', 'columns-3', 'contact', 'cookie', 'copy',
			'database', 'ellipsis', 'external-link', 'eye', 'eye-off', 'film', 'gauge', 'grid-3x3', 'hand', 'heading', 'image', 'images', 'inbox', 'layout-grid', 'list',
			'lock', 'mail', 'menu', 'monitor', 'mouse-pointer-click', 'move-horizontal', 'music', 'newspaper', 'panel-bottom',
			'panel-top', 'panels-top-left', 'pencil', 'play', 'plus', 'quote', 'rectangle-horizontal', 'redo-2', 'refresh-cw',
			'repeat', 'rotate-ccw', 'rows-2', 'rss', 'search', 'settings-2', 'share-2', 'sliders-horizontal', 'smartphone', 'square',
			'square-split-horizontal', 'stretch-horizontal', 'stretch-vertical', 'sun-moon', 'table', 'tablet', 'text',
			'text-cursor-input', 'timer', 'trash-2', 'triangle-alert', 'undo-2', 'x',
		];

		// The longest label of a look, in bytes: of the text, or of each text of a locale map
		private const int LABEL_LENGTH = 200;

		/**
		 *	Register a component. The schema is checked by validate(), and a schema that is none ends the
		 *	request with Runtime::fail(), nothing registered. A
		 *	component that is registered again under its name takes the place of the first, which keeps its
		 *	position in the list - nothing is said
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$name					The component, a slug
		 *	@param		array			$schema				See validate()
		 *	@param		callable|null	$renderer		( array &$appData, array $args, string $content, array $context ): string -
		 *																	for a component that computes; without one the template of the schema is drawn.
		 *																	$args holds each attribute as a string - the default where the call says none,
		 *																	a bool as '1' or '0', a string, a link and an image escaped - and 'value' (escaped,
		 *																	'' for a component without a source), 'source' as it is written (not escaped), 'class'
		 *																	(the classes, the name first), 'look', 'lang' and 'id' as [[lang]] and [[id]] are
		 *																	written, with a space in front or nothing; an attribute of the type id is its slug
		 *																	under its own name (the tag form, ' id="..."', is the token [[id]] of a template).
		 *																	$content is what the children drew. What it answers is the end of it: nobody reads it again
		 *
		 *	@return 	void
		 */
		public static function addComponent( array &$appData, string $name, array $schema, ?callable $renderer = null ): void {

			$clean = self::validate( $name, $schema );

			if( is_string( $clean ) === true )
				\Nino\Runtime::fail( 'Components::addComponent(): '. $clean );

			if( $renderer === null && $clean['template'] === '' )
				\Nino\Runtime::fail( 'Components::addComponent(): component "'. $name. '": a component without a renderer needs a "template"' );

			if( $renderer === null && isset( $clean['children'] ) === true )
				\Nino\Runtime::fail( 'Components::addComponent(): component "'. $name. '": a component whose "children" are "nodes" needs a renderer, which draws them' );

			self::_store( $appData, $name, $clean, $renderer );
		}

		/**
		 *	Put a component that was checked into the register
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$name
		 *	@param		array			$clean				The schema, as validate() answered it
		 *	@param		callable|null	$renderer
		 *	@param		string		$by						The method the registrant called, for the log
		 *
		 *	@return 	void
		 */
		private static function _store( array &$appData, string $name, array $clean, ?callable $renderer, string $by = 'addComponent' ): void {

			// A name that is a shortcode already: the register draws it and the shortcode is never asked - said in the log with both
			// registrants, as \Nino\Html::addShortcode() says it of the other order. The kernel has no name that is both
			if( array_key_exists( $name, (array) ( $appData['./nino/html/shortcodes'] ?? [] ) ) === true )
				self::_notice( $appData, 'shortcode '. $name, 'Components::'. $by. '(): "'. self::_shown( $name ). '" is a shortcode of '. \Nino\Callbacks::owners( $appData, '/nino/html/shortcode/'. $name )
					. ' already; the component of '. ( $appData[self::OWNERS]['names'][$name] ?? 'the register' ). ' takes its place and the shortcode is never drawn', E_USER_WARNING );

			$appData[self::REGISTRY][$name] = $clean;

			if( $renderer === null )
				unset( $appData[self::RENDERERS][$name] );
			else
				$appData[self::RENDERERS][$name] = $renderer;

			// The slots a template names are read once, here, and not at every drawing
			preg_match_all( '/\[\[content:([a-z][a-z0-9]*(?:-[a-z0-9]+)*)\]\]/', $clean['template'], $slots );
			$appData[self::SLOTS][$name] = array_values( array_unique( $slots[1] ) );

			// ...and so are the fills of the site it holds, written with a slash in front: looked up at every drawing, in the one pass
			preg_match_all( '/\[\[(\/[^\[\]\s]+)\]\]/', $clean['template'], $fills );
			$appData[self::FILLS][$name] = array_values( array_unique( $fills[1] ) );

			unset( $appData[self::VERSION] );
		}

		/**
		 *	Register what a feature brings from its folders, as \Nino\Features::readComponents() read and checked it
		 *	- the schemas are not checked again, which is what a request that takes them from the cache of the
		 *	register saves. What a renderer is for a component is the caller's to say, since it is code.
		 *
		 *	A name and a group belong to one feature: what another feature has claimed is refused, with a warning
		 *	that names both, and the feature goes on without it. A component whose group is refused goes with it.
		 *	The same feature that registers again takes the place of what it registered
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$feature			The key of the feature
		 *	@param		array			$read					[ 'components' => name => clean schema, 'groups' => group => clean group, with 'part' and 'demo' ]
		 *	@param		array			$renderers		name => callable, for the components that compute
		 *
		 *	@return 	void
		 */
		public static function restore( array &$appData, string $feature, array $read, array $renderers ): void {

			$refused = [];

			foreach( (array) ( $read['groups'] ?? [] ) as $group => $declared ) {

				$owner = $appData[self::OWNERS]['groups'][$group] ?? null;

				if( $owner !== null && $owner !== $feature ) {

					$refused[$group] = true;
					self::_notice( $appData, 'group '. $group, 'Components: the group "'. self::_shown( (string) $group ). '" of the feature "'. $feature. '" is the feature "'. $owner. '"\'s - the feature goes on without it and its components', E_USER_WARNING );
					continue;
				}

				$appData[self::OWNERS]['groups'][$group] = $feature;
				$appData[self::GROUPS][$group] = [ 'feature' => $feature, 'label' => $declared['label'], 'tokens' => $declared['tokens'], 'part' => $declared['part'], 'demo' => $declared['demo'], 'components' => (array) ( $appData[self::GROUPS][$group]['components'] ?? [] ) ];
			}

			foreach( (array) ( $read['components'] ?? [] ) as $name => $clean ) {

				$name = (string) $name;
				$group = (string) ( $clean['group'] ?? '' );
				$owner = $appData[self::OWNERS]['names'][$name] ?? null;

				if( isset( $refused[$group] ) === true ) {

					self::_notice( $appData, 'name '. $name, 'Components: the component "'. self::_shown( $name ). '" of the feature "'. $feature. '" is in a group that is refused - the feature goes on without it', E_USER_WARNING );
					continue;
				}

				if( $owner !== null && $owner !== $feature ) {

					self::_notice( $appData, 'name '. $name, 'Components: the component "'. self::_shown( $name ). '" of the feature "'. $feature. '" is the feature "'. $owner. '"\'s - the feature goes on without it', E_USER_WARNING );
					continue;
				}

				$appData[self::OWNERS]['names'][$name] = $feature;
				self::_store( $appData, $name, $clean, isset( $renderers[$name] ) === true ? $renderers[$name] : null, 'restore' );

				if( in_array( $name, (array) ( $appData[self::GROUPS][$group]['components'] ?? [] ), true ) === false )
					$appData[self::GROUPS][$group]['components'][] = $name;
			}
		}

		/**
		 *	The groups the features that bring components have claimed, in the order they were registered
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										group => [ 'feature' => key, 'label' => text or map, 'tokens' => as the group says them, each with the 'default' the first :root rule of its part gives it,
		 *																	'part' => whether the group has a standard part, 'demo' => the text of its demo.tpl as html+ for
		 *																	\Nino\Html::renderSource() - '' where it has none, or one that \Nino\Components::demoProblem() refused -
		 *																	'components' => names in the order registered ]
		 */
		public static function groups( array &$appData ): array {

			return (array) ( $appData[self::GROUPS] ?? [] );
		}

		/**
		 *	The rule that sets every token of the kind colour under every ground: GROUNDED { --<token>: <default>; }, one line for each token of
		 *	a group the features have brought, with the value the first :root rule of its part gives it. A token reads a role of the brand
		 *	(var(--brand-ink)), and a custom property is worked out where it is set: set on :root alone it keeps the colour of :root inside an
		 *	element whose ground sets the role anew. Set here as well, each ground works it out with its own roles, nested grounds too.
		 *	\Nino\Modules\Assets puts the rule into the bundle of the parts, behind them, in the layer of the components
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	string									'' where no group has a token of the kind colour
		 */
		public static function groundedRule( array &$appData ): string {

			$lines = [];

			foreach( self::groups( $appData ) as $declared )
				foreach( (array) ( $declared['tokens'] ?? [] ) as $token )
					if( ( $token['kind'] ?? null ) === 'colour' && is_string( $token['token'] ?? null ) === true && is_string( $token['default'] ?? null ) === true )
						$lines[$token['token']] = "\t". $token['token']. ': '. $token['default']. ';'. PHP_EOL;

			return $lines === [] ? '' : self::GROUNDED. ' {'. PHP_EOL. implode( '', $lines ). '}'. PHP_EOL;
		}

		/**
		 *	Check what a group.php says and make it complete: a name and the tokens of the group. A token is
		 *	'<component>.<name>' => [ 'token' => '--<component>-<name>', 'label' => text or map, 'kind' => one of KINDS ], of a component of
		 *	the group, at most TOKENS for a component. A token of the kind number says 'min', 'max' and 'step' as well, one of the kind choice
		 *	its 'options' - a word => label map of 2 to CHOICES words, one of the kind length may say 'signed' => true,
		 *	which lets a fixed value have a minus. A token of the kind gradient takes none of those keys. The value a token has without a theme is not said here: it is the line
		 *	the first :root rule of the part of the group has for it, see defaults()
		 *
		 *	@param		string		$group				The group, a slug
		 *	@param		mixed			$declared			What group.php returned
		 *	@param		array			$components		The names of the components that are in the group
		 *
		 *	@return 	array|string						[ 'label' => ..., 'tokens' => ... ], or what is wrong with it
		 */
		public static function validateGroup( string $group, mixed $declared, array $components ): array|string {

			$what = 'group "'. self::_shown( $group ). '"';

			if( strlen( $group ) > self::NAME_LENGTH || preg_match( self::NAME, $group ) !== 1 )
				return $what. ': a name is a slug of lower case letters, digits and hyphens, at most '. self::NAME_LENGTH. ' characters';

			if( is_array( $declared ) === false )
				return $what. ': group.php must return an array';

			foreach( array_keys( $declared ) as $key )
				if( $key !== 'label' && $key !== 'tokens' )
					return $what. ': "'. self::_shown( (string) $key ). '" is no key of a group - there are label, tokens';

			$label = $declared['label'] ?? '';

			if( self::_words( $label ) === false || array_filter( (array) $label, static fn( mixed $text ): bool => trim( (string) $text ) === '' ) !== [] || $label === [] )
				return $what. ': "label" must be a string or a locale => string map, with no empty text';

			$tokens = $declared['tokens'] ?? [];

			if( is_array( $tokens ) === false )
				return $what. ': "tokens" must be a map of component.name => token';

			$clean = [];
			$counts = [];

			foreach( $tokens as $key => $token ) {

				$where = $what. ', token "'. self::_shown( (string) $key ). '": ';

				if( is_string( $key ) === false || preg_match( self::KEY, $key, $parts ) !== 1 || strlen( $key ) > 2 * self::NAME_LENGTH + 1 )
					return $where. 'the key is <component>.<name>, words of lower case letters, digits and hyphens';

				if( in_array( $parts[1], $components, true ) === false )
					return $where. '"'. $parts[1]. '" is no component of the group';

				$counts[$parts[1]] = ( $counts[$parts[1]] ?? 0 ) + 1;

				if( $counts[$parts[1]] > self::TOKENS )
					return $where. 'a component has '. self::TOKENS. ' tokens at most';

				$one = self::_token( $where, $token, [ 'token', 'label', 'kind' ], '--'. $parts[1]. '-'. $parts[2], true, self::KINDS, false );

				if( is_string( $one ) === true )
					return $one;

				$clean[$key] = $one;
			}

			return [ 'label' => $label, 'tokens' => $clean ];
		}

		/**
		 *	One token of a group or of the page of a feature, checked as validateGroup() and validatePage() both ask it: an array, a kind among $kinds, the keys that
		 *	kind has beside $own, the label, and for the kind number its min, max and step, for a choice its options and for a length 'signed'
		 *
		 *	@param		string		$where				The start of every sentence
		 *	@param		mixed			$token				What the group or the manifest says of it
		 *	@param		array			$own					The keys every kind has: token, label and kind of a group, kind, label and value of the page (which may say a 'hint' too)
		 *	@param		string|null	$property			The custom property a group's 'token' must say; null for the page, which has no such key
		 *	@param		bool			$signed				Whether a length may say 'signed'
		 *	@param		array			$kinds				The kinds that are allowed
		 *	@param		bool			$strict				Whether a text is held to PAGE_WORDS characters with no "<" and no control character at all
		 *
		 *	@return 	array|string						The token with the keys that are checked here ('token' and 'label' and 'kind', the page's with no 'token' and with a 'hint' if it has one; no 'value'), or what is wrong
		 */
		private static function _token( string $where, mixed $token, array $own, ?string $property, bool $signed, array $kinds, bool $strict ): array|string {

			if( is_array( $token ) === false )
				return $where. 'a token is an array of '. implode( ', ', array_slice( $own, 0, -1 ) ). ' and '. $own[count( $own ) - 1];

			$kind = $token['kind'] ?? null;

			if( is_string( $kind ) === false || in_array( $kind, $kinds, true ) === false )
				return $where. '"kind" is one of '. implode( ', ', $kinds );

			$keys = $own;

			// Only a token of the page can say where or when its value shows: the tokens of a group have no hint
			if( $property === null )
				$keys[] = 'hint';

			if( $kind === 'number' )
				array_push( $keys, 'min', 'max', 'step' );

			if( $kind === 'choice' )
				$keys[] = 'options';

			if( $kind === 'length' && $signed === true )
				$keys[] = 'signed';

			foreach( array_keys( $token ) as $name )
				if( in_array( $name, $keys, true ) === false )
					return $where. '"'. self::_shown( (string) $name ). '" is no key of a token of the kind '. $kind. ' - there are '. implode( ', ', $keys );

			if( $property !== null && ( $token['token'] ?? null ) !== $property )
				return $where. '"token" is "'. $property. '"';

			$limits = $strict === true ? ', at most '. self::PAGE_WORDS. ' characters and no "<" or control character' : '';
			$words = $token['label'] ?? '';

			if( self::_label( $words, $strict ) === false )
				return $where. '"label" must be a string or a locale => string map, with no empty text'. $limits;

			$one = $property !== null ? [ 'token' => $token['token'], 'label' => $words, 'kind' => $kind ] : [ 'kind' => $kind, 'label' => $words ];

			if( array_key_exists( 'hint', $token ) === true ) {

				if( self::_label( $token['hint'], $strict ) === false )
					return $where. '"hint" must be a string or a locale => string map, with no empty text'. $limits;

				$one['hint'] = $token['hint'];
			}

			if( $kind === 'number' ) {

				foreach( [ 'min', 'max', 'step' ] as $name )
					if( is_int( $token[$name] ?? null ) === false && is_float( $token[$name] ?? null ) === false )
						return $where. '"'. $name. '" is a number, for a token of the kind number: min, max and step';

				if( $token['min'] >= $token['max'] || $token['step'] <= 0 )
					return $where. '"min" is below "max" and "step" is above 0';

				$one += [ 'min' => $token['min'], 'max' => $token['max'], 'step' => $token['step'] ];
			}

			if( $kind === 'choice' ) {

				$options = $token['options'] ?? null;

				if( is_array( $options ) === false || count( $options ) < 2 || count( $options ) > self::CHOICES )
					return $where. '"options" is a map of 2 to '. self::CHOICES. ' words to a label';

				foreach( $options as $word => $text )
					if( preg_match( '/^[a-z][a-z0-9-]*$/D', (string) $word ) !== 1 || ( $strict === true && strlen( (string) $word ) > self::PAGE_WORDS ) || self::_label( $text, $strict ) === false )
						return $where. 'an option is a word of lower case letters, digits and hyphens, starting with a letter, and a label that is a string or a locale => string map, with no empty text'. $limits;

				$one['options'] = $options;
			}

			// A length that may have a minus, for a letter spacing: no other length has one
			if( array_key_exists( 'signed', $token ) === true ) {

				if( $token['signed'] !== true )
					return $where. '"signed" is true, or it is left out';

				$one['signed'] = true;
			}

			return $one;
		}

		/**
		 *	Whether a label or the label of an option is one: a string or a locale => string map, nothing empty in it, no control character but the line break and the tab;
		 *	where $strict says so, at most PAGE_WORDS characters, no "<" and no control character at all - the text of a feature goes into the workbench
		 *
		 *	@param		mixed			$words
		 *	@param		bool			$strict
		 *
		 *	@return 	bool
		 */
		private static function _label( mixed $words, bool $strict ): bool {

			if( self::_words( $words ) === false || array_filter( (array) $words, static fn( mixed $text ): bool => trim( (string) $text ) === '' ) !== [] || $words === [] )
				return false;

			if( $strict === false )
				return true;

			foreach( (array) $words as $text )
				if( mb_strlen( (string) $text, 'UTF-8' ) > self::PAGE_WORDS || preg_match( '/[\x00-\x1F\x7F<]/', (string) $text ) === 1 )
					return false;

			return true;
		}

		/**
		 *	The tokens of the page a feature names in its manifest under 'page': name => [ 'kind', 'label', 'value', 'hint' where the manifest has one, and 'min', 'max' and 'step' of a number or 'options'
		 *	of a choice ]. The kind is one of PAGE_KINDS and the value one the kind has as a default (_defaultProblem()); the property of a token is --page-<feature>-<name>,
		 *	which is a name (NAME) of at most NAME_LENGTH characters and none of PAGE_NAMES, and a feature has PAGE_MAX of them at most - the ones that stand after the
		 *	eighth are refused. A token that is refused leaves the others as they are
		 *
		 *	@param		string		$feature			The key of the feature
		 *	@param		array			$declared			What the manifest says under 'page'
		 *
		 *	@return 	array										[ 'tokens' => property => the entry, 'refused' => property or name => what is wrong ]
		 */
		public static function validatePage( string $feature, array $declared ): array {

			$tokens = [];
			$refused = [];
			$at = 0;

			foreach( $declared as $name => $token ) {

				$where = 'page token "'. self::_shown( (string) $name ). '": ';
				$name = (string) $name;
				$property = '--page-'. $feature. '-'. $name;

				if( ++$at > self::PAGE_MAX )
					$problem = $where. 'a feature has at most '. self::PAGE_MAX. ' tokens of the page';
				else if( preg_match( self::NAME, $name ) !== 1 )
					$problem = $where. 'a name is a slug of lower case letters, digits and hyphens, starting with a letter';
				else if( preg_match( self::NAME, $feature. '-'. $name ) !== 1 || strlen( $feature. '-'. $name ) > self::NAME_LENGTH )
					$problem = $where. 'the key of the feature and the name, joined by a hyphen, are a slug of at most '. self::NAME_LENGTH. ' characters';
				else if( in_array( $property, self::PAGE_NAMES, true ) === true )
					$problem = $where. $property. ' is a token of the kernel';
				else
					$problem = self::_pageToken( $where, $token );

				if( is_string( $problem ) === true )
					$refused[$property] = $problem;
				else
					$tokens[$property] = $problem;
			}

			return [ 'tokens' => $tokens, 'refused' => $refused ];
		}

		/**
		 *	One token of the page of a feature: _token(), and the value it has without a theme
		 *
		 *	@param		string		$where
		 *	@param		mixed			$token
		 *
		 *	@return 	array|string
		 */
		private static function _pageToken( string $where, mixed $token ): array|string {

			$one = self::_token( $where, $token, [ 'kind', 'label', 'value' ], null, false, self::PAGE_KINDS, true );

			if( is_string( $one ) === true )
				return $one;

			$value = $token['value'] ?? null;

			if( is_string( $value ) === false )
				return $where. '"value" is a string, the value the token has without a theme';

			$problem = self::_defaultProblem( $one, $value );

			if( $problem !== null )
				return $where. '"value" '. $problem;

			return [ 'kind' => $one['kind'], 'label' => $one['label'], 'value' => $value ] + array_diff_key( $one, [ 'kind' => 1, 'label' => 1 ] );
		}

		/**
		 *	Whether a label of a token of the page is a path of the texts of the workbench, to be read by pageLabel(): a path that starts with PAGE_TEXT, or one of the two words
		 *	of a switch (PAGE_SWITCH). Nothing else is: a text of a feature stays what it is
		 *
		 *	@param		string		$value				A label or the label of an option
		 *
		 *	@return 	bool
		 */
		public static function isPageLabel( string $value ): bool {
			return str_starts_with( $value, self::PAGE_TEXT ) === true || in_array( $value, self::PAGE_SWITCH, true ) === true;
		}

		/**
		 *	The words of a label of PAGE, a path of the texts of the workbench, in a language: read from the file _admin/text/<locale>.php of the kernel itself, and from
		 *	en_US.php where that file has no such text. The file is read where it lies and not through the virtual path of the workbench's texts, which points elsewhere in a
		 *	sandbox (measured: the theme lab suite). A path without a text in either answers '' and never the path: a path is no word
		 *	for a person
		 *
		 *	@param		string		$path					A label for which isPageLabel() holds
		 *	@param		string		$locale				The language of the workbench
		 *
		 *	@return 	string
		 */
		public static function pageLabel( string $path, string $locale ): string {

			static $words = [];

			if( self::isPageLabel( $path ) === false )
				return '';

			foreach( [ $locale, 'en_US' ] as $try ) {

				if( preg_match( '/^[a-z]{2,3}_[A-Z]{2}$/D', $try ) !== 1 )
					continue;

				$file = dirname( __DIR__, 3 ). '/_admin/text/'. $try. '.php';
				$words[$try] ??= is_file( $file ) === true ? (array) require $file : [];

				if( is_string( $words[$try]['[['. $path. ']]'] ?? null ) === true )
					return $words[$try]['[['. $path. ']]'];
			}

			return '';
		}

		/**
		 *	The tokens of the page: PAGE, and behind it the tokens the features that are on have brought, as \Nino\Features::registerPage() read them at the boot, each with
		 *	the key of its feature under 'feature'. The entries have the shape of the entries of PAGE, so that written() and validValue() take them as they take those. The
		 *	label of an entry of PAGE is a path of the texts of the workbench (PAGE_TEXT), that of an entry of a feature a text or a locale => text map: \Nino\Features::localized()
		 *	reads both
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										custom property => [ 'kind', 'label', 'value', ... ]
		 */
		public static function page( array &$appData ): array {
			return self::PAGE + (array) ( $appData[self::PAGE_LIST] ?? [] );
		}

		/**
		 *	What the rule of the defaults writes for a token: the value of a space and of a text with the factor of the brand that written() puts on a share of it, so that
		 *	100% from a theme is the same as no value; every other kind has its value as it stands
		 *
		 *	@param		array			$token				An entry of page()
		 *
		 *	@return 	string
		 */
		private static function _pageDefault( array $token ): string {
			return in_array( $token['kind'], [ 'space', 'text' ], true ) === true && self::validValue( $token, '100%' ) === true ? self::written( $token, '100%' ) : $token['value'];
		}

		/**
		 *	The rule that gives the tokens of the features their value without a theme: :root { --page-<feature>-<name>: <value>; }, one line for each token page()
		 *	has of a feature. \Nino\Modules\Assets puts it into the bundle of the parts, in the layer of the components, where the theme overrules it
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	string									'' where no feature that is on has a token of the page
		 */
		public static function pageRule( array &$appData ): string {

			$lines = '';

			foreach( (array) ( $appData[self::PAGE_LIST] ?? [] ) as $property => $token )
				$lines .= "\t". $property. ': '. self::_pageDefault( $token ). ';'. PHP_EOL;

			return $lines === '' ? '' : ':root {'. PHP_EOL. $lines. '}'. PHP_EOL;
		}

		/**
		 *	The value a token has without a theme: the line the first :root rule of the standard part of its group has for it, set on
		 *	the token as 'default'. A group that has tokens has a part, and every token of it is there
		 *
		 *	@param		string		$group				The group
		 *	@param		array			$declared			What validateGroup() answered
		 *	@param		string|null	$css					The text of groups/<group>/part/part.css, null where the group has none
		 *
		 *	@return 	array|string						$declared with the 'default' of every token, or what is wrong
		 */
		public static function defaults( string $group, array $declared, ?string $css ): array|string {

			if( $declared['tokens'] === [] )
				return $declared;

			$what = 'group "'. self::_shown( $group ). '": ';

			if( $css === null )
				return $what. 'it has tokens and no part/part.css, which says what each is without a theme';

			$rule = self::rootRule( $css );

			if( $rule === null )
				return $what. 'part/part.css cannot be read as css, and the value of each token without a theme is read from it';

			$later = self::rootLater( $css );

			foreach( $declared['tokens'] as $key => $token ) {

				if( isset( $rule[$token['token']] ) === false )
					return $what. 'token "'. self::_shown( $key ). '": the first :root rule of part/part.css has no line for '. $token['token'];

				if( str_contains( $rule[$token['token']], "\x01" ) === true )
					return $what. 'token "'. self::_shown( $key ). '": the line of '. $token['token']. ' in the first :root rule of part/part.css holds a string, which no value without a theme does';

				if( in_array( $token['token'], $later, true ) === true )
					return $what. 'token "'. self::_shown( $key ). '": '. $token['token']. ' is set in a later :root rule of part/part.css as well, which the page shows, and the default is the line of the first';

				$problem = self::_defaultProblem( $token, $rule[$token['token']] );

				if( $problem !== null )
					return $what. 'token "'. self::_shown( $key ). '": the line of '. $token['token']. ' in the first :root rule of part/part.css '. $problem;

				$declared['tokens'][$key]['default'] = $rule[$token['token']];
			}

			return $declared;
		}

		/**
		 *	What is wrong with a default, which written() puts into the css as it is: it is held to a safe shape for every kind, and to its kind
		 *
		 *	- not empty, at most 120 characters of letters, digits, spaces and . , % ( ) + * / # -, every bracket closed, no comment, no url()
		 *	- choice: one of its options; colour: var(--brand-<role>), a word of COLOURS or on-accent; font: var(--brand-font-<word>); gradient: none, a gradient is none until a theme sets it; time: a time; number: a value of the token, or one
		 *	  var(--page-...) of a token of the page that is a number (a weight that reads the weight of the page); space, text and length: the shape alone
		 *
		 *	@param		array			$token				The token, with no 'default' yet
		 *	@param		string		$default
		 *
		 *	@return 	string|null								What is wrong, as the end of a sentence; null where nothing is
		 */
		private static function _defaultProblem( array $token, string $default ): ?string {

			if( $default === '' || preg_match( '/^[A-Za-z0-9 .,%()+*\/#-]{1,120}$/D', $default ) !== 1 || str_contains( $default, '/*' ) === true || str_contains( $default, '*/' ) === true || preg_match( '/url\s*\(/i', $default ) === 1 )
				return 'is no value a default is: at most 120 characters of letters, digits, spaces and . , % ( ) + * / # -, no comment and no url()';

			// The brackets close in the order they opened: a calc( that is never closed swallows what the stylesheet says after it
			$open = 0;

			foreach( str_split( $default ) as $character ) {

				$open += $character === '(' ? 1 : ( $character === ')' ? -1 : 0 );

				if( $open < 0 )
					break;
			}

			if( $open !== 0 )
				return 'has a bracket that does not close';

			switch( $token['kind'] ) {

				case 'choice':
					return in_array( $default, array_map( 'strval', array_keys( $token['options'] ) ), true ) === true ? null : 'is none of the options of the token';

				case 'colour':
					// on-accent is a default and no word of COLOURS: the writing on the accent, the standard of a filled button whose fill a theme may set
					return preg_match( '/^var\(--brand-(ink|ink-quiet|accent|on-accent|second|line|ground)\)$/D', $default ) === 1 ? null : 'is no var(--brand-<role>) of a role of the brand';

				case 'font':
					// The roles are the words of FONTS, there is no second list of them to keep: the check and the sentence are made of it
					$roles = array_map( static fn( string $word ): string => 'var(--brand-font-'. $word. ')', self::FONTS );
					$last = array_pop( $roles );

					return in_array( $default, [ ...$roles, $last ], true ) === true ? null : 'is no '. implode( ', ', $roles ). ' or '. $last;

				case 'time':
					return preg_match( self::TIME, $default ) === 1 ? null : 'is no time, a number with s or ms';

				case 'gradient':
					return $default === 'none' ? null : 'is not none: a gradient is none without a theme';

				case 'space':
				case 'text':
				case 'length':
					return preg_match( self::NUMBER, $default ) === 1 ? 'is a number with no unit: a length has its unit, 0px and not 0' : null;

				case 'number':

					if( self::validValue( $token, $default ) === true )
						return null;

					return preg_match( '/^var\((--page-[a-z0-9-]+)\)$/D', $default, $page ) === 1 && ( self::PAGE[$page[1]]['kind'] ?? '' ) === 'number' ? null : 'is no number from min to max on the grid of step, and no var() of a token of the page that is a number';
			}

			return null;
		}

		/**
		 *	The custom properties the first :root rule of a stylesheet sets: name => the text after the colon, in one line, without the semicolon. Only
		 *	a rule that stands on the top level counts (or in the at-rule that is asked for), and only the first one whose selector is :root and
		 *	nothing else; comments are not read, and a name that is set twice is what the last line of the rule says, as css reads it
		 *
		 *	@param		string		$css
		 *	@param		string		$in						The prelude of the at-rule the rule stands in, '@layer nino.reset'; '' for the top level
		 *
		 *	@return 	array|null								An empty map where it has no such rule, null where the css cannot be read
		 */
		public static function rootRule( string $css, string $in = '' ): ?array {

			$items = self::_items( $css );

			if( $items === null )
				return null;

			if( $in !== '' ) {

				$inside = null;

				foreach( $items as $item )
					if( isset( $item['rule'] ) === true && preg_replace( '/\s+/', ' ', $item['rule'] ) === $in ) {
						$inside = $item['in'];
						break;
					}

				if( $inside === null )
					return [];

				$items = $inside;
			}

			foreach( $items as $item ) {

				if( isset( $item['rule'] ) === false || strtolower( $item['rule'] ) !== ':root' )
					continue;

				$set = [];

				foreach( $item['in'] as $line )
					if( isset( $line['declaration'] ) === true && preg_match( '/^(--[A-Za-z0-9_-]+)\s*:(.*)$/s', $line['declaration'], $match ) === 1 )
						$set[$match[1]] = trim( (string) preg_replace( '/\s+/', ' ', $match[2] ) );

				return $set;
			}

			return [];
		}

		/**
		 *	The statements of a stylesheet on its top level, see _blocks(): no comment, no string, and a byte order mark at the start is no part of the css
		 *
		 *	@param		string		$css
		 *
		 *	@return 	array|null								null where the css cannot be read
		 */
		private static function _items( string $css ): ?array {

			$plain = self::_bare( str_starts_with( $css, "\xEF\xBB\xBF" ) === true ? substr( $css, 3 ) : $css, $escapedAt );

			if( $plain === null || preg_match( '/["\']|\/\*/', $plain ) === 1 )
				return null;

			$items = [];
			$at = 0;

			return self::_blocks( $plain, $at, 0, $items ) === false || $at < strlen( $plain ) ? null : $items;
		}

		/**
		 *	The custom properties that a :root rule after the first one sets - on the top level, or in a @media or @supports rule on it: the page would
		 *	show their value, and the first rule is where the default of a token is read
		 *
		 *	@param		string		$css
		 *
		 *	@return 	array										The names; [] where there are none or the css cannot be read
		 */
		public static function rootLater( string $css ): array {

			$items = self::_items( $css );
			$seen = false;
			$later = [];

			foreach( $items ?? [] as $item ) {

				if( isset( $item['rule'] ) === false )
					continue;

				$rules = [ $item ];

				if( preg_match( '/^@(?:media|supports)\b/i', $item['rule'] ) === 1 )
					$rules = array_filter( $item['in'], static fn( array $inner ): bool => isset( $inner['rule'] ) === true );

				foreach( $rules as $rule )
					if( strtolower( $rule['rule'] ) === ':root' ) {

						if( $seen === true || $rules !== [ $item ] )
							foreach( $rule['in'] as $line )
								if( isset( $line['declaration'] ) === true && preg_match( '/^(--[A-Za-z0-9_-]+)\s*:/', $line['declaration'], $match ) === 1 )
									$later[$match[1]] = true;

						if( $rules === [ $item ] )
							$seen = true;
					}
			}

			return array_keys( $later );
		}

		/**
		 *	Whether a value is one a token takes, by its kind (what a theme may set a token to):
		 *
		 *	- space, text, length: a share of the default of the token, N% with N from 1 to 1000 (two decimals at most), or a length of its own - a number
		 *	  with rem, px, em, ch, vw or vh, or 0. No calc(), no var(), no min(). A token of the kind length that says 'signed' takes a fixed length with
		 *	  a minus as well, -0.02em or -1px: not -0, which has no unit, and not -5%
		 *	- number: a number from 'min' to 'max' that is a whole number of 'step' above 'min'
		 *	- time: a number with s or ms
		 *	- choice: one of the words of 'options'
		 *	- colour: one of COLOURS; font: one of FONTS; gradient: one of GRADIENTS
		 *
		 *	@param		array			$token				A token of a group, as groups() gives it (with its 'default'), or an entry of PAGE
		 *	@param		mixed			$value
		 *
		 *	@return 	bool
		 */
		public static function validValue( array $token, mixed $value ): bool {

			$kind = $token['kind'] ?? null;

			if( is_string( $kind ) === false || is_string( $value ) === false )
				return false;

			switch( $kind ) {

				case 'space':
				case 'text':
				case 'length':

					// A share is a share of a length: of a default that is a bare number, 0 or 1.5, it is none - calc( ( 0 ) * 1.5 ) is no length
					if( self::_share( $value ) !== null )
						return is_string( $token['value'] ?? $token['default'] ?? null ) === true && trim( (string) ( $token['value'] ?? $token['default'] ) ) !== ''
							&& preg_match( self::NUMBER, trim( (string) ( $token['value'] ?? $token['default'] ) ) ) !== 1;

					if( self::_length( $value ) !== null )
						return true;

					return $kind === 'length' && ( $token['signed'] ?? null ) === true && preg_match( self::SIGNED, $value ) === 1;

				case 'number':

					if( preg_match( self::NUMBER, $value ) !== 1 || is_numeric( $token['min'] ?? null ) === false || is_numeric( $token['max'] ?? null ) === false || is_numeric( $token['step'] ?? null ) === false || $token['step'] <= 0 )
						return false;

					$number = (float) $value;

					if( $number < $token['min'] || $number > $token['max'] )
						return false;

					// A step is counted from min, and a float is not exact: a value is on the grid where it is within a millionth of a step of it
					$steps = ( $number - $token['min'] ) / $token['step'];

					return abs( $steps - round( $steps ) ) < 1e-6;

				case 'time':
					return preg_match( self::TIME, $value ) === 1;

				case 'choice':
					return is_array( $token['options'] ?? null ) === true && in_array( $value, array_map( 'strval', array_keys( $token['options'] ) ), true ) === true;

				case 'colour':
					return in_array( $value, self::COLOURS, true );

				case 'font':
					return in_array( $value, self::FONTS, true );

				case 'gradient':
					return in_array( $value, self::GRADIENTS, true );
			}

			return false;
		}

		/**
		 *	The text of a value for the css, which a theme sets a token to (see validValue() for what a value is):
		 *
		 *	- N% of a token of the kind space, text or length: calc( ( <default> ) * <N / 100> ); of a token of the page, whose default is its 'value', the
		 *	  factor of the brand goes in once for the kinds space and text: calc( ( <value> ) * <N / 100> * var(--brand-scale-space) ). A value that reads
		 *	  --page-space-N or --page-text-N (--page-gutter, --page-scroll-pad) has the factor in it already, and gets no second
		 *	- a length of the kind space or text in rem, px, ch, vw or vh: calc( <length> * var(--brand-scale-space) ), and --brand-scale-text for text,
		 *	  so that a fixed value grows with the brand as well; em, which follows the size of the text already, and every length of the kind length,
		 *	  a signed one included, as written; 0 is written 0px
		 *	- number, time and choice as written; colour var(--brand-<word>), font var(--brand-font-<word>); gradient none, or var(--page-<word>)
		 *
		 *	@param		array			$token				See validValue()
		 *	@param		string		$value				A value validValue() takes
		 *
		 *	@return 	string
		 *
		 *	@throws		\InvalidArgumentException		Where validValue() says no: callers ask it first
		 */
		public static function written( array $token, string $value ): string {

			if( self::validValue( $token, $value ) === false )
				throw new \InvalidArgumentException( 'Components: "'. self::_shown( $value ). '" is no value of the token "'. self::_shown( (string) ( $token['token'] ?? '' ) ). '"' );

			switch( $token['kind'] ) {

				case 'space':
				case 'text':
				case 'length':

					$factor = $token['kind'] === 'length' ? null : 'var(--brand-scale-'. $token['kind']. ')';
					$share = self::_share( $value );

					if( $share !== null ) {

						$page = isset( $token['value'] ) === true;
						$base = (string) ( $page === true ? $token['value'] : $token['default'] );

						// The factor stands once: a value of the page that reads another token of the page has it by that token
						if( $page === true && $factor !== null && preg_match( '/var\(--page-(?:space|text)-\d\)/', $base ) !== 1 )
							return 'calc( ( '. $base. ' ) * '. $share. ' * '. $factor. ' )';

						return 'calc( ( '. $base. ' ) * '. $share. ' )';
					}

					if( $factor !== null && preg_match( self::LENGTH, $value, $length ) === 1 && in_array( $length[2], [ 'rem', 'px', 'ch', 'vw', 'vh' ], true ) === true )
						return 'calc( '. $value. ' * '. $factor. ' )';

					// A zero with no unit is no length inside a calc() or a min(), where the token is read: it is written with one
					return $value === '0' ? '0px' : $value;

				case 'colour':
					return 'var(--brand-'. $value. ')';

				case 'font':
					return 'var(--brand-font-'. $value. ')';

				case 'gradient':
					return $value === 'none' ? 'none' : 'var(--page-'. $value. ')';
			}

			return $value;
		}

		/**
		 *	The custom properties that are written beside a token for a value, property => text: a token of the kind gradient has the writing
		 *	that is readable on it, <token>-on, var(--page-<word>-on) for a gradient - the writing on the gradient as the page has it - and initial for none.
		 *	The switch of a gradient of the page ('beside' in its entry) writes that writing too: --page-<word>-on is initial where the gradient is off, so that a
		 *	token on it falls back to its own writing, and var(--brand-on-<word>) where it is on. initial is written and not left out: a
		 *	custom property is inherited, so that a look that sets the token to none would keep the writing of the gradient of :root. Every other kind has none
		 *
		 *	@param		array			$token				See validValue()
		 *	@param		string		$value				A value validValue() takes
		 *
		 *	@return 	array<string, string>
		 *
		 *	@throws		\InvalidArgumentException		Where validValue() says no: callers ask it first
		 */
		public static function siblings( array $token, string $value ): array {

			if( self::validValue( $token, $value ) === false )
				throw new \InvalidArgumentException( 'Components: "'. self::_shown( $value ). '" is no value of the token "'. self::_shown( (string) ( $token['token'] ?? '' ) ). '"' );

			// The switch of a gradient of the page names the writing on that gradient: off leaves it initial, which no token that reads it can use
			if( is_array( $token['beside'] ?? null ) === true )
				return [ $token['beside']['property'] => $value === 'none' ? 'initial' : $token['beside']['on'] ];

			if( $token['kind'] !== 'gradient' )
				return [];

			return [ $token['token']. '-on' => $value === 'none' ? 'initial' : 'var(--page-'. $value. '-on)' ];
		}

		/**
		 *	Whether a value is the directions of a look: a list of one to three different words of DIRECTIONS, in the order of DIRECTIONS
		 *
		 *	@param		mixed			$value
		 *
		 *	@return 	bool
		 */
		public static function directionsValid( mixed $value ): bool {

			if( is_array( $value ) === false || array_is_list( $value ) === false || $value === [] || count( $value ) > 3 )
				return false;

			$at = -1;

			foreach( $value as $word ) {

				$found = is_string( $word ) === true ? array_search( $word, self::DIRECTIONS, true ) : false;

				if( $found === false || $found <= $at )
					return false;

				$at = $found;
			}

			return true;
		}

		/**
		 *	Whether a text has the form of a value of some kind - a share, a length with or without a minus, a number, a time or a word - for a token whose
		 *	kind is not known
		 *
		 *	@param		mixed			$value
		 *
		 *	@return 	bool
		 */
		public static function validForm( mixed $value ): bool {
			return is_string( $value ) === true && ( self::_share( $value ) !== null || self::_length( $value ) !== null || preg_match( self::SIGNED, $value ) === 1 || preg_match( self::NUMBER, $value ) === 1 || preg_match( self::TIME, $value ) === 1 || preg_match( '/^[a-z][a-z0-9-]*$/D', $value ) === 1 );
		}

		/**
		 *	The factor of a share: '120%' is '1.2'. Done in whole numbers, since a float prints '1.0999999999999999' for some
		 *
		 *	@param		string		$value
		 *
		 *	@return 	string|null								null where it is no share from 1% to 1000%
		 */
		private static function _share( string $value ): ?string {

			if( preg_match( self::SHARE, $value, $found ) !== 1 )
				return null;

			// Hundredths of a percent, so that the factor is those over ten thousand
			$hundredths = (int) $found[1] * 100 + (int) str_pad( $found[2] ?? '', 2, '0' );

			if( $hundredths < 100 || $hundredths > 100000 )
				return null;

			$whole = intdiv( $hundredths, 10000 );
			$fraction = rtrim( str_pad( (string) ( $hundredths % 10000 ), 4, '0', STR_PAD_LEFT ), '0' );

			return $whole. ( $fraction === '' ? '' : '.'. $fraction );
		}

		/**
		 *	Whether a value is a length of its own: a number with rem, px, em, ch, vw or vh, or 0
		 *
		 *	@param		string		$value
		 *
		 *	@return 	string|null								The value, null where it is none
		 */
		private static function _length( string $value ): ?string {
			return $value === '0' || preg_match( self::LENGTH, $value ) === 1 ? $value : null;
		}

		/**
		 *	What the demo of a group - groups/<group>/demo.tpl - does against the rule of its file. A demo is a short piece of a page
		 *	made of components with texts of its own, which a caller draws with \Nino\Html::renderSource() to show what the tokens
		 *	of the group do; it is read as html+ (\Nino\Markup::parse()), and it is a template of the feature, so that it
		 *	is checked as one is:
		 *
		 *	- at most TEMPLATE_LENGTH bytes, no null byte, utf-8, not empty
		 *	- read with no note: every call closed, no stray end, nothing deeper than the parser reads, nothing it gives up on
		 *	- no [[: a textfill is a text of the project, and so is what a fixed text would fill in
		 *	- every call is of a component named in $names - those of its own feature and of the features it is built on: the ones it requires, and those they require
		 *	- no source that names something of the project: a call has none, but a picture that is one of
		 *	  \Nino\Images::PLACEHOLDERS or the type of elements that is one of \Nino\Elements::PLACEHOLDERS - and no value of
		 *	  an attribute that begins like a reference (~, / or .), which a text, a link or a picture would read as one, unless it
		 *	  is such a picture. Below a call of that type, and only there, a source or a value that is a dot and the name of
		 *	  a field of its model - .title - is the field of the element of the round
		 *
		 *	\Nino\Features::readComponents() asks it of the demo of every group
		 *
		 *	@param		string		$source				The text of the demo
		 *	@param		array			$names				The names of the components it may call
		 *	@param		array			$containers		name => true for a container, false for a leaf, of the names whose kind is known
		 *
		 *	@return 	string|null								What it does wrong, as the rest of a sentence ("is longer than ..."); null where it keeps the rule
		 */
		public static function demoProblem( string $source, array $names, array $containers = [] ): ?string {

			if( strlen( $source ) > self::TEMPLATE_LENGTH )
				return 'is longer than '. self::TEMPLATE_LENGTH. ' bytes';

			if( str_contains( $source, "\0" ) === true )
				return 'holds a null byte';

			if( preg_match( '//u', $source ) !== 1 )
				return 'is not utf-8';

			if( trim( $source ) === '' )
				return 'is empty';

			if( str_contains( $source, '[[' ) === true )
				return 'holds "[[", the beginning of a textfill: a demo has texts of its own and reads none of the project\'s';

			$notes = [];
			$nodes = \Nino\Markup::parse( $source, $containers, $notes );

			if( $notes !== [] )
				return 'is not read as html+ without a note: '. $notes[0]['code']. ( $notes[0]['name'] === '' ? '' : ' of "'. self::_shown( $notes[0]['name'] ). '"' ). ' at '. $notes[0]['offset'];

			return self::_demoNodes( $nodes, $names );
		}

		/**
		 *	The calls of a demo, deepest included, against what demoProblem() asks of each
		 *
		 *	@param		array			$nodes				What \Nino\Markup::parse() answered
		 *	@param		array			$names				The names a call may have
		 *	@param		string|null	$type					The type of elements of the call these are below, null outside of one
		 *
		 *	@return 	string|null								The first thing that is wrong, null where nothing is
		 */
		private static function _demoNodes( array $nodes, array $names, ?string $type = null ): ?string {

			foreach( $nodes as $node ) {

				if( isset( $node['n'] ) === false )
					continue;

				if( in_array( $node['n'], $names, true ) === false )
					return 'calls "'. self::_shown( $node['n'] ). '", which is no component of its feature or of a feature it requires';

				$loop = isset( \Nino\Elements::PLACEHOLDERS[$node['s']] ) === true;
				$inside = $loop === true ? $node['s'] : $type;

				if( $node['s'] !== '' && $loop === false && isset( \Nino\Images::PLACEHOLDERS[$node['s']] ) === false && self::_demoField( $node['s'], $type ) === false )
					return 'gives "'. self::_shown( $node['n'] ). '" a source - '. self::_shown( $node['s'] ). ' - which is a text, a field or a picture of the project\'s';

				foreach( $node['a'] as $attribute => $value )
					if( is_string( $value ) === true && $value !== '' && strpos( '~/.', $value[0] ) !== false && isset( \Nino\Images::PLACEHOLDERS[$value] ) === false && self::_demoField( $value, $type ) === false )
						return 'gives "'. self::_shown( $node['n'] ). '" a value for "'. self::_shown( (string) $attribute ). '" that begins like a reference of the project\'s';

				$problem = is_array( $node['c'] ?? null ) === true ? self::_demoNodes( $node['c'], $names, $inside ) : null;

				if( $problem !== null )
					return $problem;
			}

			return null;
		}

		/**
		 *	Whether a source or a value of a demo is a field of the element of a round: a dot and the name of a field of the
		 *	model of the type of elements the call around it has, which is one of \Nino\Elements::PLACEHOLDERS
		 *
		 *	@param		string			$reference			As it is written
		 *	@param		string|null	$type					The type of the loop the call stands in; null outside of one
		 *
		 *	@return 	bool
		 */
		private static function _demoField( string $reference, ?string $type ): bool {

			return $type !== null && $reference !== '' && $reference[0] === '.' && isset( \Nino\Elements::PLACEHOLDERS[$type]['model'][substr( $reference, 1 )] ) === true;
		}

		/**
		 *	What a standard part - the css of a group - does against the rule of mixing. It is read as css is - comments, strings
		 *	with their escapes, blocks - and not searched for patterns:
		 *
		 *	- no backslash outside a string: a part spells no name, selector or function with an escape
		 *	- every selector has a class of its own components (the name, or the name and a hyphen and more), or is :root; a class
		 *	  of another component, an id and an attribute selector on the class are none of its business, and neither is a
		 *	  selector with no class of its own (a type, `*`)
		 *	- it reads only --brand-..., --page-... and the tokens of its own components (--<component>-...) and sets only the
		 *	  latter, :root among the selectors as well
		 *	- no !important, no @import, @layer, @namespace, @charset or @property, and nothing that loads from outside or from another
		 *	  element: url(), image(), image-set(), -webkit-image-set(), src(), element(), cross-fade(), in any case
		 *
		 *	\Nino\Features::readComponents() asks it of the part of every group, and a suite of a feature asks it of the
		 *	parts it ships
		 *
		 *	@param		string		$css					The text of the part
		 *	@param		array			$components		The names of the components of the group
		 *
		 *	@return 	array										What it does wrong, one sentence each; [] where it keeps the rule
		 */
		public static function partProblems( string $css, array $components ): array {

			return array_values( array_unique( array_column( self::_problems( $css, $components ), 'text' ) ) );
		}

		/**
		 *	What partProblems() finds, by code: [ 'code' => a key of CSS_WHY, 'params' => what the sentence puts in, 'text' => the sentence, 'line' => the line or null ]
		 *	for each place; a finding of a class or of a token has 'name' as well, the name as it is written, which 'params' shows cut at NAME_LENGTH characters. \Nino\Packages
		 *	reads the code to tell the findings that name a class or a token from the others, and the count to tell a list that was cut at FINDINGS
		 *
		 *	@param		string		$css					The text of the part
		 *	@param		array			$components		The names of the components of the group
		 *
		 *	@return 	array
		 */
		public static function partFindings( string $css, array $components ): array {

			return self::_problems( $css, $components );
		}

		/**
		 *	What a stylesheet of a part or of a theme can do wrong, by code: the English sentence for the log, with %s where a name goes. A finding is
		 *	[ 'code' => a key of this list, 'params' => what the sentence puts in, 'text' => the sentence, 'line' => the line of the css or null ], so that a
		 *	tool can say it in its own words by the code and the params and keep the sentence as the fallback
		 */
		public const array CSS_WHY = [
			'unreadable'			=> 'cannot be read: a string or a comment is never closed, or it is too long for the check',
			'braces'					=> 'cannot be read: its braces do not balance, or it is nested too deep',
			'escape'					=> 'uses an escape (a backslash), which a part has no use for',
			'token-set'				=> 'sets %s, which is no token of its own components',
			'token-read'			=> 'reads %s, which is no token of the brand, of the page or of its own components',
			'important'				=> 'uses !important',
			'url'							=> 'uses url()',
			'loads'						=> 'loads from outside: it uses image-set() or src()',
			'picture'					=> 'uses image(), element() or cross-fade(), which take a picture from outside or from another element',
			'at'							=> 'uses @%s',
			'selector-deep'		=> 'has a selector with functions nested too deep: %s',
			'selector-empty'	=> 'has an empty selector',
			'selector-brackets'	=> 'has a selector whose brackets do not close: %s',
			'selector-more'		=> 'meets more than classes - an element, an id, the universal selector, an attribute selector or a class that is not written like the ones of the components: %s',
			'selector-noclass'	=> 'has a part of a selector with no class of its own: %s',
			'selector-nth'		=> 'has a :%s() that is not read: %s',
			'selector-function'	=> 'uses :%s(), which a theme.css has no use for: %s',
			'class-foreign'		=> 'meets the class .%s, which is no class of its own components',
			'id'							=> 'meets an id: %s',
			'attribute-class'	=> 'meets the classes of the page by an attribute selector: %s',
			'selector-own'		=> 'has a selector with no class of its own components: %s',
			'markup'					=> 'holds "%s", which would end or open markup where the css is put',
			'font-face'				=> 'uses @font-face',
			'expression'			=> 'uses expression()',
			'binding'					=> 'uses -moz-binding or behavior',
			'src-property'		=> 'sets src, which loads a file or a font from outside: a theme has no use for it',
			'page'						=> 'uses @page, which sets what a printed page looks like and is the page\'s, not a theme\'s',
			'attr'						=> 'uses attr(), which reads the markup of the page into the css and can take a file from it',
			'control'					=> 'holds a control character (code %s), which no css has a use for',
			'page-look'				=> 'has a selector that does not start with the class .page--look-%s of its look: %s',
			'page-look-nest'	=> 'has a nested selector that names the rule it stands in inside a function: %s',
			'page-look-name'	=> 'is the css of a look whose name is no slug of lower case words joined by hyphens: %s',
		];

		/**
		 *	One finding of a stylesheet, by its code (see CSS_WHY)
		 *
		 *	@param		string		$code
		 *	@param		array			$params				What the sentence puts in, in the order of its %s
		 *
		 *	@return 	array											[ 'code', 'params', 'text', 'line' => null ]
		 */
		private static function _found( string $code, array $params = [] ): array {
			return [ 'code' => $code, 'params' => $params, 'text' => vsprintf( self::CSS_WHY[$code], $params ), 'line' => null ];
		}

		/**
		 *	The findings of a list, one for each code and params, the first line standing
		 *
		 *	@param		array			$findings
		 *
		 *	@return 	array
		 */
		private static function _unique( array $findings ): array {

			$seen = [];

			// One finding for each place: the same thing wrong in two lines is two findings, each with its line. At most FINDINGS of them
			foreach( $findings as $found ) {

				$seen[$found['code']. "\0". implode( "\0", $found['params'] ). "\0". (string) $found['line']] ??= $found;

				if( count( $seen ) >= self::FINDINGS )
					break;
			}

			return array_values( $seen );
		}

		// How many findings of one stylesheet are told at most: a stylesheet that is wrong in thousands of places is refused with the first of them
		public const int FINDINGS = 500;

		/**
		 *	Where the lines of a text begin: the offsets after each line break, a lone CR, CRLF and LF alike. Made once for a text and
		 *	asked with lineOf()
		 *
		 *	@param		string		$text
		 *
		 *	@return 	array<int, int>								Offsets, the first is 0
		 */
		private static function _starts( string $text ): array {

			$starts = [ 0 ];

			if( preg_match_all( '/\r\n|\r|\n/', $text, $breaks, PREG_OFFSET_CAPTURE ) > 0 )
				foreach( $breaks[0] as [ $break, $offset ] )
					$starts[] = $offset + strlen( $break );

			return $starts;
		}

		/**
		 *	The line an offset stands on, by a binary search in the line starts of the text
		 *
		 *	@param		array			$starts				See _starts()
		 *	@param		int				$offset
		 *
		 *	@return 	int												1 for the first line
		 */
		private static function _lineOf( array $starts, int $offset ): int {

			$low = 0;
			$high = count( $starts ) - 1;

			while( $low < $high ) {

				$middle = intdiv( $low + $high + 1, 2 );

				if( $starts[$middle] <= $offset )
					$low = $middle;
				else
					$high = $middle - 1;
			}

			return $low + 1;
		}

		/**
		 *	Whether the theme rule is the one that is asked: a few more things than a part's rule refuses (src, @page, attr())
		 */
		private static bool $themeRule = false;

		/**
		 *	The look of the page whose css is checked, with the theme rule: every selector starts with its class. null for any other css
		 */
		private static ?string $pageLook = null;

		/**
		 *	A stylesheet without its comments and the text of its strings
		 *
		 *	@param		string		$css
		 *	@param		int|null	$escapedAt		(reference) The offset of the first backslash outside of a string, null where there is none
		 *
		 *	@return 	string|null								null where the check cannot read it
		 */
		private static function _bare( string $css, ?int &$escapedAt ): ?string {

			$escapedAt = null;

			// Comments become a blank, a string is what it is without its text, a backslash outside of one is said. What they held of line breaks stays,
			// a break for each, so that an offset of the result is on the line it was on
			return preg_replace_callback( '~/\*.*?\*/|"(?:[^"\\\\\n]|\\\\.)*"|\'(?:[^\'\\\\\n]|\\\\.)*\'|\\\\~s', static function( array $found ) use ( &$escapedAt ): string {

				if( $found[0][0] === '\\' && $escapedAt === null )
					$escapedAt = $found[0][1];

				$breaks = (string) str_repeat( "\n", preg_match_all( '/\r\n|\r|\n/', $found[0][0] ) ?: 0 );

				return $found[0][0][0] === '/' ? ' '. $breaks : ( $found[0][0] === '\\' ? ' ' : "\x01". $breaks );
			}, $css, -1, $count, PREG_OFFSET_CAPTURE );
		}

		/**
		 *	The check of partProblems() and themeProblems()
		 *
		 *	@param		string			$css
		 *	@param		array|null	$components		The names of the components of the group; null for a theme, whose names are held to their form
		 *
		 *	@return 	array
		 */
		private static function _problems( string $css, ?array $components ): array {

			$problems = [];
			$escapedAt = null;
			$plain = self::_bare( $css, $escapedAt );

			$starts = self::_starts( $css );

			if( $plain === null ) {
				$found = self::_found( 'unreadable' );
				$found['line'] = 1;
				return [ $found ];
			}

			$plainStarts = self::_starts( $plain );

			if( preg_match( '/["\']|\/\*/', $plain, $open, PREG_OFFSET_CAPTURE ) === 1 ) {
				$found = self::_found( 'unreadable' );
				$found['line'] = self::_lineOf( $plainStarts, $open[0][1] );
				return [ $found ];
			}

			if( $escapedAt !== null ) {
				$found = self::_found( 'escape' );
				$found['line'] = self::_lineOf( $starts, $escapedAt );
				$problems[] = $found;
			}

			$items = [];
			$at = 0;

			if( self::_blocks( $plain, $at, 0, $items ) === false || $at < strlen( $plain ) ) {
				$found = self::_found( 'braces' );
				$found['line'] = self::_lineOf( $plainStarts, max( 0, min( $at, strlen( $plain ) - 1 ) ) );
				return array_merge( $problems, [ $found ] );
			}

			self::_checkPart( $items, $components, false, $problems, false, $plainStarts );

			return self::_unique( $problems );
		}

		/**
		 *	What the css of a THEME - theme.css, the free stylesheet a theme package brings besides its parts - does against the rule of mixing. Whether a theme is
		 *	valid does not depend on the site it is checked on - on the features that are on or installed - so the rule of a part, partProblems(), is held over the
		 *	FORM of a name and not over the names of the components of the register:
		 *
		 *	- a selector is made of class selectors only - a class is written as the classes of the components are: lower case letters, digits, hyphens and
		 *	  underscores, starting with a letter - with pseudo classes and pseudo elements and the combinators between them (a blank, >, +, ~, and & where the rule
		 *	  it stands in is made of classes). Whether a class belongs to a component of this site is not asked: a class that meets nothing here does no harm. An element,
		 *	  an id, the universal selector and an attribute selector are refused
		 *	- EVERY compound of a selector - the part between two combinators, the last one and the one behind ~, + and > as well, in a nesting with & and in the arguments of
		 *	  :is(), :where(), :not() and :has() - carries a class of its own outside of any function: nothing in a theme.css is a rule about "any element"
		 *	- a custom property is set where it is written as the token of a component (--<name>-..., and neither --brand-... nor --page-...) and read where it is one
		 *	  of those, a --brand-... or a --page-...
		 *	- no @import, @layer, @namespace, @charset, @property, no !important, no url(), image(), image-set(), src(), element(), cross-fade(), no backslash outside a string
		 *
		 *	A theme as a whole adds what a part has no cause to do and a stylesheet that is put into a page as it is must not:
		 *
		 *	- no @font-face: a font is the business of the Typefaces, not of a stylesheet that is checked for what it loads
		 *	- no "</" and no "<!--" anywhere, comments and strings too: put in a style element, the first ends it and the page after it is the css's
		 *	- no expression(), -moz-binding or behavior: the old ways to run a script from css
		 *	- no src: (the property that loads a file or a font from outside a @font-face, which is refused anyway), no @page (what a printed page looks like is the page's), no
		 *	  attr() (it reads the markup of the page into the css and can take a file from it) and no control character but a tab and the line breaks. @keyframes are allowed:
		 *	  their steps are declarations held to this same rule, they load nothing and act only through the classes that name the animation
		 *
		 *	- the at-rules are a list of what may stand: @media, @supports, @container and the steps of @keyframes. Any other - @view-transition, which acts on the whole
		 *	  website, among them, and one that CSS brings later - is refused until it is thought through. A part keeps the list of what it has none of
		 *
		 *	What is found is said with the line of the place it stands on, a finding for each place (see themeFindings() for the code and the params of each sentence)
		 *
		 *	@param		string		$css					The text of theme.css
		 *
		 *	@return 	array										What it does wrong, one sentence each; [] where it keeps the rule
		 */
		public static function themeProblems( string $css ): array {
			return self::_sentences( self::themeFindings( $css ) );
		}

		/**
		 *	The sentences of findings, each with the line it stands on
		 *
		 *	@param		array			$findings			See themeFindings()
		 *
		 *	@return 	array
		 */
		private static function _sentences( array $findings ): array {

			$sentences = [];

			foreach( $findings as $found )
				$sentences[] = $found['code'] === 'markup' ? vsprintf( 'holds "%s" (line %s), which would end or open markup where the css is put', [ $found['params'][0], $found['line'] ] )
					: $found['text']. ( $found['line'] !== null ? ' (line '. $found['line']. ')' : '' );

			return array_values( array_unique( $sentences ) );
		}

		/**
		 *	What the css of a LOOK OF THE PAGE does wrong: the rule of themeProblems() - a look of the page is a stylesheet of a theme, put into the page as
		 *	theme.css is - and, besides, the rule that keeps the look on the pages that have it: every selector starts with the class .page--look-<look>.
		 *	A look of the page is written as a class of the <html> of the page that has it (see pageClasses()), so what a selector names first is that class, and
		 *	the rule is in the first compound of the selector, outside of any function:
		 *
		 *	- :root.page--look-x { ... } and .page--look-x .section { ... }, in a list of selectors every member of it, in @media, @supports and @container, and
		 *	  in a rule that is nested in such a rule, where the rules inside are relative to the class (a & in a function of a nested selector - :not(&) - is
		 *	  the way out of that and is refused)
		 *	- not :root alone, not a class of another look, not the class in :is(), :where(), :not() or :has() alone, no element (as in a theme.css)
		 *
		 *	The custom properties of the page (--page-...) are set by the tokens of the look, whose values are written by the one who writes the look to a
		 *	stylesheet, and by no rule of the css: as in a theme.css, no --page-... is set here (see _ownToken())
		 *
		 *	@param		string		$css					The text of parts/page/looks/page.<look>.css
		 *	@param		string		$look					The look: a slug of lower case words joined by hyphens, at most NAME_LENGTH characters
		 *
		 *	@return 	array										What it does wrong, one sentence each; [] where it keeps the rule
		 */
		public static function pageLookProblems( string $css, string $look ): array {
			return self::_sentences( self::pageLookFindings( $css, $look ) );
		}

		/**
		 *	What the css of a look of the page does wrong, as findings: the rule of pageLookProblems() with a code, the params of its sentence, the English sentence
		 *	and the line, as themeFindings() has them
		 *
		 *	@param		string		$css
		 *	@param		string		$look
		 *
		 *	@return 	array										[] where it keeps the rule
		 */
		public static function pageLookFindings( string $css, string $look ): array {

			if( strlen( $look ) > self::NAME_LENGTH || preg_match( self::NAME, $look ) !== 1 )
				return [ self::_found( 'page-look-name', [ self::_shown( $look ) ] ) ];

			return self::_themeFindings( $css, $look );
		}

		/**
		 *	What the css of a theme does wrong, as findings: the rule of themeProblems() with a code, the params of its sentence, the English sentence and the
		 *	line of the css it stands on - [ 'code' => a key of CSS_WHY, 'params' => [ ... ], 'text' => the sentence, 'line' => int|null ], one for each code and
		 *	params - so that a tool says it in its own words and keeps the sentence for the log. A theme.css has no use for src:, @page, attr() and control
		 *	characters besides what a part has none of: it loads nothing, sets no mark of the brand or the page, and acts through classes alone. @keyframes stay
		 *	(they hold declarations that are held to the same rule, load nothing, and act only through the classes that name the animation)
		 *
		 *	@param		string		$css					The text of theme.css
		 *
		 *	@return 	array										[] where it keeps the rule
		 */
		public static function themeFindings( string $css ): array {
			return self::_themeFindings( $css, null );
		}

		/**
		 *	The findings of themeFindings(), and with a look of the page the findings of pageLookFindings()
		 *
		 *	@param		string		$css
		 *	@param		string|null	$look					The look whose css it is; null for the css of a theme
		 *
		 *	@return 	array
		 */
		private static function _themeFindings( string $css, ?string $look ): array {

			$findings = [];
			$put = static function( string $code, array $params, string $text, string $pattern ) use ( &$findings ): void {

				if( preg_match_all( $pattern, $text, $found, PREG_OFFSET_CAPTURE ) < 1 )
					return;

				$starts = self::_starts( $text );

				foreach( array_slice( $found[0], 0, self::FINDINGS ) as [ $match, $offset ] ) {

					$one = self::_found( $code, $code === 'markup' ? [ $match ] : ( $code === 'control' ? [ (string) ord( $match ) ] : $params ) );
					$one['line'] = self::_lineOf( $starts, $offset );
					$findings[] = $one;
				}
			};

			$put( 'markup', [], $css, '/<\/|<!--/' );
			$put( 'control', [], $css, '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/' );

			// Without its comments - their line breaks kept - what a comment says is not what the css does
			$bare = (string) preg_replace_callback( '~/\*.*?\*/~s', static fn( array $comment ): string => ' '. str_repeat( "\n", preg_match_all( '/\r\n|\r|\n/', $comment[0] ) ?: 0 ), $css );

			$put( 'font-face', [], $bare, '/@font-face\b/i' );
			$put( 'expression', [], $bare, '/(?<![A-Za-z0-9_-])expression\s*\(/i' );
			$put( 'binding', [], $bare, '/-moz-binding\b|(?<![A-Za-z0-9_-])behavior\s*:/i' );

			self::$themeRule = true;
			self::$pageLook = $look;

			try {
				$findings = array_merge( $findings, self::_problems( $css, null ) );
			}
			finally {
				self::$themeRule = false;
				self::$pageLook = null;
			}

			return self::_unique( $findings );
		}

		/**
		 *	The blocks of css: the statements one level holds, each a rule - its prelude and what it holds - or a declaration
		 *
		 *	@param		string		$css					Without comments and without the text of strings
		 *	@param		int				$at						(reference) Where to read from, and where it stopped
		 *	@param		int				$depth
		 *	@param		array			$items				(reference) [ 'rule' => prelude, 'in' => items ] or [ 'declaration' => text ]
		 *
		 *	@return 	bool										Whether the blocks balance
		 */
		private static function _blocks( string $css, int &$at, int $depth, array &$items ): bool {

			if( $depth > 16 )
				return false;

			$length = strlen( $css );

			while( $at < $length ) {

				$stop = strcspn( $css, ';{}', $at );
				$text = trim( substr( $css, $at, $stop ) );
				$from = $at + strspn( $css, " \t\n\r\f", $at );
				$at += $stop;

				if( $at >= $length ) {

					if( $text !== '' )
						$items[] = [ 'declaration' => $text, 'at' => $from ];

					return $depth === 0;
				}

				$mark = $css[$at++];

				if( $mark === '}' ) {

					if( $text !== '' )
						$items[] = [ 'declaration' => $text, 'at' => $from ];

					return $depth > 0;
				}

				if( $mark === ';' ) {

					if( $text !== '' )
						$items[] = [ 'declaration' => $text, 'at' => $from ];

					continue;
				}

				$inside = [];

				if( self::_blocks( $css, $at, $depth + 1, $inside ) === false )
					return false;

				$items[] = [ 'rule' => $text, 'in' => $inside, 'at' => $from ];
			}

			return $depth === 0;
		}

		/**
		 *	Hold the statements of a part to the rule of mixing
		 *
		 *	@param		array			$items				See _blocks()
		 *	@param		array			$components		The components of the group
		 *	@param		bool			$keyframes		The rules are the steps of an animation: no selectors
		 *	@param		array			$problems			(reference)
		 *	@param		bool			$owned				Whether the rules stand in a rule of the part's own
		 *
		 *	@return 	void
		 */
		private static function _checkPart( array $items, ?array $components, bool $keyframes, array &$problems, bool $owned = false, array $starts = [ 0 ] ): void {

			foreach( $items as $item ) {

				$before = count( $problems );

				if( isset( $item['declaration'] ) === true ) {

					self::_checkDeclaration( $item['declaration'], $components, $problems );
					self::_tag( $problems, $before, $starts, $item['at'], $item['declaration'] );
					continue;
				}

				$prelude = $item['rule'];

				if( str_starts_with( $prelude, '@' ) === true ) {

					self::_checkAt( $prelude, $problems );
					self::_tag( $problems, $before, $starts, $item['at'], $prelude );
					self::_checkPart( $item['in'], $components, preg_match( '/^@(?:-[a-z]+-)?keyframes\b/i', $prelude ) === 1, $problems, $owned, $starts );
					continue;
				}

				// A rule nested in this one stands on its elements with &: that holds where this rule is the part's own
				$inner = $keyframes === false ? self::_checkSelector( $prelude, $components, $problems, $owned ) : false;

				self::_tag( $problems, $before, $starts, $item['at'], $prelude );
				self::_checkPart( $item['in'], $components, false, $problems, $inner, $starts );
			}
		}

		/**
		 *	Give the findings a statement made - from $from on - the line of the place they stand on in it: where the thing that is wrong is, not where the
		 *	statement begins (the url() in the fourth line of a value, the element in the third line of a selector)
		 *
		 *	@param		array			$problems			(reference)
		 *	@param		int				$from					The index of the first finding of the statement
		 *	@param		array			$starts				The line starts of the css the offsets are of, see _starts()
		 *	@param		int				$at						Where the statement starts
		 *	@param		string		$text					The statement: the declaration, or the prelude of a rule
		 *
		 *	@return 	void
		 */
		private static function _tag( array &$problems, int $from, array $starts, int $at, string $text ): void {

			for( $i = $from; $i < count( $problems ); $i++ )
				if( $problems[$i]['line'] === null )
					$problems[$i]['line'] = self::_lineOf( $starts, $at + self::_place( $problems[$i], $text ) );
		}

		/**
		 *	Where in its statement a finding stands: the first place that shows what the finding says, 0 where it says nothing of a place
		 *
		 *	@param		array			$found
		 *	@param		string		$text
		 *
		 *	@return 	int
		 */
		private static function _place( array $found, string $text ): int {

			$patterns = [
				'url'				=> '/(?<![A-Za-z0-9_])url\s*\(/i',
				'loads'			=> '/(?<![A-Za-z0-9_])(?:-[a-z]+-)?(?:image-set|src)\s*\(/i',
				'picture'		=> '/(?<![A-Za-z0-9_])(?:-[a-z]+-)?(?:image|element|cross-fade)\s*\(/i',
				'important'	=> '/!\s*important/i',
				'attr'			=> '/(?<![A-Za-z0-9_-])attr\s*\(/i',
			];

			if( isset( $patterns[$found['code']] ) === true )
				return preg_match( $patterns[$found['code']], $text, $at, PREG_OFFSET_CAPTURE ) === 1 ? $at[0][1] : 0;

			// What the finding names: a token that is read, the compound of a selector, the class, the id
			$name = match( $found['code'] ) {
				'token-read'										=> (string) ( $found['params'][0] ?? '' ),
				'selector-deep', 'selector-brackets', 'selector-more', 'selector-noclass', 'selector-own', 'attribute-class', 'selector-function', 'selector-nth', 'page-look', 'page-look-nest' => (string) end( $found['params'] ),
				'class-foreign'									=> '.'. (string) ( $found['params'][0] ?? '' ),
				'id'														=> '#',
				default													=> '',
			};

			$name = preg_replace( '/\.\.\.$/', '', $name );
			$at = $name === '' || $name === null ? false : strpos( $text, $name );

			return $at === false ? 0 : $at;
		}

		/**
		 *	A declaration, or an at-rule that has no block (@import "x";)
		 *
		 *	@param		string		$text
		 *	@param		array			$components
		 *	@param		array			$problems			(reference)
		 *
		 *	@return 	void
		 */
		private static function _checkDeclaration( string $text, ?array $components, array &$problems ): void {

			if( str_starts_with( $text, '@' ) === true ) {

				self::_checkAt( $text, $problems );
				return;
			}

			$colon = strpos( $text, ':' );

			if( $colon === false )
				return;

			$property = trim( substr( $text, 0, $colon ) );
			$value = substr( $text, $colon + 1 );

			if( str_starts_with( $property, '--' ) === true && self::_ownToken( $property, $components ) === false )
				$problems[] = [ 'name' => $property ] + self::_found( 'token-set', [ self::_shown( $property ) ] );

			// What a theme has no use for besides: src, which loads, and attr(), which reads the page's markup into the css and can take a file from it
			// (a @keyframes stays: its steps hold declarations that are held to this same rule, load nothing, and act only through the classes that name the animation)
			if( self::$themeRule === true ) {

				if( strtolower( $property ) === 'src' )
					$problems[] = self::_found( 'src-property' );

				if( preg_match( '/(?<![A-Za-z0-9_-])attr\s*\(/i', $value ) === 1 )
					$problems[] = self::_found( 'attr' );
			}

			if( preg_match( '/!\s*important/i', $value ) === 1 )
				$problems[] = self::_found( 'important' );

			if( preg_match( '/(?<![A-Za-z0-9_])(?:-[a-z]+-)?(?:url|image-set|src)\s*\(/i', $value ) === 1 )
				$problems[] = self::_found( preg_match( '/(?<![A-Za-z0-9_])url\s*\(/i', $value ) === 1 ? 'url' : 'loads' );

			// What may load one day, or shows another element of the page as a picture
			if( preg_match( '/(?<![A-Za-z0-9_])(?:-[a-z]+-)?(?:image|element|cross-fade)\s*\(/i', $value ) === 1 )
				$problems[] = self::_found( 'picture' );

			if( preg_match_all( '/(?<![A-Za-z0-9_-])var\(\s*(--[^\s,)]*)/i', $value, $read ) > 0 )
				foreach( array_unique( $read[1] ) as $token )
					if( str_starts_with( $token, '--brand-' ) === false && str_starts_with( $token, '--page-' ) === false && self::_ownToken( $token, $components ) === false )
						$problems[] = [ 'name' => $token ] + self::_found( 'token-read', [ self::_shown( $token ) ] );
		}

		/**
		 *	The at-rules a part has none of: @import, @layer, @namespace, @charset and @property (which sets the initial value of a token of the brand or of the page, wherever it is read)
		 *
		 *	@param		string		$prelude
		 *	@param		array			$problems			(reference)
		 *
		 *	@return 	void
		 */
		private static function _checkAt( string $prelude, array &$problems ): void {

			$name = preg_match( '/^@([A-Za-z-]*)/', $prelude, $found ) === 1 ? strtolower( $found[1] ) : '';

			// A part keeps the list of what it has none of
			if( self::$themeRule === false ) {

				if( in_array( $name, [ 'import', 'layer', 'namespace', 'charset', 'property' ], true ) === true )
					$problems[] = self::_found( 'at', [ $name ] );

				return;
			}

			// A theme has a list of what may stand, and nothing else does: a rule that CSS brings later is none of a theme's until it is thought through. The
			// conditions of a rule (@media, @supports, @container) and the steps of an animation, which load nothing and act through the classes that name them.
			// @page is the page's, and is told by its own sentence
			if( in_array( $name, [ 'media', 'supports', 'container' ], true ) === true || preg_match( '/^(?:-[a-z]+-)?keyframes$/', $name ) === 1 )
				return;

			if( $name === 'page' )
				$problems[] = self::_found( 'page' );
			else
				$problems[] = self::_found( 'at', [ $name === '' ? self::_shown( $prelude ) : $name ] );
		}

		/**
		 *	The members of a selector list: cut at the commas that stand in no function and no attribute
		 *
		 *	@param		string		$text
		 *
		 *	@return 	array<int, string>
		 */
		private static function _list( string $text ): array {

			$list = [];
			$depth = 0;
			$one = '';

			foreach( str_split( $text ) as $char ) {

				if( $char === '(' || $char === '[' )
					$depth++;
				else if( $char === ')' || $char === ']' )
					$depth--;

				if( $char === ',' && $depth === 0 ) {
					$list[] = $one;
					$one = '';
				}
				else
					$one .= $char;
			}

			$list[] = $one;

			return $list;
		}

		/**
		 *	The selectors of a rule of a theme.css: made of classes - of the form of a class of a component, whichever components the site has - pseudo classes
		 *	and pseudo elements and combinators, every compound with a class of its own outside of any function (or & where the rule it stands in is such a rule)
		 *
		 *	@param		array			$list					The members of the list
		 *	@param		array			$problems			(reference)
		 *	@param		bool			$owned				Whether the rule stands in a rule made of such selectors
		 *
		 *	@return 	bool										Whether every selector of the list is such a one and none is :root: what a rule nested in this one is relative to
		 */
		private static function _checkThemeSelector( array $list, array &$problems, bool $owned ): bool {

			$all = true;

			foreach( $list as $selector ) {

				$selector = trim( $selector );

				if( $selector === ':root' ) {

					$all = false;

					// :root alone is every page, and the look is the pages that have its class
					if( self::$pageLook !== null )
						$problems[] = self::_found( 'page-look', [ self::$pageLook, $selector ] );

					continue;
				}

				self::_checkThemeComplex( $selector, $owned, $problems, 0 );

				if( self::$pageLook !== null )
					self::_checkPageLook( $selector, $owned, $problems );
			}

			return $all;
		}

		/**
		 *	The selector of a rule of the css of a look of the page keeps the look: the first compound of it - up to the first combinator, with what stands in functions
		 *	left out - has the class .page--look-<look>. A selector of a rule that is nested in another has the class of that rule: it is relative to it, and
		 *	has none of its own. Where a & stands in a function of a selector - :not(&).a is every .a that the rule it stands in is not - the selector is every
		 *	page that does not have the class, and is refused
		 *
		 *	@param		string		$selector			A member of the list, trimmed, that _checkThemeComplex() has read
		 *	@param		bool			$owned				Whether the rule stands in a rule that is made of classes
		 *	@param		array			$problems			(reference)
		 *
		 *	@return 	void
		 */
		private static function _checkPageLook( string $selector, bool $owned, array &$problems ): void {

			$level = 0;
			$head = '';
			$ended = false;
			$named = false;

			foreach( str_split( $selector ) as $char ) {

				if( $char === '(' || $char === '[' ) {

					$level++;
					$head .= $ended === false && $level === 1 ? '(' : '';
					continue;
				}

				if( $char === ')' || $char === ']' ) {
					$level--;
					continue;
				}

				if( $level > 0 ) {
					$named = $named || $char === '&';
					continue;
				}

				if( strpbrk( $char, " \t\n\r\f>+~" ) !== false )
					$ended = true;
				else if( $ended === false )
					$head .= $char;
			}

			if( $named === true )
				$problems[] = self::_found( 'page-look-nest', [ self::_shown( $selector ) ] );
			else if( $owned === false && preg_match( '/\.page--look-'. preg_quote( (string) self::$pageLook, '/' ). '(?![A-Za-z0-9_-])/', $head ) !== 1 )
				$problems[] = self::_found( 'page-look', [ (string) self::$pageLook, self::_shown( $selector ) ] );
		}

		/**
		 *	One selector of a theme.css, or the argument of a function in one: its compounds are cut at the combinators and each is held to the rule
		 *
		 *	@param		string		$selector
		 *	@param		bool			$owned
		 *	@param		array			$problems			(reference)
		 *	@param		int				$depth				How deep in functions it stands
		 *
		 *	@return 	void
		 */
		private static function _checkThemeComplex( string $selector, bool $owned, array &$problems, int $depth ): void {

			if( $depth > 4 ) {
				$problems[] = self::_found( 'selector-deep', [ self::_shown( $selector ) ] );
				return;
			}

			$compounds = [];
			$level = 0;
			$one = '';

			foreach( str_split( $selector ) as $char ) {

				if( $char === '(' || $char === '[' )
					$level++;
				else if( $char === ')' || $char === ']' )
					$level--;

				if( $level === 0 && strpbrk( $char, " \t\n\r\f>+~" ) !== false ) {
					$compounds[] = $one;
					$one = '';
				}
				else
					$one .= $char;
			}

			$compounds[] = $one;
			$compounds = array_values( array_filter( $compounds, static fn( string $compound ): bool => $compound !== '' ) );

			if( $compounds === [] )
				$problems[] = self::_found( 'selector-empty' );

			foreach( $compounds as $compound )
				self::_checkThemeCompound( $compound, $owned, $problems, $depth );
		}

		/**
		 *	A compound of a theme.css selector: classes, pseudo classes and pseudo elements and nothing else, with a class outside of its functions, and
		 *	in the functions that take a selector the same of every compound
		 *
		 *	@param		string		$compound
		 *	@param		bool			$owned				Whether & stands for a rule made of classes
		 *	@param		array			$problems			(reference)
		 *	@param		int				$depth
		 *
		 *	@return 	void
		 */
		private static function _checkThemeCompound( string $compound, bool $owned, array &$problems, int $depth ): void {

			// What stands outside of the functions, with the functions as ()
			$top = '';
			$calls = [];
			$level = 0;
			$name = '';
			$body = '';

			foreach( str_split( $compound ) as $char ) {

				if( $char === '(' ) {

					if( $level++ === 0 ) {
						preg_match( '/[A-Za-z-]*$/', $top, $found );
						$name = strtolower( $found[0] );
						$body = '';
						$top .= '(';
						continue;
					}
				}
				else if( $char === ')' && --$level === 0 ) {
					$calls[] = [ $name, $body ];
					$top .= ')';
					continue;
				}

				if( $level > 0 )
					$body .= $char;
				else
					$top .= $char;
			}

			if( $level !== 0 ) {
				$problems[] = self::_found( 'selector-brackets', [ self::_shown( $compound ) ] );
				return;
			}

			$rest = (string) preg_replace( [ '/\.[a-z][a-z0-9_-]*/', '/::?[A-Za-z][A-Za-z-]*(?:\(\))?/', '/&/' ], '', $top );

			if( $rest !== '' )
				$problems[] = self::_found( 'selector-more', [ self::_shown( $compound ) ] );
			else if( preg_match( '/\.[a-z]/', $top ) !== 1 && ( $owned === false || str_contains( $top, '&' ) === false ) )
				$problems[] = self::_found( 'selector-noclass', [ self::_shown( $compound ) ] );

			foreach( $calls as [ $name, $body ] ) {

				if( in_array( $name, [ 'is', 'where', 'not', 'has' ], true ) === true )
					$arguments = self::_list( $body );
				else if( in_array( $name, [ 'nth-child', 'nth-last-child' ], true ) === true ) {

					$parts = preg_split( '/\s+of\s+/i', $body, 2 );

					if( preg_match( '/^\s*(?:even|odd|[+-]?\d*n?(?:\s*[+-]\s*\d+)?)\s*$/i', (string) $parts[0] ) !== 1 )
						$problems[] = self::_found( 'selector-nth', [ $name, self::_shown( $compound ) ] );

					$arguments = isset( $parts[1] ) === true ? self::_list( $parts[1] ) : [];
				}
				else if( in_array( $name, [ 'nth-of-type', 'nth-last-of-type' ], true ) === true && preg_match( '/^\s*(?:even|odd|[+-]?\d*n?(?:\s*[+-]\s*\d+)?)\s*$/i', $body ) === 1 )
					$arguments = [];
				else if( in_array( $name, [ 'lang', 'dir' ], true ) === true && preg_match( '/^\s*[A-Za-z0-9-]+\s*$/', $body ) === 1 )
					$arguments = [];
				else {
					$problems[] = self::_found( 'selector-function', [ self::_shown( $name ), self::_shown( $compound ) ] );
					$arguments = [];
				}

				foreach( $arguments as $argument )
					self::_checkThemeComplex( trim( $argument ), $owned, $problems, $depth + 1 );
			}
		}

		/**
		 *	The selectors of a rule: each starts from an element of the components of the group or is :root, and none meets what is not theirs
		 *
		 *	@param		string		$prelude
		 *	@param		array|null	$components		null for a theme
		 *	@param		array			$problems			(reference)
		 *	@param		bool			$owned				Whether the rule stands in a rule whose selectors all are the part's own
		 *
		 *	@return 	bool										Whether every selector of the list is the part's own: what a rule nested in this one is relative to
		 */
		private static function _checkSelector( string $prelude, ?array $components, array &$problems, bool $owned = false ): bool {

			$list = self::_list( $prelude );

			// A theme: the classes by their form, every compound of the selector with a class of its own
			if( $components === null )
				return self::_checkThemeSelector( $list, $problems, $owned );

			$all = true;

			foreach( $list as $selector ) {

				$selector = trim( $selector );

				if( $selector === ':root' ) {
					$all = false;
					continue;
				}

				preg_match_all( '/\.([A-Za-z_][A-Za-z0-9_-]*)/', $selector, $classes );
				$foreign = false;

				foreach( array_unique( $classes[1] ) as $class ) {

					$own = false;

					foreach( $components as $component )
						$own = $own === true || $class === $component || str_starts_with( $class, $component. '-' ) === true;

					if( $own === false )
						$foreign = true;

					if( $own === false )
						$problems[] = [ 'name' => $class ] + self::_found( 'class-foreign', [ self::_shown( $class ) ] );
				}

				if( preg_match( '/#[A-Za-z_-]/', $selector ) === 1 )
					$problems[] = self::_found( 'id', [ self::_shown( $selector ) ] );

				// An attribute selector on class is a way round the rule - [class*="section"] meets what it likes - but for
				// one that only narrows an element the part owns: .section-col:where( [class*="--ground-"] ) is the column
				// with a ground, and meets no element that .section-col does not meet
				if( preg_match( '/\[\s*(?:[A-Za-z0-9_|*-]*\|)?class\b/i', $selector ) === 1 && self::_narrows( $selector, $components ) === false )
					$problems[] = self::_found( 'attribute-class', [ self::_shown( $selector ) ] );

				// The element the selector speaks of first has to be the part's own: a class of its components at the top of
				// the selector, outside every function - *:not(.own) and :is(body, .own) name the class and meet the page -
				// or the selector is nested in a rule of its own, which it is relative to. At the top of the sheet, and under :root, & is the
				// root of the page
				$top = '';
				$depth = 0;

				foreach( str_split( $selector ) as $char ) {

					if( $char === '(' || $char === '[' )
						$depth++;
					else if( $char === ')' || $char === ']' )
						$depth--;
					else if( $depth === 0 )
						$top .= $char;
				}

				$stands = $owned;
				preg_match_all( '/\.([A-Za-z_][A-Za-z0-9_-]*)/', $top, $named );

				foreach( $named[1] as $class )
					foreach( $components as $component )
						$stands = $stands === true || $class === $component || str_starts_with( $class, $component. '-' ) === true;

				// A selector that was told of a foreign class has its sentence already
				if( $stands === false ) {

					$all = false;

					if( $foreign === false )
						$problems[] = self::_found( 'selector-own', [ self::_shown( $selector ) ] );
				}
			}

			return $all;
		}

		/**
		 *	Whether every attribute selector on class of a selector stands on an element the part owns: in a
		 *	compound that names a class of the components by itself, the attribute either beside that class or
		 *	in a function on it - :where(), :is(), :not(), never :has() - whose arguments are compounds with no
		 *	combinator, so that they speak of the same element
		 *
		 *	@param		string		$selector			One selector of a list, strings taken out
		 *	@param		array			$components		The names of the components of the group
		 *
		 *	@return 	bool
		 */
		private static function _narrows( string $selector, array $components ): bool {

			// The compounds of the top level: cut at the combinators that stand in no bracket
			$compounds = [];
			$depth = 0;
			$one = '';

			foreach( str_split( $selector ) as $char ) {

				if( $char === '(' || $char === '[' )
					$depth++;
				else if( $char === ')' || $char === ']' )
					$depth--;

				if( $depth === 0 && ( $char === ' ' || $char === "\t" || $char === "\n" || $char === "\r" || $char === '>' || $char === '+' || $char === '~' ) ) {
					$compounds[] = $one;
					$one = '';
				}
				else
					$one .= $char;
			}

			$compounds[] = $one;

			foreach( $compounds as $compound ) {

				if( preg_match( '/\[\s*(?:[A-Za-z0-9_|*-]*\|)?class\b/i', $compound ) !== 1 )
					continue;

				// The class of its own at the top of the compound, outside every function
				$top = '';
				$depth = 0;

				foreach( str_split( $compound ) as $char ) {

					if( $char === '(' )
						$depth++;
					else if( $char === ')' )
						$depth--;
					else if( $depth === 0 )
						$top .= $char;
				}

				$own = false;
				preg_match_all( '/\.([A-Za-z_][A-Za-z0-9_-]*)/', (string) preg_replace( '/\[[^\]]*\]/', '', $top ), $classes );

				foreach( $classes[1] as $class )
					foreach( $components as $component )
						$own = $own === true || $class === $component || str_starts_with( $class, $component. '-' ) === true;

				if( $own === false )
					return false;

				// Inside its functions no combinator: what is left once the attributes are taken out has no blank
				// between two parts and none of > + ~
				$inside = (string) preg_replace( '/\[[^\]]*\]/', 'A', $compound );

				if( preg_match( '/[>+~]|[^\s,(]\s+[^\s,)]/', $inside ) === 1 || stripos( $inside, ':has(' ) !== false )
					return false;
			}

			return true;
		}

		/**
		 *	Whether a custom property is the token of one of the components: --<component>-...
		 *
		 *	@param		string		$token
		 *	@param		array			$components
		 *
		 *	@return 	bool
		 */
		private static function _ownToken( string $token, ?array $components ): bool {

			// A theme is held to the form of a token of a component, whatever the components of the site are: not one of the brand and not one of the page
			if( $components === null )
				return preg_match( '/^--[a-z][a-z0-9_]*(?:-[a-z0-9_]+)+$/', $token ) === 1 && str_starts_with( $token, '--brand-' ) === false && str_starts_with( $token, '--page-' ) === false;

			foreach( $components as $component )
				if( str_starts_with( $token, '--'. $component. '-' ) === true )
					return true;

			return false;
		}

		/**
		 *	Check a schema and make it complete: the answer is the schema with every key but the optional ones
		 *	(group, offers, format, children, icon) present, or what is wrong with it. What it answers is a schema it
		 *	accepts again as it is. Anything the schema does not name is refused, not left out
		 *
		 *	@param		string		$name					The component, a slug of at most 40 characters that is none of the places of the kernel
		 *	@param		mixed			$schema				See the class
		 *	@param		string|null	$feature			The key of the feature whose manifest the schema is read from: a slug, named in what is wrong
		 *	@param		string|null	$directory		The directory of that feature, which a template named by a file is read from: a name of
		 *																	a *.tpl file in it, without a path that leaves it, whose file is there. Without one
		 *																	a template is markup
		 *
		 *	@return 	array|string						The clean schema, or what is wrong with it
		 */
		public static function validate( string $name, mixed $schema, ?string $feature = null, ?string $directory = null ): array|string {

			if( $feature !== null && ( strlen( $feature ) > self::NAME_LENGTH || preg_match( self::NAME, $feature ) !== 1 ) )
				return 'the feature "'. self::_shown( $feature ). '" is no slug';

			$what = ( $feature === null ? '' : 'feature "'. $feature. '", ' ). 'component "'. self::_shown( $name ). '"';

			if( strlen( $name ) > self::NAME_LENGTH || preg_match( self::NAME, $name ) !== 1 )
				return $what. ': a name is a slug of lower case letters, digits and hyphens, at most '. self::NAME_LENGTH. ' characters';

			if( in_array( $name, self::PLACES, true ) === true )
				return $what. ': "'. $name. '" is a place of the kernel and no name of a component';

			if( is_array( $schema ) === false )
				return $what. ': the schema must be an array';

			foreach( array_keys( $schema ) as $key )
				if( is_string( $key ) === false || in_array( $key, self::KEYS, true ) === false )
					return $what. ': "'. self::_shown( (string) $key ). '" is no key of a schema - there are '. implode( ', ', self::KEYS );

			if( self::_words( $schema['label'] ?? '' ) === false )
				return $what. ': "label" must be a string or a locale => string map';

			$clean = [ 'label' => $schema['label'] ];

			if( isset( $schema['group'] ) === true ) {

				if( is_string( $schema['group'] ) === false || strlen( $schema['group'] ) > self::NAME_LENGTH || preg_match( self::NAME, $schema['group'] ) !== 1 )
					return $what. ': "group" is a slug of lower case letters, digits and hyphens';

				$clean['group'] = $schema['group'];
			}

			// What a component stands in and what it offers, always in this order
			$clean['in'] = [];

			foreach( [ 'in', 'offers' ] as $key ) {

				if( isset( $schema[$key] ) === false )
					continue;

				$places = self::_places( $schema[$key] );

				if( is_string( $places ) === true )
					return $what. ': "'. $key. '" '. $places;

				$clean[$key] = $places;
			}

			if( isset( $schema['once'] ) === true && is_bool( $schema['once'] ) === false )
				return $what. ': "once" must be true or false';

			$clean['once'] = ( $schema['once'] ?? false ) === true;

			if( isset( $schema['through'] ) === true ) {

				if( is_bool( $schema['through'] ) === false )
					return $what. ': "through" must be true or false';

				if( $schema['through'] === true && isset( $clean['offers'] ) === false )
					return $what. ': "through" is for a container: it needs "offers"';

				if( $schema['through'] === true && ( $schema['children'] ?? null ) !== 'nodes' )
					return $what. ': "through" is for a component that draws what it holds itself: it needs "children" => "nodes"';

				if( $schema['through'] === true )
					$clean['through'] = true;
			}

			if( array_key_exists( 'deep', $schema ) === true ) {

				if( isset( $clean['offers'] ) === false )
					return $what. ': "deep" is for a container: it needs "offers"';

				$places = self::_places( $schema['deep'] );

				if( is_string( $places ) === true )
					return $what. ': "deep" '. $places;

				if( $places === [] )
					return $what. ': "deep" lists at least one place';

				if( array_intersect( $places, self::PLACES ) !== [] )
					return $what. ': "deep" is for the places of a feature: '. implode( ' and ', self::PLACES ). ' are the kernel\'s';

				$clean['deep'] = $places;
			}

			if( array_key_exists( 'block', $schema ) === true ) {

				if( is_string( $schema['block'] ) === false || in_array( $schema['block'], self::SIDES, true ) === false )
					return $what. ': "block" is one of '. implode( ', ', self::SIDES ). ': the side of a page a block with this root belongs to';

				if( isset( $clean['offers'] ) === false || in_array( 'page', $clean['in'], true ) === false )
					return $what. ': "block" is for a container that stands in the page: it needs "offers" and "in" naming page';

				$clean['block'] = $schema['block'];
			}

			foreach( [ 'markup', 'logo' ] as $flag ) {

				if( isset( $schema[$flag] ) === true && is_bool( $schema[$flag] ) === false )
					return $what. ': "'. $flag. '" must be true or false';

				if( ( $schema[$flag] ?? false ) === true )
					$clean[$flag] = true;
			}

			if( isset( $clean['markup'] ) === true && isset( $clean['offers'] ) === false )
				return $what. ': "markup" is for a container: it needs "offers"';

			if( isset( $clean['block'] ) === true && ( isset( $clean['markup'] ) === true || isset( $clean['through'] ) === true ) )
				return $what. ': "block" is for a root that draws an element of its own and holds components: it is neither "markup" nor "through"';

			if( isset( $schema['children'] ) === true ) {

				if( $schema['children'] !== 'nodes' )
					return $what. ': "children" is "nodes", the one form there is: the renderer is handed what the component holds and draws it';

				$clean['children'] = 'nodes';
			}

			$source = $schema['source'] ?? 'none';

			if( is_string( $source ) === false || in_array( $source, self::SOURCES, true ) === false )
				return $what. ': "source" must be one of '. implode( ', ', self::SOURCES );

			$clean['source'] = $source;

			if( isset( $clean['logo'] ) === true && $source !== 'image' )
				return $what. ': "logo" is for a component whose source is an image';

			if( isset( $schema['optional'] ) === true && is_bool( $schema['optional'] ) === false )
				return $what. ': "optional" must be true or false';

			if( ( $schema['optional'] ?? false ) === true ) {

				if( $source !== 'text' || isset( $clean['offers'] ) === false )
					return $what. ': "optional" is for a container whose source is a text';

				$clean['optional'] = true;
			}

			if( isset( $schema['format'] ) === true ) {

				if( $source !== 'text' )
					return $what. ': "format" is for a component whose source is a text';

				if( is_string( $schema['format'] ) === false || in_array( $schema['format'], \Nino\Html::FORMATS, true ) === false )
					return $what. ': "format" must be one of '. implode( ', ', \Nino\Html::FORMATS );
			}

			if( $source === 'text' )
				$clean['format'] = $schema['format'] ?? 'plain';

			$preview = $schema['preview'] ?? 'block';

			if( is_string( $preview ) === false || in_array( $preview, self::PREVIEWS, true ) === false )
				return $what. ': "preview" must be one of '. implode( ', ', self::PREVIEWS );

			$clean['preview'] = $preview;

			if( isset( $schema['icon'] ) === true ) {

				if( is_string( $schema['icon'] ) === false )
					return $what. ': "icon" must be the name of an icon';

				// Only a tool reads it, so a name the table has not is no reason to refuse the component: the neutral icon stands for it, and the log says so once
				if( in_array( $schema['icon'], self::ICONS, true ) === false ) {

					if( isset( self::$_iconsSaid[$name] ) === false ) {
						self::$_iconsSaid[$name] = true;
						trigger_error( 'Components: the icon of "'. $name. '" is none of Components::ICONS - the neutral one is used', E_USER_NOTICE );
					}

					$schema['icon'] = self::NEUTRAL_ICON;
				}

				$clean['icon'] = $schema['icon'];
			}

			// regular is always there and stands first; the others are words
			$looks = $schema['looks'] ?? [];

			if( is_array( $looks ) === false || array_is_list( $looks ) === false )
				return $what. ': "looks" must be a list of words';

			$clean['looks'] = [ 'regular' ];

			foreach( $looks as $look )
				if( is_string( $look ) === false || strlen( $look ) > self::NAME_LENGTH || preg_match( self::WORD, $look ) !== 1 )
					return $what. ': a look is a word of lower case letters, digits and hyphens';
				else if( in_array( $look, $clean['looks'], true ) === false )
					$clean['looks'][] = $look;

			if( isset( $schema['labels'] ) === true && is_array( $schema['labels'] ) === false )
				return $what. ': "labels" must be a map of look => label';

			$labels = self::_labels( (array) ( $schema['labels'] ?? [] ), $clean['looks'] );

			if( $labels !== [] )
				$clean['labels'] = $labels;

			if( is_array( $schema['attributes'] ?? [] ) === false )
				return $what. ': "attributes" must be a map of attribute => schema';

			$clean['attributes'] = [];
			$ids = 0;

			foreach( (array) ( $schema['attributes'] ?? [] ) as $attribute => $declared ) {

				if( is_string( $attribute ) === false || strlen( $attribute ) > self::NAME_LENGTH || preg_match( self::ATTRIBUTE, $attribute ) !== 1 )
					return $what. ': the name of an attribute is a lowerCamel identifier of at most '. self::NAME_LENGTH. ' characters';

				if( in_array( $attribute, self::RESERVED, true ) === true )
					return $what. ': "'. $attribute. '" is a word the drawing reads itself and no name of an attribute';

				$result = self::_attributeSchema( $what, $attribute, $declared, $directory );

				if( is_string( $result ) === true )
					return $result;

				// [[id]] is the one attribute of the type id as it is written into a tag
				if( $attribute === 'id' && $result['type'] !== 'id' )
					return $what. ', attribute "id": the name id is for the attribute of the type id';

				if( $result['type'] === 'id' && ++$ids > 1 )
					return $what. ', attribute "'. $attribute. '": a component has one attribute of the type id at most';

				$clean['attributes'][$attribute] = $result;
			}

			if( array_key_exists( 'menu', $schema ) === true ) {

				$menu = self::_menu( $what, $schema['menu'], $clean['attributes'] );

				if( is_string( $menu ) === true )
					return $menu;

				$clean['menu'] = $menu;
			}

			// An attribute named format says for each call what the text may hold: a choice among the formats of a text, whose default
			// is the format of the schema where it names one
			if( isset( $clean['attributes']['format'] ) === true ) {

				$declared = $clean['attributes']['format'];
				$where = $what. ', attribute "format": ';

				if( $source !== 'text' )
					return $where. 'the name is for a component whose source is a text';

				if( $declared['type'] !== 'choice' || is_array( $declared['options'] ?? null ) === false )
					return $where. 'must be a choice whose options are listed, among '. implode( ', ', \Nino\Html::FORMATS );

				foreach( $declared['options'] as $option )
					if( in_array( $option, \Nino\Html::FORMATS, true ) === false )
						return $where. 'offers "'. self::_shown( $option ). '", which is none of '. implode( ', ', \Nino\Html::FORMATS );

				if( isset( $schema['format'] ) === true && $schema['format'] !== $declared['default'] )
					return $where. 'the default is the "format" of the schema, "'. $schema['format']. '"';

				$clean['format'] = $declared['default'];
			}

			$template = self::_template( $what, $schema['template'] ?? '', $directory );

			if( is_array( $template ) === false )
				return $template;

			$clean['template'] = $template[0];

			return $clean;
		}

		/**
		 *	What the 'menu' of a schema says: the attribute that names the menu of a call, or the menu the component draws
		 *
		 *	@param		string		$what					Whose schema, for the sentence
		 *	@param		mixed			$declared			What the schema says
		 *	@param		array			$attributes		The clean attributes of the schema
		 *
		 *	@return 	array|string							[ 'attribute' => name ] or [ 'name' => menu ], or what is wrong
		 */
		private static function _menu( string $what, mixed $declared, array $attributes ): array|string {

			$form = is_array( $declared ) === true && count( $declared ) === 1 ? array_key_first( $declared ) : null;

			if( in_array( $form, [ 'attribute', 'name' ], true ) === false )
				return $what. ': "menu" is [ \'attribute\' => the attribute that names the menu ] or [ \'name\' => the menu the component draws ]';

			$value = $declared[$form];

			if( $form === 'name' ) {

				if( is_string( $value ) === false || preg_match( self::MENU, $value ) !== 1 )
					return $what. ': "menu" => "name" is a menu of the project: lower case letters, digits, hyphens and underscores, beginning with a letter';

				return [ 'name' => $value ];
			}

			if( is_string( $value ) === false || isset( $attributes[$value] ) === false )
				return $what. ': "menu" => "attribute" names an attribute of the component';

			$attribute = $attributes[$value];

			if( in_array( $attribute['type'], [ 'choice', 'string' ], true ) === false )
				return $what. ': "menu" => "attribute": "'. $value. '" is a choice or a string - a menu is named by a word';

			if( is_string( $attribute['default'] ?? null ) === false || preg_match( self::MENU, $attribute['default'] ) !== 1 )
				return $what. ': "menu" => "attribute": the default of "'. $value. '" is the menu of a call that names none, a menu of the project';

			return [ 'attribute' => $value ];
		}

		/**
		 *	The menus the calls of a source draw, for a tool that asks where a page of the site is linked from: of each call of a registered
		 *	component whose schema says 'menu', in the order they stand - the menu it names, or the default of the attribute that names it
		 *	where the call names none, or the menu the schema says. Nothing is drawn or looked up: the source as it is written, the tree
		 *	of it read once and not kept. A call of a name nobody registered draws no menu, and a value that is no menu - a fill, a
		 *	reference, a word the project has no menu of - names none; whether the project has the menu is the caller's to look at
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$source				html+
		 *
		 *	@return 	array										The menus, each once
		 */
		public static function menus( array &$appData, string $source ): array {

			$found = [];

			self::_menus( (array) ( $appData[self::REGISTRY] ?? [] ), \Nino\Html::tree( $appData, $source, false ), 0, $found );

			return array_values( array_unique( $found ) );
		}

		/**
		 *	The menus of the nodes of one level, and below
		 *
		 *	@param		array			$registry			The clean schemas
		 *	@param		array			$nodes
		 *	@param		int				$depth
		 *	@param		array			&$found				(reference)
		 *
		 *	@return 	void
		 */
		private static function _menus( array $registry, array $nodes, int $depth, array &$found ): void {

			if( $depth > Markup::MAX_DEPTH )
				return;

			foreach( $nodes as $node ) {

				if( is_array( $node ) === false || is_string( $node['n'] ?? null ) === false )
					continue;

				$menu = $registry[$node['n']]['menu'] ?? null;

				if( is_array( $menu ) === true ) {

					$named = isset( $menu['attribute'] ) === true ? ( is_array( $node['a'] ?? null ) === true ? ( $node['a'][$menu['attribute']] ?? null ) : null ) : $menu['name'];
					$named = $named === null || $named === '' ? ( $registry[$node['n']]['attributes'][$menu['attribute'] ?? '']['default'] ?? null ) : $named;

					if( is_string( $named ) === true && preg_match( self::MENU, $named ) === 1 )
						$found[] = $named;
				}

				if( is_array( $node['c'] ?? null ) === true )
					self::_menus( $registry, $node['c'], $depth + 1, $found );
			}
		}

		/**
		 *	The components registered, by name, in the order they were registered. The schemas as a tool reads
		 *	them: an attribute whose options are a method carries the list that method answers - the answer of
		 *	this request's first call - as 'options', the values, and 'optionLabels', value => label; one whose
		 *	method answered nothing readable is a 'string'
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										name => schema
		 */
		public static function components( array &$appData ): array {

			$schemas = (array) ( $appData[self::REGISTRY] ?? [] );

			foreach( $schemas as $name => $schema )
				foreach( $schema['attributes'] as $attribute => $declared )
					if( is_string( $declared['options'] ?? null ) === true )
						$schemas[$name]['attributes'][$attribute] = self::_resolve( $appData, (string) $name, (string) $attribute, $declared );

			return $schemas;
		}

		/**
		 *	What \Nino\Markup::parse() is told: which names are containers - they have an end - and which are
		 *	leaves, which never do
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										name => true for a container, false for a leaf
		 */
		public static function containers( array &$appData ): array {

			$containers = [];

			foreach( (array) ( $appData[self::REGISTRY] ?? [] ) as $name => $schema )
				$containers[$name] = isset( $schema['offers'] );

			return $containers;
		}

		/**
		 *	The components that may stand directly in another, in the order they were registered: those whose
		 *	'in' names a place the parent offers. A container offers the place of its own name and the places
		 *	it names; a leaf offers none. 'page' - and '' - is the page itself, which offers 'page'. A name that
		 *	is no component is a place, which offers itself ('flow', or one a feature opened)
		 *
		 *	A tool reads this, and so does whoever enforces 'once'; drawing does neither: a component at a
		 *	place that is not its own is drawn all the same
		 *
		 *	A container that is 'through' - a loop, which draws no element of its own round what it holds - has
		 *	no places of its own to offer: what may stand in it is what the container it stands in allows, so
		 *	that the columns of a loop in a row are the columns of the row, and not every place the loop offers
		 *	where it is not asked for. A tool that knows the container says it, the nearest one that is not
		 *	'through' itself (for a loop in a loop, the one the outer loop stands in); without one the answer is
		 *	what the places it offers say, as for every container. A loop that stands in a container which offers 'loop' and names
		 *	'loop' in its own 'in' is cut by nothing in offer() and check(); allowed() does not cut a loop at all
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$parent				The name of a container, a place, or '' for the page
		 *	@param		string		$container		Where $parent stands, the name of a container or a place; only a 'through' container reads it
		 *
		 *	@return 	array										The names
		 */
		public static function allowed( array &$appData, string $parent, string $container = '' ): array {

			$registry = (array) ( $appData[self::REGISTRY] ?? [] );
			$parent = $parent === '' ? 'page' : $parent;

			if( $container !== '' && ( $registry[$parent]['through'] ?? false ) === true )
				return self::allowed( $appData, $container );

			if( isset( $registry[$parent] ) === false )
				$offers = [ $parent ];
			else if( isset( $registry[$parent]['offers'] ) === false )
				return [];
			else
				$offers = array_merge( [ $parent ], $registry[$parent]['offers'] );

			$names = [];

			foreach( $registry as $name => $schema )
				if( array_intersect( $schema['in'], $offers ) !== [] )
					$names[] = (string) $name;

			return $names;
		}

		/**
		 *	What may be put at a place, and what may not and why: each component that allowed() names for the container and, where
		 *	a container above the path has a 'deep' place the container takes, each one that stands in it, in the order the components were
		 *	registered whichever way it comes, with true where it may be put and the reason where it may not
		 *
		 *	- CODE_SELF: a container for the flow does not stand in itself, no card in a card, however far up the other one is; nor
		 *	  does one that is 'through'
		 *	- CODE_ONCE: its schema says 'once' and the container holds one already
		 *	- CODE_DEPTH: it would be a level beyond LEVELS, counted from the first name of the path; a 'through' container is none
		 *	- CODE_HTML: its schema says 'markup' - its content is the markup of the page itself - and nothing else is against it. Who may write
		 *	  markup is no rule of the register: a caller that may takes it for true
		 *
		 *	The path is where the container stands - the names of the components from the page to it, [] for the page - and the
		 *	siblings are what it holds, the nodes \Nino\Markup::parse() answers. A container that is 'through' stands where the
		 *	nearest one before it on the path that is not stands, as allowed() has it: a loop of columns in a row offers the
		 *	columns of the row, and so does a row of loops, one in the next. What may stand in such a container is the cut of that and of what the container lets in: what names it in 'in', and what stands at a place it offers, so that a filter with no 'offers' holds only what names it. There is no cut where the container it stands in offers 'loop' and the loop names 'loop' in its 'in': that container's renderer copes with children from a loop, and the loop holds all that the container holds. A path of nothing but such containers is the page. Every name on the path is a level but a 'through' one.
		 *	Nothing is read but the register and the names; check() finds wrong what is not offered here
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array			$path					The names from the page to the container
		 *	@param		array			$siblings			The nodes the container holds
		 *
		 *	@return 	array										name => true, or name => the reason, in the order the components were registered
		 */
		public static function offer( array &$appData, array $path, array $siblings ): array {

			$registry = (array) ( $appData[self::REGISTRY] ?? [] );
			$path = array_values( array_filter( $path, 'is_string' ) );
			$taken = [];

			foreach( $siblings as $node )
				if( is_array( $node ) === true && is_string( $node['n'] ?? null ) === true )
					$taken[$node['n']] = ( $taken[$node['n']] ?? 0 ) + 1;

			$answer = [];

			foreach( self::_letIn( $appData, $registry, $path ) as $name )
				$answer[$name] = self::_blocked( $registry, $path, $name, $taken[$name] ?? 0 ) ?? ( ( $registry[$name]['markup'] ?? false ) === true ? self::CODE_HTML : true );

			return $answer;
		}

		/**
		 *	What is against a tree of a template by the rules offer() offers by: for each node that has something against it its
		 *	position - the path of the trace, the index of the node in each level, text nodes counted ('0.1.0') - and a list of
		 *	findings, each [ 'code' => a CODE_ constant, 'detail' => what it is about ]
		 *
		 *	- CODE_UNKNOWN (F1) a name that is no component and no shortcode; CODE_BARE a shortcode, a call with no schema, whose
		 *	  content is its own. Neither is looked into
		 *	- CODE_LOOK (F2) a look that the list of the component does not have - the schema's and what the callbacks of
		 *	  '/nino/components/looks' add; the detail is the word
		 *	- CODE_MOD a word of mod that is none of MODS (the detail is the word), a word of MODS that the component does not have under the answer of
		 *	  '/nino/components/looks' (the detail is the word), or two words of one axis (the detail is the two, 'dense+airy', in the order written)
		 *	- CODE_OUTSIDE (F3) a value that is none of what its attribute takes; CODE_FOREIGN an attribute the schema does not
		 *	  name; the detail is the attribute. The attributes block and variant are the marks of a block a tool put into a page: check() takes
		 *	  both, with any value, on a call of the top level whose schema says 'block' - the root of a page, a header or a footer - and
		 *	  they are CODE_FOREIGN on any other call
		 *	- CODE_PLACE (F7) a component at a place that offers none for it, and the rules of offer(): CODE_ONCE (K4, for the
		 *	  second and each after), CODE_SELF, CODE_DEPTH (K5; said once, at the first, what is below it is looked at all the same); the detail is the name
		 *	- CODE_DUPLICATE an id of an attribute of the type id that stands twice in the tree, for the second and each after
		 *	- CODE_FREE a text between calls that holds a <, which is html that is no component. What stands in a call of a component whose schema
		 *	  says 'markup' is its content, and no finding
		 *	- CODE_HTML the call of a component whose schema says 'markup': whether that is wrong is for the caller, who knows what the account may write
		 *
		 *	Nothing is drawn or written. A tree with nothing against it is []. What it does not look at: the sources of the calls, textfills
		 *	in values and between calls, the length and the control characters of a value, where a link goes, the ids of what a call with no
		 *	schema holds - the drawing makes these safe, or the caller looks
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array			$nodes				What \Nino\Markup::parse() answered, the nodes of a page or of a frame
		 *
		 *	@return 	array										position => [ [ 'code' => ..., 'detail' => ... ], ... ]
		 */
		public static function check( array &$appData, array $nodes ): array {

			$run = [
				'registry'		=> self::components( $appData ),
				'looks'			=> [],
				'shortcodes'	=> array_flip( \Nino\Html::shortcodes( $appData ) ),
				'places'			=> [],
				'ids'					=> [],
			];

			$found = [];
			self::_inspect( $appData, $nodes, [], '', $run, $found );

			return $found;
		}

		/**
		 *	The nodes of one container, for check(): each call by its place, by the rules of the container and by its words, and
		 *	what it holds one level down
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array			$nodes				The children of the container
		 *	@param		array			$path					The names from the page to the container
		 *	@param		string		$prefix				The position of the container, '' for the page
		 *	@param		array			&$run					(reference) The register, what was asked, the ids seen
		 *	@param		array			&$found				(reference) The findings
		 *	@param		bool			$deep					The container stands below a level that was found too deep
		 *
		 *	@return 	void
		 */
		private static function _inspect( array &$appData, array $nodes, array $path, string $prefix, array &$run, array &$found, bool $deep = false ): void {

			$places = $run['places'][implode( '/', $path )] ??= self::_letIn( $appData, $run['registry'], $path );
			$taken = [];

			foreach( $nodes as $at => $node ) {

				if( is_array( $node ) === false )
					continue;

				$where = $prefix === '' ? (string) $at : $prefix. '.'. $at;

				if( isset( $node['n'] ) === false ) {

					if( is_string( $node['t'] ?? null ) === true && str_contains( $node['t'], '<' ) === true && ( $run['registry'][$path[count( $path ) - 1] ?? '']['markup'] ?? false ) !== true )
						$found[$where][] = [ 'code' => self::CODE_FREE, 'detail' => '' ];

					continue;
				}

				if( is_string( $node['n'] ) === false )
					continue;

				$name = $node['n'];
				$schema = $run['registry'][$name] ?? null;

				if( $schema === null ) {

					$found[$where][] = [ 'code' => isset( $run['shortcodes'][$name] ) === true ? self::CODE_BARE : self::CODE_UNKNOWN, 'detail' => $name ];
					continue;
				}

				if( in_array( $name, $places, true ) === false )
					$found[$where][] = [ 'code' => self::CODE_PLACE, 'detail' => $name ];

				$blocked = self::_blocked( $run['registry'], $path, $name, $taken[$name] ?? 0 );
				$taken[$name] = ( $taken[$name] ?? 0 ) + 1;

				// Below a level that is too deep everything is too deep: said once, at the first, and the rest is looked at all the same
				if( $blocked === self::CODE_DEPTH && $deep === true )
					$blocked = null;

				if( $blocked !== null )
					$found[$where][] = [ 'code' => $blocked, 'detail' => $name ];

				if( ( $schema['markup'] ?? false ) === true )
					$found[$where][] = [ 'code' => self::CODE_HTML, 'detail' => $name ];

				foreach( self::_said( $appData, $run, $name, $schema, $node, $path === [] && is_string( $schema['block'] ?? null ) === true ) as $finding )
					$found[$where][] = $finding;

				if( is_array( $node['c'] ?? null ) === true )
					self::_inspect( $appData, $node['c'], array_merge( $path, [ $name ] ), $where, $run, $found, $deep === true || $blocked === self::CODE_DEPTH );
			}
		}

		/**
		 *	The components that may stand directly in the container at the end of a path: what allowed() says of the container
		 *	they stand at - the nearest on the path that is no 'through' - and, where the container itself is 'through', only those
		 *	of them it lets in: the ones that name it in their 'in', and the ones that stand at a place it offers. A filter that offers
		 *	nothing holds what names it and nothing else. A loop that names 'loop' in its 'in' and stands in a container that offers 'loop' is cut by
		 *	nothing: the container says that its renderer copes with children that come from a loop, and the loop holds all that the container holds. What is in a container that is 'through' is the cut of what its container
		 *	offers and what it lets in, and a container in another is placed by the cut of that one
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array			$registry
		 *	@param		array			$path
		 *
		 *	@return 	array										The names, in the order the components were registered: those allowed() gives, and those of a 'deep' place
		 */
		private static function _letIn( array &$appData, array $registry, array $path ): array {

			$parent = self::_parent( $registry, $path );
			$names = self::allowed( $appData, $parent );
			$last = $path === [] ? '' : $path[count( $path ) - 1];

			// The places a container further up offers to every container of the flow below it - except where a container of the flow between
			// them, the one the component stands in included, names that container in its 'in': it is one of its own parts, and what stands in
			// a part of it keeps what the part offers
			$deep = [];

			// The container the component stands in is below none of its own places: only what stands above it on the path offers one
			$above = (int) array_search( $parent, array_reverse( $path, true ), true );

			if( $parent !== '' && in_array( 'flow', (array) ( $registry[$parent]['offers'] ?? [] ), true ) === true )
				foreach( $path as $at => $step ) {

					if( $at >= $above || isset( $registry[$step]['deep'] ) === false )
						continue;

					$part = false;

					foreach( array_slice( $path, $at + 1 ) as $between )
						if( in_array( 'flow', (array) ( $registry[$between]['offers'] ?? [] ), true ) === true && in_array( $step, (array) ( $registry[$between]['in'] ?? [] ), true ) === true )
							$part = true;

					if( $part === false )
						$deep = array_merge( $deep, $registry[$step]['deep'] );
				}

			if( $deep !== [] )
				$names = array_keys( array_filter( $registry, static fn( array $schema, string|int $name ): bool => in_array( (string) $name, $names, true ) === true || array_intersect( $schema['in'], $deep ) !== [], ARRAY_FILTER_USE_BOTH ) );

			$names = array_map( 'strval', $names );

			if( ( $registry[$last]['through'] ?? false ) !== true )
				return $names;

			// 'loop': the container the loop stands in says its renderer copes with children that come from a loop, and the loop says it may
			// stand there, so nothing is cut. Both must say it: a filter that does not name 'loop' keeps the cut
			if( $parent !== '' && in_array( 'loop', (array) ( $registry[$parent]['offers'] ?? [] ), true ) === true && in_array( 'loop', (array) ( $registry[$last]['in'] ?? [] ), true ) === true )
				return $names;

			$offers = (array) ( $registry[$last]['offers'] ?? [] );

			return array_values( array_filter( $names, static fn( string $name ): bool => in_array( $last, $registry[$name]['in'], true ) === true || array_intersect( $registry[$name]['in'], $offers ) !== [] ) );
		}

		/**
		 *	The container whose places a component stands at: the last name of the path, or - where that is 'through', a loop that
		 *	draws no element of its own - the nearest before it that is not, however many stand in a row. A path of nothing but such
		 *	containers has none, and the places are the page's; '' for the page
		 *
		 *	@param		array			$registry
		 *	@param		array			$path
		 *
		 *	@return 	string
		 */
		private static function _parent( array $registry, array $path ): string {

			for( $at = count( $path ) - 1; $at >= 0; $at-- )
				if( ( $registry[$path[$at]]['through'] ?? false ) !== true )
					return $path[$at];

			return '';
		}

		/**
		 *	The rule that is against a component at a place, the place aside: it stands in itself, it is there once and may be
		 *	once, it is deeper than a block goes. The one place of these rules, for offer() and for check()
		 *
		 *	@param		array			$registry
		 *	@param		array			$path					Where the container stands
		 *	@param		string		$name
		 *	@param		int				$before				How many of the name the container holds before it
		 *
		 *	@return 	string|null							A CODE_ constant, null for none
		 */
		private static function _blocked( array $registry, array $path, string $name, int $before ): ?string {

			$schema = $registry[$name] ?? [];

			// A container of the flow, and one that draws nothing, does not stand in itself
			if( ( in_array( 'flow', (array) ( $schema['offers'] ?? [] ), true ) === true || ( $schema['through'] ?? false ) === true ) && in_array( $name, $path, true ) === true )
				return self::CODE_SELF;

			if( ( $schema['once'] ?? false ) === true && $before > 0 )
				return self::CODE_ONCE;

			// A 'through' container draws no element of its own and is no level
			$levels = count( array_filter( $path, static fn( string $step ): bool => ( $registry[$step]['through'] ?? false ) !== true ) );

			return $levels >= self::LEVELS ? self::CODE_DEPTH : null;
		}

		/**
		 *	What a call says that the register would not take as it is: a look, an attribute that is none, a value that is none
		 *	of the attribute's, an id that stood before
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array			&$run					(reference)
		 *	@param		string		$name
		 *	@param		array			$schema				The clean schema, the options of a method answered
		 *	@param		array			$node
		 *	@param		bool			$root					The call is a root of a block at the top of the tree: it may carry the marks block and variant
		 *
		 *	@return 	array										[ [ 'code' => ..., 'detail' => ... ], ... ]
		 */
		private static function _said( array &$appData, array &$run, string $name, array $schema, array $node, bool $root ): array {

			$given = is_array( $node['a'] ?? null ) === true ? $node['a'] : [];
			$findings = [];

			foreach( $given as $attribute => $raw ) {

				$attribute = (string) $attribute;

				if( $attribute === 'look' ) {

					if( is_string( $raw ) === true && in_array( $raw, self::_looks( $appData, $run, $name, $schema )[0], true ) === false )
						$findings[] = [ 'code' => self::CODE_LOOK, 'detail' => substr( $raw, 0, self::NAME_LENGTH ) ];

					continue;
				}

				if( $attribute === 'mod' ) {

					if( is_string( $raw ) === true )
						foreach( self::_modFindings( $raw, self::_looks( $appData, $run, $name, $schema )[4] ) as $detail )
							$findings[] = [ 'code' => self::CODE_MOD, 'detail' => substr( $detail, 0, self::NAME_LENGTH ) ];

					continue;
				}

				// The fixed text of a component whose source is a text
				if( $attribute === 'text' && $schema['source'] === 'text' )
					continue;

				// The marks of the block a tool put in: the root of it says which block and which variant, and nothing draws them
				if( $root === true && ( $attribute === 'block' || $attribute === 'variant' ) )
					continue;

				$declared = $schema['attributes'][$attribute] ?? null;

				if( $declared === null )
					$findings[] = [ 'code' => self::CODE_FOREIGN, 'detail' => $attribute ];
				else if( self::_takes( $declared, $raw ) === false )
					$findings[] = [ 'code' => self::CODE_OUTSIDE, 'detail' => $attribute ];
				else if( $declared['type'] === 'id' ) {

					if( isset( $run['ids'][$raw] ) === true )
						$findings[] = [ 'code' => self::CODE_DUPLICATE, 'detail' => $attribute ];

					$run['ids'][$raw] = true;
				}
			}

			return $findings;
		}

		/**
		 *	Whether an attribute takes what a call says as it is, where the drawing would take its default
		 *
		 *	@param		array			$declared			The attribute's clean schema
		 *	@param		mixed			$raw					A string, or true for a bare word
		 *
		 *	@return 	bool
		 */
		private static function _takes( array $declared, mixed $raw ): bool {

			switch( $declared['type'] ) {

				case 'choice':

					if( is_string( $raw ) === false )
						return false;

					if( ( $declared['responsive'] ?? false ) !== true )
						return in_array( $raw, $declared['options'], true );

					$parts = preg_split( '/ +/', $raw, -1, PREG_SPLIT_NO_EMPTY ) ?: [];
					$seen = [];

					foreach( $parts as $index => $part ) {

						$colon = strpos( $part, ':' );

						if( $colon === false ) {

							if( $index !== 0 || in_array( $part, $declared['options'], true ) === false )
								return false;

							continue;
						}

						$width = substr( $part, 0, $colon );

						if( isset( Markup::BREAKPOINTS[$width] ) === false || isset( $seen[$width] ) === true || in_array( substr( $part, $colon + 1 ), $declared['options'], true ) === false )
							return false;

						$seen[$width] = true;
					}

					return $parts !== [];

				case 'bool':

					return $raw === true || ( is_string( $raw ) === true && in_array( strtolower( $raw ), array_merge( self::ON, self::OFF ), true ) === true );

				case 'int':

					return is_string( $raw ) === true && preg_match( '/^-?\d{1,9}$/D', $raw ) === 1 && (int) $raw >= ( $declared['min'] ?? PHP_INT_MIN ) && (int) $raw <= ( $declared['max'] ?? PHP_INT_MAX );

				case 'id':

					return is_string( $raw ) === true && self::_id( $declared, $raw ) !== '';

				default:

					return is_string( $raw ) === true;
			}
		}

		/**
		 *	What a tree that was read - or kept - with these components depends on: the sha1 of every clean schema,
		 *	in the order they were registered. The same for the same registrations in every request, another for
		 *	every schema that changes, comes or goes
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	string
		 */
		public static function version( array &$appData ): string {

			if( is_string( $appData[self::VERSION] ?? null ) === false )
				$appData[self::VERSION] = sha1( serialize( (array) ( $appData[self::REGISTRY] ?? [] ) ) );

			return $appData[self::VERSION];
		}

		/**
		 *	Draw the nodes of a tree. The order of what is done for a call is the contract:
		 *
		 *	1. a name nobody registered draws nothing, and nor do its children (_unknown())
		 *	2. the attributes are made ready, the id first, since it is the scope of what the call reads itself: a foreign
		 *	   one falls away, a value outside its options is the default, a bool is read from its words, an int is kept
		 *	   within its bounds, an id is a word or nothing, a string is escaped, a text is a reference or the text as it
		 *	   is written, a link is an address a browser may be sent to, an image is the reference to a picture. In a
		 *	   loop a string, a text, a link and a fixed text hold the tokens of the round put in - the text of the field,
		 *	   see _fills() The
		 *	   classes: the name, then for each attribute that is a class in the order of the schema - a choice that
		 *	   is not its default as name--attribute-value, a bool that is on as name--attribute; a responsive choice
		 *	   ('100 m:50 l:33') says the width for all in its first part, which is a class where it is not the default,
		 *	   and from the breakpoint on of Markup::BREAKPOINTS in the parts that follow, each a class of its own
		 *	3. the look: the list of the schema and of the callbacks of '/nino/components/looks', the standard
		 *	   where the call names none that is in it; a class where it is not regular. A look that stands on a ground ('grounds' of
		 *	   the answer) writes the class of that ground, where the value of the attribute ground is its default
		 *	4. the source: a fixed text="..." (a text), ~name (the key /template/<template>/<scope>/<name>), a key
		 *	   with a slash in front, .field of the element - a text, a link (an address, a key whose text is one, a
		 *	   field) or an image (the reference, as it is written, not looked up). Never read as markup, escaped for
		 *	   its place (a text by its format, which an attribute named format says for the call), and with every [
		 *	   left as it is
		 *	5. a component with a source and no value draws nothing, nor do its children
		 *	6. an attribute of the type id gives the children the scope its value names - and the words of the call itself
		 *	7. the children, at the place of this component, one deeper than it - or, for a component whose 'children' is
		 *	   'nodes', not at all: the renderer is handed them
		 *	8. the template is filled, or the renderer is asked
		 *
		 *	A text is drawn as it is. A textfill is looked up in the fills of the language (\Nino\Html::getFills()),
		 *	which are the site's words and go into the page as they are - a key nobody has a text for stays written
		 *	as it was, as a page has it; a key without a slash is a field of the element, or stays written
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array			$nodes				What \Nino\Markup::parse() answered
		 *	@param		array			$context			See the class; what is missing is the default: no template, no scope, the place 'page', no root, no element, depth 0
		 *
		 *	@return 	string
		 */
		public static function render( array &$appData, array $nodes, array $context = [] ): string {

			$element = $context['element'] ?? null;
			$given = $context;

			$context = [
				'template'	=> is_string( $context['template'] ?? null ) === true ? $context['template'] : '',
				'scope'			=> is_string( $context['scope'] ?? null ) === true ? $context['scope'] : '',
				'place'			=> is_string( $context['place'] ?? null ) === true ? $context['place'] : 'page',
				'root'			=> is_string( $context['root'] ?? null ) === true ? $context['root'] : '',
				'element'		=> is_array( $element ) === true ? $element : null,
				'fills'			=> is_array( $context['fills'] ?? null ) === true ? $context['fills'] : [],
				'depth'			=> is_int( $context['depth'] ?? null ) === true ? max( 0, $context['depth'] ) : 0,
			];

			// The two keys of a preview are there for a request that holds a draft and asked for the trace, and are not there for any other
			if( ( $given['trace'] ?? true ) === true && \Nino\Preview::tracing( $appData ) === true ) {

				// '' for the tree of a file or a source, null where the nodes have no position, what a caller says where it counts on
				$path = array_key_exists( 'path', $given ) === true ? $given['path'] : '';
				$context += [ 'trace' => true, 'path' => is_string( $path ) === true ? $path : null ];
			}

			$run = [
				'registry'	=> (array) ( $appData[self::REGISTRY] ?? [] ),
				'renderers'	=> (array) ( $appData[self::RENDERERS] ?? [] ),
				'slots'			=> (array) ( $appData[self::SLOTS] ?? [] ),
				'tfills'		=> (array) ( $appData[self::FILLS] ?? [] ),
				'fills'			=> null,
				'looks'			=> [],
				'plans'			=> [],
			];

			return self::_draw( $appData, $nodes, $context, $run );
		}

		/**
		 *	A string made safe to write into html text or into the value of an attribute. A [ stays one: what
		 *	is drawn is the end of it, and nobody reads it for a call or a fill
		 *
		 *	@param		string		$value
		 *
		 *	@return 	string
		 */
		public static function escape( string $value ): string {
			return htmlspecialchars( self::clean( $value ), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
		}

		/**
		 *	A value without the control characters html has no use for: U+0000 to U+0008, U+000B, U+000C, U+000E to
		 *	U+001F and U+007F. A tab, a line break and a carriage return stay. Every value the register writes - a text,
		 *	an attribute, a field, a fill of a template - goes through it
		 *
		 *	@param		string		$value
		 *
		 *	@return 	string
		 */
		public static function clean( string $value ): string {
			return preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value ) ?? '';
		}

		/**
		 *	The template of a component, filled as the register fills it - the placeholders of the class, the
		 *	words and the values of the call, [[content]] and [[content:name]], the fills of the site the template
		 *	names - with tokens of the renderer's own added, in one pass. A renderer that has markup to leave out
		 *	or to add computes it and puts it in as a token of its own, so that the markup stays in the template
		 *	of its component; what the tokens hold is what the renderer made, escaped by it. Nothing a value
		 *	holds, of a call or of a token, is read again
		 *
		 *	Where a token has the name of a placeholder, the token wins. A component nobody registered, or one that
		 *	has no template, is ''
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$name					The component, usually the one the renderer is of
		 *	@param		array			$args					What the renderer was handed, changed as it likes: the
		 *																	strings under the names of its attributes, value, class, lang
		 *																	and content:<name> for each slot; what is not there is nothing
		 *	@param		string		$content			What the children drew, [[content]]
		 *	@param		array			$tokens				[ '[[token]]' => markup ]
		 *
		 *	@return 	string
		 */
		public static function fill( array &$appData, string $name, array $args, string $content, array $tokens ): string {

			$schema = $appData[self::REGISTRY][$name] ?? null;

			if( $schema === null )
				return '';

			// What a renderer did to the fills is seen here, since the table is read where it is first needed
			$run = [ 'fills' => null, 'slots' => (array) ( $appData[self::SLOTS] ?? [] ), 'tfills' => (array) ( $appData[self::FILLS] ?? [] ), 'plans' => [] ];
			$own = [];

			foreach( $tokens as $token => $markup )
				if( is_scalar( $markup ) === true )
					$own[(string) $token] = (string) $markup;

			// For a preview: the value of the call that is being drawn, between the comments that say where it came from
			$mark = $appData[self::MARK] ?? null;

			if( is_array( $mark ) === true && $mark[0] === $name && $mark[1] === ( $args['value'] ?? null ) && isset( $own['[[value]]'] ) === false && self::_valueIsContent( $schema['template'] ) === true )
				$own['[[value]]'] = $mark[2];

			return strtr( $schema['template'], $own + self::_placeholders( $run, $name, $schema, $args, $content ) + self::_site( $appData, $run, $name ) );
		}

		/**
		 *	The texts and the pictures a source reads through the register: what a tool that looks for the keys a
		 *	template uses, or for the slots of its pictures, asks. It is the source as it is written - the tree of
		 *	it, read once and not kept - and nothing is drawn or looked up: a value is no call, and a value that
		 *	holds one, or a fill, reads nothing
		 *
		 *	Of each call of [imagevalues] - the shortcode of the kernel that draws the picture of a slot - the first word where it is
		 *	a key, as an image; and
		 *	of each call of a registered component it lists, in the order they stand, the first word where its
		 *	source is a text, an image or a link, and each attribute of the type text, image or link - the
		 *	default where the call says none - that names a key: ~name, which the template and the nearest id
		 *	above the call - its own, where it has one - make a key of, and a key with a slash in front. A link
		 *	names a key only as ~name: written with a slash it is an address as well, which the drawing decides.
		 *	Not listed: a fixed text="...", a .field, what has a space, a bracket or a control character in it,
		 *	a ~name where there is no template or no id, a name nobody registered, a fill that stands in the
		 *	source as a textfill with a slash in front and the template a [template] includes
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$source				html+
		 *	@param		string		$template			The name the words of ~name are read under, what \Nino\Html::context() calls 'template'
		 *
		 *	@return 	array										[ [ 'name' => 'section-title', 'kind' => 'text', 'source' => '/template/page-home/hero/title', 'written' => '~title' ], ... ];
		 *																	an attribute adds 'attribute' => the name of it
		 */
		public static function sources( array &$appData, string $source, string $template ): array {

			$found = [];

			self::_sources( (array) ( $appData[self::REGISTRY] ?? [] ), \Nino\Html::tree( $appData, $source, false ), $template, '', 0, $found );

			return $found;
		}

		/**
		 *	The sources of the nodes of one level, and below
		 *
		 *	@param		array			$registry			The clean schemas
		 *	@param		array			$nodes
		 *	@param		string		$template
		 *	@param		string		$scope				The id of the nearest call above
		 *	@param		int				$depth
		 *	@param		array			&$found				(reference)
		 *
		 *	@return 	void
		 */
		private static function _sources( array $registry, array $nodes, string $template, string $scope, int $depth, array &$found ): void {

			if( $depth > Markup::MAX_DEPTH )
				return;

			foreach( $nodes as $node ) {

				if( is_array( $node ) === false || is_string( $node['n'] ?? null ) === false )
					continue;

				$inner = $scope;
				$schema = $registry[$node['n']] ?? null;

				// [imagevalues /slot] is a shortcode of the kernel and no component, and what it draws is a picture of a slot: its first word is read as the source of an image is
				if( $schema === null && $node['n'] === 'imagevalues' ) {

					$written = is_string( $node['s'] ?? null ) === true ? $node['s'] : '';
					$key = self::_key( $written, 'image', $template, $inner );

					if( $key !== null )
						$found[] = [ 'name' => 'imagevalues', 'kind' => 'image', 'source' => $key, 'written' => $written ];
				}

				if( $schema !== null ) {

					$given = is_array( $node['a'] ?? null ) === true ? $node['a'] : [];

					foreach( $schema['attributes'] as $attribute => $declared )
						if( $declared['type'] === 'id' ) {

							$own = self::_id( $declared, $given[$attribute] ?? null );
							$inner = $own === '' ? $scope : $own;
							break;
						}

					if( $schema['source'] !== 'none' && ( $schema['source'] !== 'text' || is_string( $given['text'] ?? null ) === false ) ) {

						$written = is_string( $node['s'] ?? null ) === true ? $node['s'] : '';
						$key = self::_key( $written, $schema['source'], $template, $inner );

						if( $key !== null )
							$found[] = [ 'name' => $node['n'], 'kind' => $schema['source'], 'source' => $key, 'written' => $written ];
					}

					foreach( $schema['attributes'] as $attribute => $declared )
						if( in_array( $declared['type'], [ 'text', 'image', 'link' ], true ) === true ) {

							$written = is_string( $given[$attribute] ?? null ) === true ? $given[$attribute] : $declared['default'];
							$key = self::_key( $written, $declared['type'], $template, $inner );

							if( $key !== null )
								$found[] = [ 'name' => $node['n'], 'kind' => $declared['type'], 'source' => $key, 'written' => $written, 'attribute' => (string) $attribute ];
						}
				}

				if( is_array( $node['c'] ?? null ) === true )
					self::_sources( $registry, $node['c'], $template, $inner, $depth + 1, $found );
			}
		}

		/**
		 *	The key a written source names, where it names one a scan can know: ~name is of the template and the scope, a
		 *	key with a slash in front is as it is written, but for a link, which has no such. What has a space, a
		 *	bracket or a control character in it names no key
		 *
		 *	@param		string		$written
		 *	@param		string		$kind					text, image or link
		 *	@param		string		$template
		 *	@param		string		$scope
		 *
		 *	@return 	string|null
		 */
		private static function _key( string $written, string $kind, string $template, string $scope ): ?string {

			if( $written === '' || ( $written[0] !== '~' && $written[0] !== '/' ) || preg_match( self::SHAPE, $written ) !== 1 )
				return null;

			if( $written[0] === '/' )
				return $kind === 'link' ? null : $written;

			if( $template === '' || $scope === '' || $written === '~' )
				return null;

			$key = '/template/'. $template. '/'. $scope. '/'. substr( $written, 1 );

			return preg_match( self::SHAPE, $key ) === 1 ? $key : null;
		}

		/**
		 *	The nodes of one level, one after another
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array			$nodes
		 *	@param		array			$context			Whole: all five keys
		 *	@param		array			&$run					(reference) What one render() shares: the register, the fills, the looks
		 *
		 *	@return 	string
		 */
		private static function _draw( array &$appData, array $nodes, array $context, array &$run, int $from = 0 ): string {

			// A tree built by hand can be as deep as it likes; the parser stops at the same depth
			if( $context['depth'] > Markup::MAX_DEPTH )
				return '';

			$html = '';
			$trace = ( $context['trace'] ?? false ) === true && ( $context['path'] ?? null ) !== null;

			// Where the nodes stand in the text of their source: inside a script, a style, a title or a textarea, or inside a tag, no comment is one
			$raw = '';
			$tag = '';

			foreach( $nodes as $at => $node ) {

				// What is no node - a string, a number, nothing - has none of the keys, and is nothing
				if( isset( $node['t'] ) === true ) {

					$html .= is_string( $node['t'] ) === true ? $node['t'] : '';

					if( $trace === true && is_string( $node['t'] ) === true )
						[ $raw, $tag ] = self::_stand( $node['t'], $raw, $tag );
				}
				else if( isset( $node['f'] ) === true )
					$html .= is_string( $node['f'] ) === true ? self::_fill( $appData, $node['f'], $context, $run ) : '';
				else if( isset( $node['n'] ) === true && is_string( $node['n'] ) === true ) {

					// The position of the call, for a preview: its own number after the path of the nodes it stands among
					$path = $trace === true && $raw === '' && $tag === '' && isset( $run['registry'][$node['n']] ) === true ? ( $context['path'] === '' ? '' : $context['path']. '.' ). ( $from + (int) $at ) : null;
					$drawn = self::_call( $appData, $node, $context, $run, $path );

					$html .= $path === null ? $drawn : self::_traced( 'n', ( $context['template'] === '' ? '' : $context['template']. ':' ). $path, $drawn );
				}
			}

			return $html;
		}

		/**
		 *	Where the end of a text leaves the reader of the html it is part of: inside the content of a script, a style, a title or a
		 *	textarea, and whether inside a tag. A '<' that begins no tag is taken for one, which leaves a comment out and does no
		 *	harm: in doubt nothing is traced
		 *
		 *	@param		string		$text
		 *	@param		string		$raw					The element whose content it is, '' for none
		 *	@param		string		$tag					'' outside a tag, '<' inside one, the quote where inside the quoted value of an attribute
		 *
		 *	@return 	array										[ $raw, $tag ]
		 */
		private static function _stand( string $text, string $raw, string $tag ): array {

			preg_match_all( '#<(/?)(script|style|title|textarea)\b|[<>"\']#i', $text, $found, PREG_SET_ORDER );

			foreach( $found as $hit ) {

				// Inside the quotes of the value of an attribute a '>' ends nothing
				if( $tag === '"' || $tag === "'" ) {

					if( $hit[0] === $tag )
						$tag = '<';

					continue;
				}

				if( $hit[0] === '>' )
					$tag = '';
				else if( $hit[0] === '"' || $hit[0] === "'" )
					$tag = $tag === '<' ? $hit[0] : $tag;
				else {

					$tag = '<';

					if( isset( $hit[2] ) === true )
						$raw = $hit[1] === '' ? strtolower( $hit[2] ) : ( strtolower( $hit[2] ) === $raw ? '' : $raw );
				}
			}

			return [ $raw, $tag ];
		}

		/**
		 *	Whether the template of a component writes its value as the content of an element and nowhere else: not in a tag, not in
		 *	a script, a style, a title or a textarea - the only place the comments around a value are comments - and writes it at all
		 *
		 *	@param		string		$template
		 *
		 *	@return 	bool
		 */
		private static function _valueIsContent( string $template ): bool {

			$parts = explode( '[[value]]', $template );

			if( count( $parts ) < 2 )
				return false;

			$raw = '';
			$tag = '';

			for( $i = 0; $i < count( $parts ) - 1; $i++ ) {

				[ $raw, $tag ] = self::_stand( $parts[$i], $raw, $tag );

				if( $raw !== '' || $tag !== '' )
					return false;
			}

			return true;
		}

		/**
		 *	What a drawing wrote for a preview, in the comment that says who wrote it: a position or a source, which is the
		 *	text of the comment and nothing else. A label that is not a position, a word of a template with one, or a source as
		 *	a key is written - which has no character that ends a comment in it - is not traced: what is drawn is drawn without
		 *
		 *	@param		string		$kind					n for a call, s for the value of a source
		 *	@param		string		$label
		 *	@param		string		$html					What was drawn
		 *
		 *	@return 	string
		 */
		private static function _traced( string $kind, string $label, string $html ): string {

			$fits = $kind === 'n'
				? preg_match( '/^(?:[a-z0-9]+(?:-[a-z0-9]+)*:)?[0-9]+(?:\.[0-9]+)*$/D', $label ) === 1
				: preg_match( '/^(?:text|[~\/.][a-z0-9\/._-]*)$/D', $label ) === 1 && str_contains( $label, '--' ) === false;

			return $fits === true && strlen( $label ) <= self::TRACE_LENGTH ? '<!--nino:'. $kind. ' '. $label. '-->'. $html. '<!--/nino:'. $kind. '-->' : $html;
		}

		/**
		 *	A textfill: the text of a key in the language of the page, as the fills hold it, or a field of the element
		 *
		 *	A key with a slash in front is looked up in \Nino\Html::getFills() - the table is read once for a
		 *	drawing - and what it holds goes into the page as it is, as the fills of a page always have: they are
		 *	the site's own words and the project's to write markup into (a fill that holds another is resolved, at
		 *	most ten passes, by \Nino\Html::resolveTextfill()). A fill inside the key is put in first, as the
		 *	fills of a page are. A key nobody has a text for - an empty text is one - stays written, [[key]],
		 *	as a page keeps one. A key without a slash is a field of the element, as \Nino\Modules\Elements::fills()
		 *	writes it - [[.id]], [[.uri]], [[.slug]], [[.lang]] and each field, escaped by the type of its field; one
		 *	the element has no field for, or there is no element, stays written, as an unknown fill does: other code
		 *	of the page fills such a token later
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$key					Without brackets
		 *	@param		array			$context
		 *	@param		array			&$run					(reference)
		 *
		 *	@return 	string
		 */
		private static function _fill( array &$appData, string $key, array $context, array &$run ): string {

			if( $key === '' )
				return '';

			if( $key[0] !== '/' ) {

				// The tokens of a loop the call stands in, the innermost first; then the field of an element
				if( isset( $context['fills']['[['. $key. ']]'] ) === true && is_scalar( $context['fills']['[['. $key. ']]'] ) === true )
					return (string) $context['fills']['[['. $key. ']]'];

				// What no element has a field for is written as it stands: the code that draws the page may fill it later
				$element = self::_element( $context['element'] );
				$fills = $element === null ? [] : \Nino\Modules\Elements::fills( $element['element'], $element['model'], $element['id'] );

				return isset( $fills['[['. $key. ']]'] ) === false ? '[['. $key. ']]' : str_replace( '&#91;', '[', (string) $fills['[['. $key. ']]'] );
			}

			$key = self::_inner( $appData, $key );
			$value = self::_lookup( $appData, $run, $key );

			return $value === null ? '[['. $key. ']]' : $value;
		}

		/**
		 *	The fills inside a key put in, one level, as a page puts them in: a fill nobody has a text for stays
		 *	written. The one place that reads a key with a fill in it - a textfill, the source of a call
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$key
		 *
		 *	@return 	string
		 */
		private static function _inner( array &$appData, string $key ): string {

			if( str_contains( $key, '[[' ) === false )
				return $key;

			return (string) preg_replace_callback( '/\[\[([^\[\]]+)\]\]/', function( array $inner ) use ( &$appData ): string {
				return \Nino\Html::resolveTextfill( $appData, $inner[1] ) ?? $inner[0];
			}, $key );
		}

		/**
		 *	The text of a value with the fills of the site in it put in - every one with a slash in front, as a
		 *	fixed text of a call has always had them: the text of the key in the language of the page, nothing where
		 *	nobody has one. What is put in is a text like the rest and is escaped with it
		 *
		 *	In a loop the tokens of its round are put in, in the same pass: the [[title]] and the [[.slug]] the
		 *	element has a field for. They are the loop's own and the value is no source for another one - what a token
		 *	holds is the text of the field, read as the text it is: it is never looked at for a fill, a key of the site
		 *	or a call, and a token the loop has no field for stays written. [[.lang]] is markup, not a field, and is
		 *	none of them. $mode says how the text of a token is put in, since the value is read on by what the caller
		 *	does with it: 'raw' - it is escaped as it stands, a string -; 'text' - the text is read as written and
		 *	entities become their characters, so what goes in is escaped once more, which the reading undoes; 'link' -
		 *	the value is read as an address: a token at its start or after page: is the address (its scheme is looked
		 *	at by _address() afterwards), anywhere else it is one part of it and written as such, percent-encoded -
		 *	after mailto: or tel: with the @ and the + it needs left - so that a field cannot make a path of its own
		 *	of what it holds
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array			&$run					(reference)
		 *	@param		string		$value
		 *	@param		array			$tokens				The fills of the loops the value stands in, [ '[[token]]' => escaped text ]; [] outside a loop
		 *	@param		string		$mode					raw, text or link
		 *
		 *	@return 	string
		 */
		private static function _fills( array &$appData, array &$run, string $value, array $tokens = [], string $mode = 'raw' ): string {

			if( str_contains( $value, '[[' ) === false )
				return $value;

			if( $tokens === [] )
				return (string) preg_replace_callback( '/\[\[(\/[^\[\]]+)\]\]/', function( array $found ) use ( &$appData, &$run ): string {
					return self::_lookup( $appData, $run, $found[1] ) ?? '';
				}, $value );

			return (string) preg_replace_callback( self::TOKEN, function( array $found ) use ( &$appData, &$run, $value, $tokens, $mode ): string {

				if( $found[1][0][0] === '/' )
					return self::_lookup( $appData, $run, $found[1][0] ) ?? '';

				$token = '[['. $found[1][0]. ']]';

				if( $found[1][0] === '.lang' || isset( $tokens[$token] ) === false || is_scalar( $tokens[$token] ) === false )
					return $found[0][0];

				$text = self::_tokenText( (string) $tokens[$token] );

				if( $mode === 'raw' )
					return $text;

				$before = substr( $value, 0, $found[0][1] );

				if( $mode === 'text' || $before === '' || $before === 'page:' )
					return self::escape( $text );

				if( preg_match( '/^[a-z][a-z0-9+.-]*:$/iD', $before ) === 1 )
					return str_replace( [ '%40', '%2B' ], [ '@', '+' ], rawurlencode( $text ) );

				return rawurlencode( $text );
			}, $value, -1, $count, PREG_OFFSET_CAPTURE );
		}

		/**
		 *	Whether a value holds a token of the loop it stands in - one the loop has a field for
		 *
		 *	@param		string		$value
		 *	@param		array			$tokens				The fills of the loops
		 *
		 *	@return 	bool
		 */
		private static function _holds( string $value, array $tokens ): bool {

			if( $tokens === [] || preg_match_all( self::TOKEN, $value, $found ) === 0 )
				return false;

			foreach( $found[1] as $name )
				if( $name !== '.lang' && $name[0] !== '/' && isset( $tokens['[['. $name. ']]'] ) === true )
					return true;

			return false;
		}

		/**
		 *	What a token of a loop says as a text: the text of the field, as the fill of the loop holds it - escaped for
		 *	html and, for a field that may hold some, with its tags - read back to the characters it is, so that the
		 *	caller escapes it for the place it writes it to. A line break of a field is a line break of the text
		 *
		 *	@param		string		$fill					The token of the loop
		 *
		 *	@return 	string
		 */
		private static function _tokenText( string $fill ): string {
			$fill = (string) preg_replace( '#<br\s*/?>(?:\r?\n)?#i', "\n", $fill );

			return trim( self::clean( html_entity_decode( strip_tags( \Nino\Html::breaksToNewlines( $fill ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
		}

		/**
		 *	The text of a key as the fills hold it, with the fills inside it put in (at most ten passes, by
		 *	\Nino\Html::resolveTextfill()) as a page does. It is a text: what it holds is never read as a call
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array			&$run					(reference)
		 *	@param		string		$key					Without brackets
		 *
		 *	@return 	string|null							Null where nobody has a text for the key
		 */
		private static function _lookup( array &$appData, array &$run, string $key ): ?string {

			// Read once for a drawing; a renderer may add a fill, and the next node sees it (see _call())
			if( $run['fills'] === null )
				$run['fills'] = \Nino\Html::getFills( $appData );

			$value = $run['fills']['[['. $key. ']]'] ?? null;

			if( is_scalar( $value ) === false )
				return null;

			$value = (string) $value;

			// The fills in it, from the table at hand, as \Nino\Html::resolveTextfill() puts them in: every fill that is one, at
			// most ten passes - resolveTextfill() builds the table again for every value that has a fill in it
			for( $pass = 0; $pass < 10 && str_contains( $value, '[[' ) === true; $pass++ ) {

				$fills = $run['fills'];
				$next = (string) preg_replace_callback( '/\[\[([^\[\]]+)\]\]/', static function( array $found ) use ( $fills ): string {
					return is_scalar( $fills[$found[0]] ?? null ) === true ? (string) $fills[$found[0]] : $found[0];
				}, $value );

				if( $next === $value )
					break;

				$value = $next;
			}

			return $value;
		}

		/**
		 *	One call, as the order in render() says
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array			$node					A call: n, s, a, c
		 *	@param		array			$context
		 *	@param		array			&$run					(reference)
		 *	@param		string|null	$path					The position of the call where the drawing is traced, null for none
		 *
		 *	@return 	string
		 */
		private static function _call( array &$appData, array $node, array $context, array &$run, ?string $path = null ): string {

			$name = (string) $node['n'];
			$schema = $run['registry'][$name] ?? null;

			if( $schema === null )
				return self::_unknown( $appData, $node, $context, $run );

			$given = is_array( $node['a'] ?? null ) === true ? $node['a'] : [];
			$source = is_string( $node['s'] ?? null ) === true ? $node['s'] : '';

			// 6. The id of the call, which is the scope of its children and of its own words as well: [section-wrap id="hero" image="~background"]
			// reads the key of the background of the hero. Found first, since an attribute that reads a key may stand before the id in the schema
			$plan = $run['plans'][$name] ?? self::_plan( $run, $name, $schema );
			$here = $context;
			$scope = $context['scope'];
			$own = '';

			if( $plan['id'] !== '' ) {

				$own = self::_id( $schema['attributes'][$plan['id']], $given[$plan['id']] ?? null );

				if( $own !== '' )
					$scope = $here['scope'] = $own;
			}

			// 2. The attributes, and the classes they make
			$class = $name;
			$args = [];
			$fills = [];
			$none = '';
			$bare = false;

			foreach( $schema['attributes'] as $attribute => $declared ) {

				$attribute = (string) $attribute;
				$raw = $given[$attribute] ?? null;

				if( is_string( $declared['options'] ?? null ) === true )
					$declared = self::_resolve( $appData, $name, $attribute, $declared );

				switch( $declared['type'] ) {

					case 'choice':

						if( ( $declared['responsive'] ?? false ) === true && is_string( $raw ) === true )
							[ $value, $more ] = self::_responsive( $raw, $declared['options'], $declared['default'], ' '. $name. '--', $attribute );
						else {
							$value = is_string( $raw ) === true && in_array( $raw, $declared['options'], true ) === true ? $raw : $declared['default'];
							$more = $declared['class'] === true && $value !== $declared['default'] && $value !== '' ? ' '. $name. '--'. $attribute. '-'. $value : '';
						}

						// A call that says no ground is one whose value is the standard: it cannot be told from one that says the standard
						if( $attribute === 'ground' )
							$bare = $value === $declared['default'];

						// An option that is no class is whatever its schema or its method says: written escaped
						$class .= $more;
						$value = self::escape( $value );
						break;

					case 'bool':

						// true is the bare word of a switch; a word that is in neither list is the default
						$word = is_string( $raw ) === true ? strtolower( $raw ) : '';
						$on = $raw === true || in_array( $word, self::ON, true ) === true ? true : ( in_array( $word, self::OFF, true ) === true ? false : $declared['default'] );
						$value = $on === true ? '1' : '0';

						if( $on === true && $declared['class'] === true )
							$class .= ' '. $name. '--'. $attribute;

						break;

					case 'int':

						$value = (string) $declared['default'];

						if( is_string( $raw ) === true && preg_match( '/^-?\d{1,9}$/D', $raw ) === 1 )
							$value = (string) max( $declared['min'] ?? PHP_INT_MIN, min( $declared['max'] ?? PHP_INT_MAX, (int) $raw ) );

						break;

					case 'id':

						$value = $own;
						break;

					case 'link':
					case 'image':

						$value = self::_reference( $appData, $run, $declared['type'], is_string( $raw ) === true ? $raw : $declared['default'], false, $here, 'plain', $none ) ?? '';
						break;

					case 'text':

						// A second text of a call, a caption or a label: a reference to one (~name, a key, .field) as the first word
						// is, or the text as it is written, with the fills of the site in it
						$written = is_string( $raw ) === true ? $raw : $declared['default'];
						$value = self::_isReference( $written ) === true
							? ( self::_reference( $appData, $run, 'text', $written, true, $here, 'plain', $none ) ?? '' )
							: self::_text( self::_fills( $appData, $run, $written, $context['fills'], 'text' ), 'plain' );
						break;

					default:

						$value = self::escape( is_string( $raw ) === true ? self::_fills( $appData, $run, $raw, $context['fills'], 'raw' ) : $declared['default'] );
				}

				$args[$attribute] = $value;

				if( $declared['class'] === false )
					$fills['[['. $attribute. ']]'] = $value;
			}

			// 3. The look
			[ $looks, $standard, , $grounds, $mods ] = self::_looks( $appData, $run, $name, $schema );

			$look = is_string( $given['look'] ?? null ) === true && in_array( $given['look'], $looks, true ) === true ? $given['look'] : $standard;

			if( $look !== 'regular' )
				$class .= ' '. $name. '--look-'. $look;

			// The look stands on a ground where the call names none: the class of the contract of the grounds, and the ground a renderer is given
			if( $bare === true && isset( $grounds[$look] ) === true ) {

				$args['ground'] = self::escape( $grounds[$look] );

				if( $schema['attributes']['ground']['class'] === true )
					$class .= ' '. $name. '--ground-'. $grounds[$look];
				else
					$fills['[[ground]]'] = $args['ground'];
			}

			// The additions the call names: the words of MODS the component has, none of an axis that is named twice, in the order of MODS
			if( is_string( $given['mod'] ?? null ) === true )
				foreach( self::_modsDrawn( $given['mod'], $mods ) as $word )
					$class .= ' '. $name. '--mod-'. $word;

			// 4. The source, and 5. nothing to say is nothing drawn
			$value = '';
			$lang = '';
			$marked = '';

			if( $schema['source'] !== 'none' ) {

				$fixed = $schema['source'] === 'text' && is_string( $given['text'] ?? null ) === true ? $given['text'] : null;

				// What a text may hold is the format of the schema, and where the call has an attribute named format, what that says
				$format = $schema['format'] ?? 'plain';

				if( $plan['format'] === true )
					$format = $args['format'];

				if( $fixed !== null )
					$resolved = self::_text( self::_fills( $appData, $run, $fixed, $context['fills'], 'text' ), $format );
				else
					$resolved = self::_reference( $appData, $run, $schema['source'], $source, true, $here, $format, $lang );

				// A container whose text is optional and that holds something draws what it holds where its text is empty: a table whose rows
				// come from a loop. Any other component whose source draws nothing draws nothing
				if( ( $resolved === null || $resolved === '' ) && ( ( $schema['optional'] ?? false ) !== true || is_array( $node['c'] ?? null ) === false || $node['c'] === [] ) )
					return '';

				$resolved ??= '';

				// For a preview: the value of a text between two comments that say where it came from - where the template writes it as the
				// content of an element and no renderer is handed it. Not a link or a picture: their value stands in an attribute or is looked up
				$value = $resolved !== '' && $path !== null && $schema['source'] === 'text' && isset( $run['renderers'][$name] ) === false && ( $run['marks'][$name] ??= self::_valueIsContent( $schema['template'] ) ) === true
					? self::_traced( 's', $fixed !== null ? 'text' : $source, $resolved ) : $resolved;

				// A renderer is handed the value as it is; where it has the template of its component filled by fill(), fill() marks the value there
				if( $resolved !== '' && $path !== null && $schema['source'] === 'text' && isset( $run['renderers'][$name] ) === true )
					$marked = self::_traced( 's', $fixed !== null ? 'text' : $source, $resolved );
			}

			// 7. The children - 6. an id gives them its scope
			$inner = [ 'template' => $context['template'], 'scope' => $scope, 'place' => $name, 'root' => $context['root'] === '' ? $name : $context['root'], 'element' => $context['element'], 'fills' => $context['fills'], 'depth' => $context['depth'] + 1 ] + ( $path === null ? [] : [ 'trace' => true, 'path' => $path ] );
			$content = '';
			$slotted = [];

			// A component that draws what it holds itself is handed the nodes, and the context to draw them in, which it changes for each round
			if( ( $schema['children'] ?? '' ) === 'nodes' )
				$context = $inner + [ 'children' => is_array( $node['c'] ?? null ) === true ? $node['c'] : [] ];
			else {

				$slots = $run['slots'][$name] ?? [];

				foreach( $slots as $slot )
					$slotted['[[content:'. $slot. ']]'] = '';

				if( is_array( $node['c'] ?? null ) === true ) {

					if( $slots === [] )
						$content = self::_draw( $appData, $node['c'], $inner, $run );
					else
						foreach( $node['c'] as $at => $child ) {

							$html = self::_draw( $appData, [ $child ], $inner, $run, (int) $at );

							if( is_array( $child ) === true && in_array( $child['n'] ?? null, $slots, true ) === true )
								$slotted['[[content:'. $child['n']. ']]'] .= $html;
							else
								$content .= $html;
						}
				}
			}

			// 8. The renderer, or the template
			if( isset( $run['renderers'][$name] ) === true ) {

				$renderer = $run['renderers'][$name];

				$args = [ 'value' => $value, 'source' => $source, 'class' => $class, 'look' => $look, 'lang' => $lang ] + $args;

				foreach( $slotted as $token => $html )
					$args['content:'. substr( $token, 10, -2 )] = $html;

				// For a preview: what fill() puts in the place of the value, where the template writes it as the content of an element
				if( $marked !== '' && $marked !== $value )
					$appData[self::MARK] = [ $name, $value, $marked ];

				try {
					$html = $renderer( $appData, $args, $content, $context );
				}
				catch( \Exception $thrown ) {

					// Against AGENTS.md, 8.4, which has a bug in a feature fail the request: a renderer is the code of a
					// feature, and the page it stands in is the site's. A page with a hole in it is the lesser harm, and the
					// log says which renderer it was, once. An \Error - a type, a missing method - is a bug of this code and goes on up
					self::_notice( $appData, 'renderer '. $name, 'Components: the renderer of "'. $name. '" threw '. self::_class( $thrown ). ': '. self::_shown( $thrown->getMessage() ), E_USER_WARNING );
					$html = '';
				}

				unset( $appData[self::MARK] );

				// What it did to the fills is seen from the next node on
				$run['fills'] = null;

				return is_string( $html ) === true ? $html : ( is_scalar( $html ) === true ? (string) $html : '' );
			}

			$placeholders = [ '[[class]]' => $class, '[[value]]' => $value, '[[content]]' => $content, '[[id]]' => $own === '' ? '' : ' id="'. $own. '"', '[[lang]]' => $lang ] + $slotted + $fills;

			if( ( $run['tfills'][$name] ?? [] ) !== [] )
				$placeholders += self::_site( $appData, $run, $name );

			return strtr( $schema['template'], $placeholders );
		}

		/**
		 *	The fills of the site that the template of a component holds, written with a slash in front: the text of each
		 *	key, as a plain text, nothing for a key nobody has a text for
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array			&$run					(reference) Holds the keys each template names, and the fills of the drawing
		 *	@param		string		$name
		 *
		 *	@return 	array										[ '[[<key>]]' => text ]
		 */
		private static function _site( array &$appData, array &$run, string $name ): array {

			$site = [];

			foreach( $run['tfills'][$name] ?? [] as $key )
				$site['[['. $key. ']]'] = self::_text( self::_lookup( $appData, $run, $key ) ?? '', 'plain' );

			return $site;
		}

		/**
		 *	The placeholders of a template from what a renderer is handed - the other way round from what _call() makes
		 *	of a call: class, value, content, the tag form of the id, lang, the children of each slot and each attribute that is no class,
		 *	each a string and nothing where the argument is none
		 *
		 *	@param		array			&$run					(reference)
		 *	@param		string		$name
		 *	@param		array			$schema				The clean schema
		 *	@param		array			$args
		 *	@param		string		$content
		 *
		 *	@return 	array
		 */
		private static function _placeholders( array &$run, string $name, array $schema, array $args, string $content ): array {

			$plan = $run['plans'][$name] ?? self::_plan( $run, $name, $schema );
			$text = static fn( string $key ): string => is_string( $args[$key] ?? null ) === true ? $args[$key] : '';
			$slug = $plan['id'] === '' ? '' : $text( $plan['id'] );
			$placeholders = [ '[[class]]' => $text( 'class' ), '[[value]]' => $text( 'value' ), '[[content]]' => $content, '[[id]]' => $slug === '' ? '' : ' id="'. $slug. '"', '[[lang]]' => $text( 'lang' ) ];

			foreach( $run['slots'][$name] ?? [] as $slot )
				$placeholders['[[content:'. $slot. ']]'] = $text( 'content:'. $slot );

			foreach( $plan['tokens'] as $attribute )
				$placeholders += [ '[['. $attribute. ']]' => $text( $attribute ) ];

			return $placeholders;
		}

		/**
		 *	What the drawing of a component needs to know of its attributes, found once for a name in a drawing: the
		 *	attribute of the type id, those that are the token of their own name (no class), and whether there is one
		 *	named format
		 *
		 *	@param		array			&$run					(reference) The plan is kept in it
		 *	@param		string		$name
		 *	@param		array			$schema				The clean schema
		 *
		 *	@return 	array										[ 'id' => the attribute or '', 'tokens' => [ attribute, ... ], 'format' => bool ]
		 */
		private static function _plan( array &$run, string $name, array $schema ): array {

			$plan = [ 'id' => '', 'tokens' => [], 'format' => isset( $schema['attributes']['format'] ) ];

			foreach( $schema['attributes'] as $attribute => $declared ) {

				if( $declared['type'] === 'id' )
					$plan['id'] = (string) $attribute;

				if( $declared['class'] === false )
					$plan['tokens'][] = (string) $attribute;
			}

			return $run['plans'][$name] = $plan;
		}

		/**
		 *	The value of an attribute of the type id: a word, or nothing. A value that is no id is none; a bare word says nothing, which is the default
		 *
		 *	@param		array			$declared			The attribute's clean schema
		 *	@param		mixed			$raw					What the call says
		 *
		 *	@return 	string
		 */
		private static function _id( array $declared, mixed $raw ): string {
			return is_string( $raw ) === false ? $declared['default'] : ( strlen( $raw ) <= self::ID_LENGTH && preg_match( self::ID, $raw ) === 1 ? $raw : '' );
		}

		/**
		 *	Whether what an attribute of the type text says is a reference to a text - ~name, a key with a slash in
		 *	front, .field - and not the text itself. A reference is one word: a ~ or a / with a space after it, or a
		 *	dot that is no field, is a text that begins that way
		 *
		 *	@param		string		$written
		 *
		 *	@return 	bool
		 */
		private static function _isReference( string $written ): bool {

			if( $written === '' )
				return false;

			if( $written[0] === '.' )
				return preg_match( self::FIELD, substr( $written, 1 ) ) === 1;

			return ( $written[0] === '~' || $written[0] === '/' ) && preg_match( self::SHAPE, $written ) === 1;
		}

		/**
		 *	A name that has no schema: a shortcode that was registered with \Nino\Html::addShortcode() is
		 *	called as it always was - its callbacks, with the arguments of the call - and what it answers
		 *	is the end of it (\Nino\Html::drawShortcode()). A name that is none is nothing: nothing is drawn and nor are its
		 *	children, and the log is told - once in a request for each name. The one place that knows what to
		 *	do with a call that has no schema
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array			$node					The call
		 *	@param		array			$context			Whole: all keys
		 *	@param		array			&$run					(reference)
		 *
		 *	@return 	string
		 */
		private static function _unknown( array &$appData, array $node, array $context, array &$run ): string {

			$html = Html::drawShortcode( $appData, $node, $context );

			if( $html !== null ) {

				// A shortcode may have added a fill: the next node sees it
				$run['fills'] = null;

				return $html;
			}

			$name = (string) $node['n'];

			// A feature that is off leaves its names in every template, and every request of every page meets them: said once an hour for each name, as
			// Http::_dropped() says what a server drops - a site without basis wrote 3 entries for each request, 121617 bytes of log for 132 requests
			self::_notice( $appData, 'unknown '. $name, 'Components: "'. self::_shown( $name ). '" is no component that is registered; it and what it holds are not drawn', E_USER_NOTICE, self::UNKNOWN_WINDOW );

			return '';
		}

		/**
		 *	Say something in the log - once in a request, for the first NOTICES things
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$what					What it is about: the same words, the same line
		 *	@param		string		$message
		 *	@param		int				$level				E_USER_NOTICE, or E_USER_WARNING for what is broken
		 *	@param		int				$window				More than 0: the seconds in which the same thing is said once, however many requests meet it (\Nino\Feature::count()); 0 for once in a request
		 *
		 *	@return 	void
		 */
		private static function _notice( array &$appData, string $what, string $message, int $level = E_USER_NOTICE, int $window = 0 ): void {

			$what = substr( $what, 0, 120 );

			if( isset( $appData[self::NOTICED][$what] ) === true || count( (array) ( $appData[self::NOTICED] ?? [] ) ) >= self::NOTICES )
				return;

			$appData[self::NOTICED][$what] = true;

			if( $window > 0 && \Nino\Feature::count( $appData, self::NOTICE_COUNTER, $what, 1, $window ) === false )
				return;

			trigger_error( $message, $level );
		}

		/**
		 *	The first word of a call, or the value of an attribute that is a link or an image: what it names, ready
		 *	to be written. A text of a key, a field of an element, an address, a reference to a picture - and null where
		 *	there is nothing
		 *
		 *	~name is the key of this template and scope; a template or a scope that is not there is no key and is
		 *	said once. A key with a slash in front is as it is written. .field is a field of the element, nothing
		 *	where there is none. A text is escaped by its format - plain: the entities read as the characters they are,
		 *	then escaped once; the others are sanitized - and for the key's text the language it is in, where that is
		 *	not the language of the page, goes into $lang as the attribute that says it. A link is an address: a key with a slash in front that has no text is written as
		 *	the address it is, a key under /_nino/webpage/ - the address of a page, which is written without the
		 *	directory the site is served from - has that directory put in front, and nothing is an address that
		 *	a browser would take for a script (a scheme but http, https, mailto and tel, a control character, a
		 *	second slash). In an attribute, a link that is no ~key and no .field is an address. An image is the
		 *	reference to the picture - the key as it is, escaped, or, for an image field of the element, the name of the field - and the
		 *	renderer looks the picture up
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array			&$run					(reference)
		 *	@param		string		$kind					text, link or image
		 *	@param		string		$reference		What is written
		 *	@param		bool			$first				The first word of a call, and not the value of an attribute
		 *	@param		array			$context
		 *	@param		string		$format				What a text may hold
		 *	@param		string		&$lang				(reference) The attribute that names the language a text is in, or ''
		 *
		 *	@return 	string|null
		 */
		private static function _reference( array &$appData, array &$run, string $kind, string $reference, bool $first, array $context, string $format, string &$lang ): ?string {

			$start = $reference === '' ? '' : $reference[0];

			// .field is a field of the element; where it is the value of an attribute and no name of a field, an address
			if( $start === '.' && ( $first === true || preg_match( self::FIELD, substr( $reference, 1 ) ) === 1 ) )
				return self::_field( $kind, substr( $reference, 1 ), $context['element'] );

			// Any other value of a link that is no key is an address, with the fills of the site in it. page:/contact is the address of that page
			// in the language of the page
			// In a loop an address that holds a token of it is one as well, whatever it starts with: the key it might be is the author's,
			// not the field's
			$tokens = $first === false ? $context['fills'] : [];

			if( $kind === 'link' && $start !== '~' && ( $start !== '/' || self::_holds( $reference, $tokens ) === true ) ) {

				$address = html_entity_decode( self::_fills( $appData, $run, $reference, $tokens, 'link' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

				return str_starts_with( $address, 'page:' ) === true ? self::_page( $appData, substr( $address, 5 ) ) : self::_address( $address );
			}

			if( $start === '~' ) {

				if( $context['template'] === '' || $context['scope'] === '' ) {

					self::_notice( $appData, 'scope '. $context['template']. ' '. $context['scope']. ' '. $reference,
						'Components: "'. self::_shown( $reference ). '" is read in template "'. self::_shown( $context['template'] ). '" and scope "'. self::_shown( $context['scope'] ). '", which leaves no key: it needs a template and an id above it' );

					return null;
				}

				$key = '/template/'. $context['template']. '/'. $context['scope']. '/'. self::_inner( $appData, substr( $reference, 1 ) );
			}
			else if( $start === '/' )
				$key = self::_inner( $appData, $reference );
			else
				return null;

			if( $kind === 'image' )
				return self::escape( $key );

			$value = self::_lookup( $appData, $run, $key );

			if( $kind === 'link' ) {

				if( $value === null )
					return $start === '/' ? self::_address( html_entity_decode( $key, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) : null;

				$value = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

				if( str_starts_with( $value, 'page:' ) === true )
					return self::_page( $appData, substr( $value, 5 ) );

				// The address of a page is its own within the project, '/contact'; a link to it carries the directory the project is served from
				if( str_starts_with( $key, '/_nino/webpage/' ) === true && str_starts_with( $value, '/' ) === true )
					$value = rtrim( \Nino\Filesystem::getDir( $appData ), '/' ). $value;

				return self::_address( $value );
			}

			if( $value === null )
				return null;

			$origin = \Nino\Html::fillOrigin( $appData, $key );
			$lang = $origin === null ? '' : ' lang="'. self::escape( \Nino\Locales::languageTag( $origin ) ). '"';

			return self::_text( $value, $format );
		}

		/**
		 *	The address of an internal page in the language of the page, as \Nino\Modules\Legal::url() writes
		 *	the address of one of its own: the route of the page for the current language, else for the native one,
		 *	with the directory the project is served from in front. The path is the Element-URI of the page - names
		 *	of letters, digits, dots, hyphens and underscores between slashes, and no way out - and a page nobody
		 *	routes, or one whose route is a subtree, is no address
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$path					'/contact'
		 *
		 *	@return 	string|null
		 */
		private static function _page( array &$appData, string $path ): ?string {

			// What follows the name of the page - ?query, #anchor, both - is the link's own and goes behind the address
			$cut = strcspn( $path, '?#' );
			$rest = substr( $path, $cut );
			$path = substr( $path, 0, $cut );

			if( preg_match( self::PAGE_PATH, $path ) !== 1 || str_contains( $path, '..' ) === true || preg_match( '/[\s\x00-\x1f\x7f]/', $rest ) === 1
				|| is_array( $appData['/nino/http/routes'] ?? null ) === false )
				return null;

			foreach( array_unique( [ \Nino\Locales::getCurrentLocale( $appData ), \Nino\Locales::getNativeLocale( $appData ) ] ) as $locale ) {

				$routeKey = \Nino\Http::findRouteUri( $appData, $path, $locale, 'GET' );

				if( $routeKey === null )
					continue;

				// A route that is an address of the site - no subtree, no space or control character, not below /_ or /., and not //x or /\x,
				// which a browser reads as another host - by the rule of \Nino\Http::pages(), which the sitemap and the menus of redirects use
				$pages = \Nino\Http::pages( [ $routeKey => $appData['/nino/http/routes'][$routeKey] ] );

				if( $pages === [] || $pages[0]['wildcard'] === true )
					return null;

				return self::_address( rtrim( \Nino\Filesystem::getDir( $appData ), '/' ). $pages[0]['path']. $rest );
			}

			return null;
		}

		/**
		 *	A field of the element of a loop, as a source names it: .id the number in the loop, .uri the uri of the
		 *	element, .slug its name, any other the field of that name - a text by the format of its field, a link as
		 *	an address, an image as the name of the field: the reference \Nino\Images::picture() reads for the element of a
		 *	loop, which looks the file up itself, with the alt text the model of the field names
		 *
		 *	@param		string		$kind					text, link or image
		 *	@param		string		$field				Without the dot
		 *	@param		mixed			$context			The element of the context
		 *
		 *	@return 	string|null							Null where there is no element or no such field
		 */
		private static function _field( string $kind, string $field, mixed $context ): ?string {

			$element = self::_element( $context );

			if( $element === null )
				return null;

			$value = null;

			if( $field === 'id' || $field === 'uri' || $field === 'slug' )
				$value = $field === 'id' ? (string) $element['id'] : ( $field === 'uri' ? (string) ( $element['element']['.uri'] ?? '' ) : \Nino\Modules\Elements::slug( $element['element'] ) );
			else if( is_array( $element['model'][$field] ?? null ) === true )
				$value = $element['element'][$field] ?? '';

			if( $value === null || is_scalar( $value ) === false )
				return null;

			$model = $field === 'id' || $field === 'uri' || $field === 'slug' ? null : $element['model'][$field];

			if( $kind === 'image' )
				return $model === null || ( $model['type'] ?? '' ) !== 'image' || is_string( $value ) === false || $value === '' ? null : self::escape( $field );

			if( $kind === 'link' )
				return self::_address( (string) $value );

			// A field is written by its type, as every renderer of a field writes it; the brackets are the characters they are
			return $model === null ? self::escape( (string) $value ) : str_replace( '&#91;', '[', self::clean( \Nino\Html::fieldValue( is_string( $value ) === true ? self::clean( $value ) : $value, $model ) ) );
		}

		/**
		 *	The element of a loop, if what the context holds is one
		 *
		 *	@param		mixed			$element			[ 'uri', 'id', 'element', 'model' ], or null
		 *
		 *	@return 	array|null
		 */
		private static function _element( mixed $element ): ?array {

			if( is_array( $element ) === false || is_array( $element['element'] ?? null ) === false || is_array( $element['model'] ?? null ) === false )
				return null;

			return [ 'element' => $element['element'], 'model' => $element['model'], 'id' => (int) ( $element['id'] ?? 0 ) ];
		}

		/**
		 *	A text made safe to write into html by what it may hold: plain is read as the text it is, the entities
		 *	being the characters they stand for, and escaped once; the other formats are sanitized
		 *
		 *	@param		string		$text
		 *	@param		string		$format				One of \Nino\Html::FORMATS
		 *
		 *	@return 	string
		 */
		private static function _text( string $text, string $format ): string {

			$text = self::clean( $text );

			if( $format === 'plain' )
				return self::escape( html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );

			// What the cleaning of the html reads out of an entity - &#x7f; - is a character again, and is taken out once more
			return self::clean( \Nino\Html::sanitizeHtml( $text, $format ) );
		}

		/**
		 *	Whether a link would be drawn for an address as it is written - with its entities, as a template or a text holds
		 *	it: a reference to a page of the site, or what _address() lets pass. A tool that takes a link target asks this
		 *	before it writes one, so that it stores nothing the drawing drops
		 *
		 *	@param		string		$written			The address as it is written
		 *
		 *	@return 	bool
		 */
		public static function address( string $written ): bool {

			$href = html_entity_decode( $written, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

			if( preg_match( '#^page:/[^\\s]*$#D', $href ) === 1 )
				return str_contains( $href, '..' ) === false && preg_match( '/[\x00-\x1F\x7F]/', $href ) !== 1;

			return $href !== '' && self::_address( $href ) !== null;
		}

		/**
		 *	An address, escaped - or null where its scheme is none a link may take. What a site's own address
		 *	looks like, a path or an anchor or one of four schemes, passes; a protocol-relative one does not.
		 *	A browser drops a control character in front of a scheme before it reads the address, so none is
		 *	allowed to stand anywhere in it
		 *
		 *	@param		string		$href					With its entities read
		 *
		 *	@return 	string|null
		 */
		private static function _address( string $href ): ?string {

			$href = trim( str_replace( [ "\r", "\n", "\t" ], '', $href ) );

			if( preg_match( '/[\x00-\x1F\x7F]/', $href ) === 1 )
				return null;

			if( str_starts_with( $href, '//' ) === true || str_starts_with( $href, '/\\' ) === true || str_starts_with( $href, '\\' ) === true )
				return null;

			if( preg_match( '#^[a-z][a-z0-9+.-]*:#i', $href ) === 1 && preg_match( '#^(https?|mailto|tel):#i', $href ) !== 1 )
				return null;

			return self::escape( $href );
		}

		/**
		 *	What a responsive choice makes of what is written, "100 m:50 l:33": the first part, when it has no
		 *	breakpoint in front, is the value for every width - a class where it is not the default - and each
		 *	part after it with a breakpoint of Markup::BREAKPOINTS, that one is a class of its own whatever the
		 *	value is. A second part without a breakpoint, a breakpoint nobody knows, a value outside the options and
		 *	a breakpoint named twice fall away; where the first part has a breakpoint, the value for every width is
		 *	the default
		 *
		 *	@param		string		$raw
		 *	@param		array			$options
		 *	@param		string		$default
		 *	@param		string		$base					' name--'
		 *	@param		string		$attribute
		 *
		 *	@return 	array										[ the value for every width, the classes with a space in front of each ]
		 */
		private static function _responsive( string $raw, array $options, string $default, string $base, string $attribute ): array {

			$value = $default;
			$classes = '';
			$seen = [];

			foreach( preg_split( '/ +/', $raw, -1, PREG_SPLIT_NO_EMPTY ) ?: [] as $index => $part ) {

				$colon = strpos( $part, ':' );

				if( $colon === false ) {

					if( $index === 0 && in_array( $part, $options, true ) === true ) {

						$value = $part;

						if( $part !== $default )
							$classes .= $base. $attribute. '-'. $part;
					}

					continue;
				}

				$width = substr( $part, 0, $colon );
				$word = substr( $part, $colon + 1 );

				if( isset( Markup::BREAKPOINTS[$width] ) === false || isset( $seen[$width] ) === true || in_array( $word, $options, true ) === false || $word === '' )
					continue;

				$seen[$width] = true;
				$classes .= $base. $width. '-'. $attribute. '-'. $word;
			}

			return [ $value, $classes ];
		}

		/**
		 *	The looks of a component and the standard: what the schema names, and what the callbacks of
		 *	'/nino/components/looks' add to it, of [ 'name' => ..., 'looks' => [...], 'standard' => 'regular' ]: the list is
		 *	the schema's and then the callback's words, the standard one of them.
		 *	An answer that is not that shape - a list of words, a standard of the united list - is a notice
		 *	(E_USER_NOTICE, once for the name in a request), and the schema stands. Asked once for a name in a drawing.
		 *	An answer may carry 'labels', look => label: those of the words the list holds that are labels
		 *	(see _labels()) are taken, over the schema's; the rest falls away and the looks stay.
		 *	An answer may carry 'mods', a list of words of MODS: the additions the component has. A list that is no list of such words is a notice
		 *	(once for the name in a request) and the component has none; its looks stand. A schema has none.
		 *	An answer may carry 'grounds', look => word: the ground a look stands on. Those whose look is in the list and whose word is an
		 *	option of the attribute ground of the component, but not none, are taken; the rest falls away. A component without that attribute has none
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		array			&$run					(reference)
		 *	@param		string		$name
		 *	@param		array			$schema
		 *
		 *	@return 	array										[ the looks, the standard, the labels: look => label, the grounds: look => word, the mods: the words of MODS the component has ]
		 */
		private static function _looks( array &$appData, array &$run, string $name, array $schema ): array {

			if( isset( $run['looks'][$name] ) === true )
				return $run['looks'][$name];

			$answer = [ 'name' => $name, 'looks' => $schema['looks'], 'standard' => 'regular' ];
			$answer = \Nino\Callbacks::doCallbacks( $appData, self::LOOKS, $answer );

			$list = $answer['looks'] ?? null;
			$standard = $answer['standard'] ?? null;
			$right = is_array( $list ) === true && array_is_list( $list ) === true && is_string( $standard ) === true;

			if( $right === true )
				foreach( $list as $word )
					$right = $right && is_string( $word ) === true && strlen( $word ) <= self::NAME_LENGTH && preg_match( self::WORD, $word ) === 1;

			// What the schema names stays, first: a callback adds looks and chooses the standard, it takes none away
			if( $right === true ) {

				$list = array_values( array_unique( array_merge( $schema['looks'], $list ) ) );
				$right = in_array( $standard, $list, true ) === true;
			}

			if( $right === false ) {

				self::_notice( $appData, 'looks '. $name, 'Components: the looks a callback answered for "'. $name. '" are no list of words that holds regular with a standard in it; the schema\'s stand' );

				return $run['looks'][$name] = [ $schema['looks'], 'regular', $schema['labels'] ?? [], [], [] ];
			}

			$mods = self::_mods( $appData, $name, $answer['mods'] ?? [] );

			$labels = self::_labels( is_array( $answer['labels'] ?? null ) === true ? $answer['labels'] : [], $list ) + ( $schema['labels'] ?? [] );

			return $run['looks'][$name] = [ $list, $standard, $labels, self::_grounds( is_array( $answer['grounds'] ?? null ) === true ? $answer['grounds'] : [], $list, $schema ), $mods ];
		}

		/**
		 *	The additions a hook answers for a component: a list of words of MODS, each of them once. Anything else is a notice and no additions
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$name
		 *	@param		mixed			$given				The key 'mods' of the answer
		 *
		 *	@return 	array										The words, in the order of MODS
		 */
		private static function _mods( array &$appData, string $name, mixed $given ): array {

			$all = array_merge( ...array_values( self::MODS ) );
			$right = is_array( $given ) === true && array_is_list( $given ) === true;

			if( $right === true )
				foreach( $given as $word )
					$right = $right && is_string( $word ) === true && in_array( $word, $all, true ) === true;

			if( $right === false ) {

				self::_notice( $appData, 'mods '. $name, 'Components: the mods a callback answered for "'. $name. '" are no list of the words of Components::MODS; the component has none' );

				return [];
			}

			return array_values( array_filter( $all, static fn( string $word ): bool => in_array( $word, $given, true ) ) );
		}

		/**
		 *	The words of a mod of a call, once each
		 *
		 *	@param		string		$raw
		 *
		 *	@return 	array										The words in the order written
		 */
		private static function _modWords( string $raw ): array {

			return array_values( array_unique( preg_split( '/\s+/', $raw, -1, PREG_SPLIT_NO_EMPTY ) ?: [] ) );
		}

		/**
		 *	The axes of MODS in which the words of a call stand more than once
		 *
		 *	@param		array			$words				Words of a call
		 *
		 *	@return 	array										axis => the words of the call in it, in the order written
		 */
		private static function _modTwice( array $words ): array {

			$twice = [];

			foreach( self::MODS as $axis => $of ) {

				$in = array_values( array_filter( $words, static fn( string $word ): bool => in_array( $word, $of, true ) ) );

				if( count( $in ) > 1 )
					$twice[$axis] = $in;
			}

			return $twice;
		}

		/**
		 *	What is against the mod of a call, as the details of CODE_MOD: a word that is none of MODS, the words of an axis named twice
		 *	joined by a plus (an axis a word of which the component has not is told so, and not for the word too), and a word of
		 *	MODS the component does not have
		 *
		 *	@param		string		$raw
		 *	@param		array			$has					The words of MODS the component has
		 *
		 *	@return 	array
		 */
		private static function _modFindings( string $raw, array $has ): array {

			$words = self::_modWords( $raw );
			$all = array_merge( ...array_values( self::MODS ) );
			$twice = self::_modTwice( $words );
			$told = [];
			$found = [];

			foreach( $twice as $in ) {

				$found[] = implode( '+', $in );
				$told = array_merge( $told, $in );
			}

			foreach( $words as $word )
				if( in_array( $word, $all, true ) === false || ( in_array( $word, $told, true ) === false && in_array( $word, $has, true ) === false ) )
					$found[] = $word;

			return $found;
		}

		/**
		 *	The classes a call draws for its mod: the words of MODS that the component has, none of an axis the call names twice,
		 *	ordered by the axes of MODS and inside an axis by the words of MODS. The rest falls away without a word
		 *
		 *	@param		string		$raw
		 *	@param		array			$has					The words of MODS the component has
		 *
		 *	@return 	array
		 */
		private static function _modsDrawn( string $raw, array $has ): array {

			$words = self::_modWords( $raw );
			$twice = self::_modTwice( $words );
			$drawn = [];

			foreach( self::MODS as $axis => $of )
				if( isset( $twice[$axis] ) === false )
					foreach( $of as $word )
						if( in_array( $word, $words, true ) === true && in_array( $word, $has, true ) === true )
							$drawn[] = $word;

			return $drawn;
		}

		/**
		 *	The grounds of looks: of a map of look => word, those whose look is one of the words and whose word is an option of the
		 *	attribute ground of the component, a choice, but not none. The rest is left out; a component without that attribute has none
		 *
		 *	@param		array			$given
		 *	@param		array			$words				The looks
		 *	@param		array			$schema
		 *
		 *	@return 	array										look => word
		 */
		private static function _grounds( array $given, array $words, array $schema ): array {

			$declared = $schema['attributes']['ground'] ?? null;

			if( is_array( $declared ) === false || ( $declared['type'] ?? null ) !== 'choice' || is_array( $declared['options'] ?? null ) === false )
				return [];

			$grounds = [];

			foreach( $given as $look => $word ) {

				// A numeric look is an int as a key
				$look = (string) $look;

				if( in_array( $look, $words, true ) === true && is_string( $word ) === true && $word !== 'none' && in_array( $word, $declared['options'], true ) === true )
					$grounds[$look] = $word;
			}

			return $grounds;
		}

		/**
		 *	The labels of looks or options that are labels: of a map of word => text or locale => text, those whose word is
		 *	one of the words and whose text has nothing empty, no control character but the line break and the tab and no
		 *	more than LABEL_LENGTH bytes (each, for a locale map). The rest is left out
		 *
		 *	@param		array			$given
		 *	@param		array			$words
		 *
		 *	@return 	array										word => label
		 */
		private static function _labels( array $given, array $words ): array {

			$labels = [];

			foreach( $given as $word => $label ) {

				// A numeric word is an int as a key
				$word = (string) $word;

				if( in_array( $word, $words, true ) === false || self::_words( $label ) === false )
					continue;

				foreach( (array) $label as $text )
					if( strlen( (string) $text ) > self::LABEL_LENGTH )
						continue 2;

				$labels[$word] = $label;
			}

			return $labels;
		}

		/**
		 *	The looks of a component as render() sees them: the schema's and what the callbacks of
		 *	'/nino/components/looks' add, the standard, and the label of each that has one
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$name					A component
		 *
		 *	@return 	array										[ 'standard' => word, 'looks' => word => label (text or locale => text map) or null, 'grounds' => look => word, 'mods' => [ word, ... ] ], regular first;
		 *																'grounds' names the looks that stand on a ground and the word of it, 'mods' the words of MODS the component has, in the order of MODS; [ 'standard' => 'regular', 'looks' => [], 'grounds' => [], 'mods' => [] ] for a name that is no component
		 */
		public static function looks( array &$appData, string $name ): array {

			$schema = $appData[self::REGISTRY][$name] ?? null;

			if( is_array( $schema ) === false )
				return [ 'standard' => 'regular', 'looks' => [], 'grounds' => [], 'mods' => [] ];

			$run = [ 'looks' => [] ];
			[ $words, $standard, $labels, $grounds, $mods ] = self::_looks( $appData, $run, $name, $schema );
			$looks = [];

			foreach( $words as $word )
				$looks[$word] = $labels[$word] ?? null;

			return [ 'standard' => $standard, 'looks' => $looks, 'grounds' => $grounds, 'mods' => $mods ];
		}

		/**
		 *	The looks of the page, which a theme brings: the callbacks of '/nino/components/looks' are asked for the name page - [ 'name' => 'page', 'looks' => [],
		 *	'standard' => 'regular' ] - and answer as they do for a component: the words of the looks, the standard, 'labels' (look => text or locale => text map)
		 *	and 'grounds' (look => a word of the grounds but none), and for the page 'hidden', the words of the looks a tool does not offer where it offers a choice -
		 *	a page that names one has it all the same. regular is the look of the page itself, the one that has no class: it is no word of the list, it is
		 *	always there, and it is the standard where nothing says another. An answer that is not that shape is a notice (once for the name in a request)
		 *	and the page has no looks; so has a site that no callback answers for - without a theme, nothing is written to the page
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	array										[ 'standard' => word, 'looks' => word => label (text or locale => text map) or null, 'grounds' => look => word, 'hidden' => [ word, ... ] ];
		 *																[ 'standard' => 'regular', 'looks' => [], 'grounds' => [], 'hidden' => [] ] where the page has no looks
		 */
		public static function pageLooks( array &$appData ): array {

			$none = [ 'standard' => 'regular', 'looks' => [], 'grounds' => [], 'hidden' => [] ];
			$answer = [ 'name' => 'page', 'looks' => [], 'standard' => 'regular' ];
			$answer = \Nino\Callbacks::doCallbacks( $appData, self::LOOKS, $answer );

			$list = $answer['looks'] ?? null;
			$standard = $answer['standard'] ?? null;
			$right = is_array( $list ) === true && array_is_list( $list ) === true && is_string( $standard ) === true;

			if( $right === true )
				foreach( $list as $word )
					$right = $right && is_string( $word ) === true && $word !== 'regular' && strlen( $word ) <= self::NAME_LENGTH && preg_match( self::NAME, $word ) === 1;

			$list = $right === true ? array_values( array_unique( $list ) ) : [];

			if( $right === true && $list !== [] && ( $standard === 'regular' || in_array( $standard, $list, true ) === true ) )
				return self::_pageAnswer( $answer, $list, $standard );

			if( $right === false || $list !== [] )
				self::_notice( $appData, 'looks page', 'Components: the looks a callback answered for "page" are no list of words with a standard of them or regular; the page has none' );

			return $none;
		}

		/**
		 *	The answer of pageLooks() for a list of looks that is right: the labels, grounds and hidden looks of the callback, as far as they name a look of the list
		 *
		 *	@param		array			$answer
		 *	@param		array			$list					The looks
		 *	@param		string		$standard
		 *
		 *	@return 	array
		 */
		private static function _pageAnswer( array $answer, array $list, string $standard ): array {

			$labels = self::_labels( is_array( $answer['labels'] ?? null ) === true ? $answer['labels'] : [], $list );
			$looks = [];

			foreach( $list as $word )
				$looks[$word] = $labels[$word] ?? null;

			$grounds = [];

			foreach( is_array( $answer['grounds'] ?? null ) === true ? $answer['grounds'] : [] as $look => $word )
				if( in_array( (string) $look, $list, true ) === true && is_string( $word ) === true && $word !== 'none' && in_array( $word, self::GROUNDS, true ) === true )
					$grounds[(string) $look] = $word;

			$hidden = [];

			foreach( is_array( $answer['hidden'] ?? null ) === true ? $answer['hidden'] : [] as $word )
				if( is_string( $word ) === true && in_array( $word, $list, true ) === true )
					$hidden[] = $word;

			return [ 'standard' => $standard, 'looks' => $looks, 'grounds' => $grounds, 'hidden' => array_values( array_unique( $hidden ) ) ];
		}

		/**
		 *	The page of this request names its look: [page look="<look>"] says it here. The first call of a request stands, as the document has one class for it
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$look					A slug of lower case words joined by hyphens, at most NAME_LENGTH characters
		 *
		 *	@return 	bool										Whether the look is the page's choice: false for a word that is no slug, and for a page that has chosen already
		 */
		public static function pageChoose( array &$appData, string $look ): bool {

			if( strlen( $look ) > self::NAME_LENGTH || preg_match( self::NAME, $look ) !== 1 || isset( $appData[self::PAGE_REGISTER]['look'] ) === true )
				return false;

			$appData[self::PAGE_REGISTER]['look'] = $look;

			return true;
		}

		/**
		 *	The page of this request has drawn the scaffold of its document (html-header): its <html> is one of the site, and carries the look of the page
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *
		 *	@return 	void
		 */
		public static function pageDrawn( array &$appData ): void {
			$appData[self::PAGE_REGISTER]['scaffold'] = true;
		}

		/**
		 *	The classes the document of the page carries for its look, and what said of it in this request: the one to put on the <html> - page--look-<look> - and the
		 *	one on the <body> - page--ground-<word> - for a look that stands on a ground (on the <html> the rule of :root in Nino.css is stronger than the grounds;
		 *	measured). Only a page that drew the scaffold or called [page] has them: the workbench, the portal, a mail and a page that is no page of the site have
		 *	none. The look is the one that the preview of a tool forces ($forced, a look of pageLooks() or regular), else the one the page named, if
		 *	pageLooks() knows it - hidden or not - and else the standard. regular is no class. Nothing but a word of pageLooks() is ever written as a class
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$forced				'' for none
		 *
		 *	@return 	array										[ 'html' => class or '', 'body' => class or '' ]
		 */
		public static function pageClasses( array &$appData, string $forced = '' ): array {

			$said = $appData[self::PAGE_REGISTER] ?? [];
			$classes = [ 'html' => '', 'body' => '' ];

			if( ( $said['scaffold'] ?? false ) !== true && is_string( $said['look'] ?? null ) === false )
				return $classes;

			$known = self::pageLooks( $appData );
			$look = $known['standard'];

			// The page chooses, and the preview of a tool, which asks for a look that the page does not have, is stronger
			foreach( [ $said['look'] ?? '', $forced ] as $asked )
				if( is_string( $asked ) === true && $asked !== '' && ( $asked === 'regular' || array_key_exists( $asked, $known['looks'] ) === true ) )
					$look = $asked;

			if( $look === 'regular' )
				return $classes;

			return [ 'html' => 'page--look-'. $look, 'body' => isset( $known['grounds'][$look] ) === true ? 'page--ground-'. $known['grounds'][$look] : '' ];
		}

		/**
		 *	Whether a text is one: a string or a locale => string map, nothing empty in it, no control character
		 *	but a line break and a tab
		 *
		 *	@param		mixed			$words
		 *
		 *	@return 	bool
		 */
		private static function _words( mixed $words ): bool {

			if( \Nino\Features::localizedValid( $words ) === false )
				return false;

			foreach( (array) $words as $text )
				if( self::_plain( (string) $text ) === false )
					return false;

			return true;
		}

		/**
		 *	Whether a string holds no control character but the line break and the tab: a null byte is none
		 *	of what a schema says
		 *
		 *	@param		string		$text
		 *
		 *	@return 	bool
		 */
		private static function _plain( string $text ): bool {
			return preg_match( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $text ) !== 1;
		}

		/**
		 *	The name of the class of an object as a message may say it: an anonymous class has a null byte and a path in its name
		 *
		 *	@param		object		$object
		 *
		 *	@return 	string
		 */
		private static function _class( object $object ): string {
			return self::_shown( explode( "\0", get_class( $object ) )[0] );
		}

		/**
		 *	What a message may say of a name it was given: the first characters of it, nothing it cannot print
		 *
		 *	@param		string		$name
		 *
		 *	@return 	string
		 */
		private static function _shown( string $name ): string {
			return (string) preg_replace( '/[^\x20-\x7E]/', '?', substr( $name, 0, self::NAME_LENGTH ) ). ( strlen( $name ) > self::NAME_LENGTH ? '...' : '' );
		}

		/**
		 *	A list of places, as 'in' and 'offers' say them
		 *
		 *	@param		mixed			$places
		 *
		 *	@return 	array|string						The list, or what is wrong with it
		 */
		private static function _places( mixed $places ): array|string {

			if( is_array( $places ) === false || array_is_list( $places ) === false )
				return 'must be a list of places';

			foreach( $places as $place )
				if( is_string( $place ) === false || strlen( $place ) > self::NAME_LENGTH || preg_match( self::NAME, $place ) !== 1 )
					return 'lists places, slugs of lower case letters, digits and hyphens';

			if( count( array_unique( $places ) ) !== count( $places ) )
				return 'names a place twice';

			return $places;
		}

		/**
		 *	The template of a component: markup, or the name of a *.tpl file in the directory of a feature, read
		 *
		 *	@param		string		$what
		 *	@param		mixed			$template
		 *	@param		string|null	$directory
		 *
		 *	@return 	array|string						[ the markup ], or what is wrong with it
		 */
		private static function _template( string $what, mixed $template, ?string $directory ): array|string {

			if( is_string( $template ) === false )
				return $what. ': "template" must be a string: markup, or the name of a .tpl file';

			// A template that ends in .tpl and holds no tag is the name of a file
			if( str_ends_with( $template, '.tpl' ) === true && str_contains( $template, '<' ) === false && str_contains( $template, '[[' ) === false ) {

				if( preg_match( '#^[A-Za-z0-9][A-Za-z0-9_-]*(?:/[A-Za-z0-9][A-Za-z0-9_-]*)*\.tpl$#D', $template ) !== 1 )
					return $what. ': "template" names a file that is no file of the directory: a path of letters, digits, hyphens and underscores, ending in .tpl';

				if( $directory === null )
					return $what. ': "template" names a file, and there is no directory to read it from';

				$base = realpath( $directory );
				$file = $base === false ? false : realpath( $base. '/'. $template );

				if( $base === false || $file === false || str_starts_with( $file, $base. '/' ) === false || is_file( $file ) === false )
					return $what. ': "template" names the file "'. $template. '", which is not there';

				if( filesize( $file ) > self::TEMPLATE_LENGTH )
					return $what. ': "template" is the file "'. $template. '", which is longer than '. self::TEMPLATE_LENGTH. ' bytes';

				$template = (string) file_get_contents( $file );
			}

			if( strlen( $template ) > self::TEMPLATE_LENGTH )
				return $what. ': "template" is longer than '. self::TEMPLATE_LENGTH. ' bytes';

			if( str_contains( $template, "\0" ) === true )
				return $what. ': "template" holds a null byte';

			return [ $template ];
		}

		/**
		 *	One attribute's schema, checked and complete
		 *
		 *	@param		string		$what					How the message names the component
		 *	@param		string		$attribute
		 *	@param		mixed			$declared
		 *	@param		string|null	$directory		The feature's directory, see validate()
		 *
		 *	@return 	array|string						The clean schema, or what is wrong with it
		 */
		private static function _attributeSchema( string $what, string $attribute, mixed $declared, ?string $directory ): array|string {

			$where = $what. ', attribute "'. $attribute. '": ';

			if( is_array( $declared ) === false )
				return $where. 'must be an array';

			foreach( array_keys( $declared ) as $key )
				if( is_string( $key ) === false || in_array( $key, self::ATTRIBUTE_KEYS, true ) === false )
					return $where. '"'. self::_shown( (string) $key ). '" is no key of an attribute - there are '. implode( ', ', self::ATTRIBUTE_KEYS );

			$type = $declared['type'] ?? '';

			if( is_string( $type ) === false || in_array( $type, self::TYPES, true ) === false )
				return $where. 'has an unknown type - there are '. implode( ', ', self::TYPES );

			foreach( [ 'label', 'hint' ] as $words )
				if( isset( $declared[$words] ) === true && $declared[$words] !== '' && self::_words( $declared[$words] ) === false )
					return $where. '"'. $words. '" must be a string or a locale => string map';

			if( array_key_exists( 'default', $declared ) === false )
				return $where. 'has no "default" - every attribute needs one';

			$clean = [ 'type' => $type, 'label' => $declared['label'] ?? $attribute, 'hint' => $declared['hint'] ?? '' ];

			if( isset( $declared['input'] ) === true ) {

				$inputs = self::INPUTS[$type] ?? [];

				if( $inputs === [] )
					return $where. 'the type "'. $type. '" has no "input" - it is for a choice and a bool';

				if( in_array( $declared['input'], $inputs, true ) === false )
					return $where. '"input" of a '. $type. ' must be one of '. implode( ', ', $inputs );

				$clean['input'] = $declared['input'];
			}

			// A class is for a choice and a bool, which are the only ones that make one
			$class = $declared['class'] ?? ( $type === 'choice' || $type === 'bool' );

			if( is_bool( $class ) === false )
				return $where. '"class" must be true or false';

			if( $class === true && $type !== 'choice' && $type !== 'bool' )
				return $where. 'only a choice and a bool can be a class';

			$clean['class'] = $class;

			if( isset( $declared['responsive'] ) === true ) {

				if( is_bool( $declared['responsive'] ) === false )
					return $where. '"responsive" must be true or false';

				if( $declared['responsive'] === true && ( $type !== 'choice' || $class === false ) )
					return $where. 'only a choice that is a class can be responsive';
			}

			if( $type === 'choice' )
				$clean['responsive'] = ( $declared['responsive'] ?? false ) === true;

			foreach( [ 'options', 'labels', 'min', 'max' ] as $key )
				if( isset( $declared[$key] ) === true && $type !== ( $key === 'min' || $key === 'max' ? 'int' : 'choice' ) )
					return $where. '"'. $key. '" is for '. ( $key === 'min' || $key === 'max' ? 'an int' : 'a choice' );

			if( isset( $declared['labels'] ) === true && is_array( $declared['labels'] ) === false )
				return $where. '"labels" must be a map of option => label';

			$default = $declared['default'];

			if( $type === 'choice' ) {

				$options = $declared['options'] ?? null;

				// The other form of 'options': the name of a static method that answers them, asked when the first
				// drawing or the first tool needs them. Not here: a manifest is read for features that are off
				if( is_string( $options ) === true ) {

					$why = self::_method( $options, $directory );

					if( $why !== null )
						return $where. $why;

					if( ( $clean['input'] ?? '' ) === 'icons' )
						return $where. '"input" icons is for an alignment, which a list that is asked for later cannot be checked to be';

					if( is_string( $default ) === false || self::_plain( $default ) === false )
						return $where. 'the default of a choice whose options are a method must be a string';

					$clean['options'] = $options;
					$clean['default'] = $default;

					return $clean;
				}

				if( is_array( $options ) === false || $options === [] || array_is_list( $options ) === false )
					return $where. 'a choice needs "options", a list of values or the name of a static method';

				$clean['options'] = [];

				foreach( $options as $option ) {

					if( ( is_string( $option ) === false && is_int( $option ) === false ) || self::_plain( (string) $option ) === false )
						return $where. '"options" is a list of strings';

					// What is written as a class is a word, which nothing an editor writes can add to
					if( $class === true && (string) $option !== '' && preg_match( self::WORD, (string) $option ) !== 1 )
						return $where. 'the options of a class are words of lower case letters, digits and hyphens, and "'. self::_shown( (string) $option ). '" is none';

					$clean['options'][] = (string) $option;
				}

				if( count( array_unique( $clean['options'] ) ) !== count( $clean['options'] ) )
					return $where. '"options" names a value twice';

				// The label of an option that is one and is a label; the rest falls away and the option stays
				$labels = self::_labels( (array) ( $declared['labels'] ?? [] ), $clean['options'] );

				if( $labels !== [] )
					$clean['labels'] = $labels;

				if( ( $clean['input'] ?? '' ) === 'icons' ) {

					$words = array_diff( $clean['options'], [ '' ] );

					if( in_array( '', $clean['options'], true ) === false || $words === [] || array_filter( self::ALIGNMENTS, static fn( array $set ): bool => array_diff( $words, $set ) === [] ) === [] )
						return $where. '"input" icons is for an alignment: the options are "" and words of '. implode( ' or ', array_map( static fn( array $set ): string => implode( '|', $set ), self::ALIGNMENTS ) );
				}

				if( ( is_string( $default ) === false && is_int( $default ) === false ) || in_array( (string) $default, $clean['options'], true ) === false )
					return $where. 'the default is not one of the options';

				$clean['default'] = (string) $default;

				return $clean;
			}

			if( $type === 'int' ) {

				foreach( [ 'min', 'max' ] as $bound )
					if( isset( $declared[$bound] ) === true ) {

						if( is_int( $declared[$bound] ) === false )
							return $where. '"'. $bound. '" must be an int';

						$clean[$bound] = $declared[$bound];
					}

				if( isset( $clean['min'], $clean['max'] ) === true && $clean['min'] > $clean['max'] )
					return $where. '"min" is above "max"';

				if( is_int( $default ) === false || $default < ( $clean['min'] ?? PHP_INT_MIN ) || $default > ( $clean['max'] ?? PHP_INT_MAX ) )
					return $where. 'the default must be an int within its bounds';

				$clean['default'] = $default;

				return $clean;
			}

			if( $type === 'bool' ) {

				if( is_bool( $default ) === false )
					return $where. 'the default must be true or false';

				$clean['default'] = $default;

				return $clean;
			}

			if( is_string( $default ) === false || self::_plain( $default ) === false )
				return $where. 'the default must be a string';

			if( $type === 'id' && $default !== '' && ( strlen( $default ) > self::ID_LENGTH || preg_match( self::ID, $default ) !== 1 ) )
				return $where. 'the default of an id is empty or a word of lower case letters, digits and hyphens';

			$clean['default'] = $default;

			return $clean;
		}

		/**
		 *	Whether the 'options' of an attribute name a method it can be asked: the form '\Namespace\Class::method',
		 *	and then - for a feature's manifest ($directory) - on paper alone: the class is the feature's own,
		 *	\Nino\Modules\<Directory> or below it, and its file stands where the autoloader looks for it, below the
		 *	directory; nothing is loaded. Otherwise a class the autoloader serves and a public static method of it
		 *
		 *	@param		string		$method
		 *	@param		string|null	$directory		The feature's directory, null for the full check
		 *
		 *	@return 	string|null							What is wrong with it, null where it will do
		 */
		private static function _method( string $method, ?string $directory = null ): ?string {

			if( preg_match( '/^\\\\?[A-Za-z_]\w*(?:\\\\[A-Za-z_]\w*)*::[A-Za-z_]\w*$/D', $method ) !== 1 )
				return '"options" is a list of values or the name of a static method, written \\Namespace\\Class::method - "'. self::_shown( $method ). '" is none';

			[ $class, $name ] = explode( '::', $method );
			$class = ltrim( $class, '\\' );

			if( $directory !== null ) {

				$module = 'Nino\\Modules\\'. basename( rtrim( $directory, '/' ) );

				if( $class !== $module && str_starts_with( $class, $module. '\\' ) === false )
					return '"options" names a static method of the feature\'s own class, \\'. $module. ' or below it: "'. $method. '" is not';

				// The autoloader's layout: the module's file is <Directory>/<Directory>.php, a class
				// below it <Directory>/<Segments>/<Class>/<Class>.php
				$below = $class === $module ? [] : explode( '\\', substr( $class, strlen( $module ) + 1 ) );
				$file = rtrim( $directory, '/' ). ( $below === [] ? '' : '/'. implode( '/', $below ) ). '/'. basename( str_replace( '\\', '/', $class ) ). '.php';

				return is_file( $file ) === true ? null : '"options" names a class whose file is not in the feature: "'. $method. '"';
			}

			if( class_exists( $class ) === false )
				return '"options" names a method of a class that cannot be loaded: "'. $method. '"';

			// Not is_callable(): asked from here, it would say yes to a private method of this class
			$reflected = method_exists( $class, $name ) === true ? new \ReflectionMethod( $class, $name ) : null;

			if( $reflected === null || $reflected->isPublic() === false || $reflected->isStatic() === false )
				return '"options" names a method that is no public static method: "'. $method. '"';

			return null;
		}

		/**
		 *	An attribute whose 'options' name a method, with the list in the place of the name: 'options' the values
		 *	and 'optionLabels' value => label. Asked once for each component and attribute in a request. An answer
		 *	nothing can be read from is a warning, once, and the attribute a 'string' for the rest of the request:
		 *	what a call says passes through, a tool draws a text field - without 'input', a list and a class. An
		 *	empty answer is a list: a project with nothing to choose from yet
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$name					The component's name
		 *	@param		string		$attribute
		 *	@param		array			$declared			The attribute's clean schema
		 *
		 *	@return 	array										The attribute's schema
		 */
		private static function _resolve( array &$appData, string $name, string $attribute, array $declared ): array {

			if( is_string( $declared['options'] ?? null ) === false )
				return $declared;

			$method = $declared['options'];
			$at = $name. '/'. $attribute;

			if( ( $appData[self::OPTIONS][$at]['method'] ?? null ) !== $method ) {

				// Entered before it is asked: a method that asks for the register itself finds this attribute a string
				$appData[self::OPTIONS][$at] = [ 'method' => $method, 'answer' => null ];

				$answer = self::_ask( $appData, $method, $attribute, $declared['class'] === true );

				if( is_string( $answer ) === true )
					trigger_error( 'Components: component "'. $name. '", attribute "'. $attribute. '": '. $answer. ' - treated as a string', E_USER_WARNING );
				else
					$appData[self::OPTIONS][$at]['answer'] = $answer;
			}

			$answer = $appData[self::OPTIONS][$at]['answer'];

			if( is_array( $answer ) === false ) {

				$declared['type'] = 'string';
				$declared['class'] = false;
				unset( $declared['options'], $declared['input'], $declared['responsive'] );

				return $declared;
			}

			$declared['options'] = array_map( 'strval', array_keys( $answer ) );
			$declared['optionLabels'] = $answer;

			return $declared;
		}

		/**
		 *	Ask the method of an attribute for its options and read the answer
		 *
		 *	@param		array 		&$appData			(reference) Array with current app data
		 *	@param		string		$method				'\Namespace\Class::method'
		 *	@param		string		$attribute
		 *	@param		bool			$class				The values are written as a class: they are words
		 *
		 *	@return 	array|string						value => label, or what is wrong with the answer
		 */
		private static function _ask( array &$appData, string $method, string $attribute, bool $class ): array|string {

			try {

				$why = self::_method( $method );

				if( $why !== null )
					return $why;

				$answer = call_user_func_array( $method, [ &$appData, $attribute ] );
			}
			// The method is code of a feature: what ends a request ends this one, it is no answer of the method
			catch( \Nino\Failure $failure ) {
				throw $failure;
			}
			catch( \Throwable $thrown ) {
				return $method. '() threw '. self::_class( $thrown ). ': '. self::_shown( $thrown->getMessage() );
			}

			if( is_array( $answer ) === false )
				return $method. '() did not answer an array of value => label';

			$list = [];

			foreach( $answer as $value => $label ) {

				$value = (string) $value;

				if( \Nino\Features::localizedValid( $label ) === false )
					return $method. '() answers no string or locale => string map as the label of "'. self::_shown( $value ). '"';

				if( $class === true && $value !== '' && preg_match( self::WORD, $value ) !== 1 )
					return $method. '() answers "'. self::_shown( $value ). '", which is no word of a class';

				$list[$value] = $label;
			}

			return $list;
		}
	}

}
