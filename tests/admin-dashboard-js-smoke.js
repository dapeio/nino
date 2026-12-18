/**
 *	Nino										A compact filesystembased php framework
 *	admin-dashboard-js-smoke.js	DOM-light checks for the Dashboard panel's script
 *													(_admin/Nino/Modules/Dashboard/assets/admin.js) and the
 *													notice component it draws with (Nino.adminUi.notice()).
 *
 *													A notice is what the workbench says needs attention -
 *													mail that fails, texts without a translation - so what
 *													matters here is that it is said at all, above the
 *													numbers, in the interface language, with its blanks
 *													filled in order, and that nothing the server sent can
 *													become markup.
 *
 *													The areas a feature registers stand above the notices
 *													(Nino.admin.dashboard.head): the pins at the end of the
 *													file hold what draws them, in which order, and what
 *													leaves them out.
 *
 *													The panel has views, tabs in the head of the pane where
 *													there is more than one (Nino.admin.dashboard.views): the
 *													pins of pinViews() hold which tabs there are, the address
 *													each writes, what a session remembers, and that a view
 *													that fails leaves a sentence.
 *
 *	Usage: node tests/admin-dashboard-js-smoke.js
 */

'use strict';

const vm 		= require('vm');
const { check, done, fills, load, documentOf, findAll, element, shellRouter, fire, source } = require( './harness.js' );

// The links the panel draws are written by the router's own codec
const codec = shellRouter();

/** The rows of the card of what is to do that are a notice of the answer, in their order */
function notices() {
	return findAll( mount, function( el ) { return el.dataset !== undefined && el.dataset.kind === 'notice' } );
}

function links( notice ) {
	return findAll( notice, function( el ) { return el.tagName === 'A' } );
}

/** The sentence of a row of a notice: the paragraph under its title */
function ownText( notice ) {
	return findAll( notice, function( el ) { return el.classList.contains( 'admin-dashboard-todo-text' ) } )[0].textContent;
}

/** The short title of a row of a notice, null where it has none */
function titleOf( notice ) {
	const found = findAll( notice, function( el ) { return el.classList.contains( 'admin-dashboard-todo-title' ) } )[0];
	return found === undefined ? null : found.textContent;
}


// --- the words -------------------------------------------------------------

const moduleEn = fills('_admin/Nino/Modules/Dashboard/text/en_US.php');
const moduleDe = fills('_admin/Nino/Modules/Dashboard/text/de_DE.php');

const askedKeys = [];

function text( key ) {
	return moduleEn[key] || '';
}


// --- the sandbox -----------------------------------------------------------

const mount = element('div');
mount.id = 'admin-dashboard-content';
const wrap = element('div');
wrap.id = 'dashboard-list';
mount.appendChild( wrap );

const requests = [];
const bar = { hash : '', sets : 0, goes : 0 };
const stored = {};
const storage = {
	getItem : function( key ) { return Object.prototype.hasOwnProperty.call( stored, key ) ? stored[key] : null },
	setItem : function( key, value ) { stored[key] = String( value ) },
};

const Nino = {
	admin : { router : codec.stub( {
		exists : codec.router.exists,
		// The address bar: what the panel writes is what it reads back
		current : function() { return codec.read( bar.hash ) },
		set : function( screen, parts ) { bar.hash = codec.check( screen, parts ); bar.sets++ },
		go : function( screen, parts ) { bar.hash = codec.check( screen, parts ); bar.goes++ },
	} ) },
	events : { bindCallback : function() {} },
	http : { sendRequest : function( uri, method, callback, data ) {
		requests.push( { action : data.action, callback : callback } );
	} },
	content : { getText : function( key ) { askedKeys.push( key ); return text( key ) } },
};
// What the script says to the console: the areas it leaves out are named there
const warned = [];
const sandbox = {
	console : { warn : function( text ) { warned.push( String( text ) ) }, log : console.log, error : console.error },
	document : Object.assign( documentOf( wrap ), {
		createTextNode : function( value ) { return { nodeType : 3, textContent : String( value ), children : [] } },
	} ),
	Nino : Nino,
};
sandbox.document.documentElement = { lang : 'de' };
sandbox.window = { Nino : Nino, sessionStorage : storage };

const context = vm.createContext( sandbox );
load( '_admin/assets/Nino.admin.js', context );
load( '_admin/Nino/Modules/Dashboard/assets/admin.js', context );

const panel = Nino.admin.dashboard;

function show( body ) {
	panel.init();
	requests[requests.length - 1].callback( { status : 200, responseJSON : body } );
}

console.log('Admin Dashboard');

const mailText = 'Mail delivery has been failing since %s (%s failed attempts).';
moduleEn['/_admin/dashboard/notice/mail'] = mailText;
// A string of a row that starts like a fill key: if the script resolved it, it would not come out as it went in
const slashed = '/posts/x';
moduleEn[slashed] = 'resolved by mistake';

// --- the component ---------------------------------------------------------

const plain = Nino.adminUi.notice( 'Something needs you' );
check( 'a notice is a status paragraph of the design system, its text set as text', plain.tagName === 'P' && plain.className === 'nino-admin-notice'
	&& plain.attributes.role === 'status' && plain.textContent === 'Something needs you' );
check( '...with no link where none was given', plain.children.length === 0 );

const markup = Nino.adminUi.notice( '<img src=x onerror=alert(1)>' );
check( '...and markup in it stays text', markup.textContent === '<img src=x onerror=alert(1)>' && markup.children.length === 0 );

const linked = Nino.adminUi.notice( 'Open the panel', { href : '#text', label : 'Open' } );
check( 'a link to a panel of the workbench is an anchor with its label', links( linked ).length === 1 && links( linked )[0].href === '#text' && links( linked )[0].textContent === 'Open' );
check( '...an address in it too: a tab, a word and a key', links( Nino.adminUi.notice( 'x', { href : '#elements/elements/news', label : 'Open' } ) ).length === 1 && links( Nino.adminUi.notice( 'x', { href : '#elements/types/@new', label : 'Open' } ) ).length === 1 && links( Nino.adminUi.notice( 'x', { href : '#text/keys/%2Fa%2Fb', label : 'Open' } ) ).length === 1 );

[ 'javascript:alert(1)', 'https://example.org/', '//example.org/', '#', '#Text', '#a b', '', '#"onclick="x', '#elements//x', '#elements/%zz', '#elements/<x>', '#elements/@New' ].forEach( function( href ) {
	check( 'no link for the target '+ JSON.stringify( href ), links( Nino.adminUi.notice( 'x', { href : href, label : 'Open' } ) ).length === 0 );
} );
check( '...nor for a link that is no object', links( Nino.adminUi.notice( 'x', null ) ).length === 0 && links( Nino.adminUi.notice( 'x', '#text' ) ).length === 0 );

// --- the panel -------------------------------------------------------------

show( { tiles : [ { panel : 'users', value : '3', label : 'Users', kind : 'stock' } ],
	notices : [
		{ text : '/_admin/dashboard/notice/mail', values : [ '2024-05-03 10:15', '3' ], link : '' },
		{ text : 'A text the server wrote itself, 100%', values : [], link : '#text' },
	] } );

const drawn = notices();
check( 'every notice of the answer is drawn', drawn.length === 2 );
check( 'the fill key is resolved and the blanks are filled in order', ownText( drawn[0] ) === 'Mail delivery has been failing since 2024-05-03 10:15 (3 failed attempts).' );
check( '...a notice with no link has none', links( drawn[0] ).length === 0 );
check( '...a text that is no key is shown as it is', ownText( drawn[1] ).startsWith( 'A text the server wrote itself, 100%' ) );
check( '...and a link is drawn for a #panel, labelled with the dashboard\'s own word', links( drawn[1] ).length === 1 && links( drawn[1] )[0].href === '#text'
	&& links( drawn[1] )[0].textContent === text('/_admin/dashboard/notice/open') && text('/_admin/dashboard/notice/open').trim() !== '' );
check( 'the notices are rows of one card, what is to do, and the stock is another card after it', wrap.children[0].id === 'admin-dashboard-todo' && wrap.children[0].classList.contains( 'nino-admin-card' )
	&& drawn[0].parentNode.parentNode === wrap.children[0] && drawn[1].parentNode === drawn[0].parentNode && wrap.children[1].id === 'admin-dashboard-stock' );
check( '...a notice is a row with its short title and its whole sentence under it, in the interface language', titleOf( drawn[0] ) === text('/_admin/dashboard/notice/title/mail') && titleOf( drawn[0] ) !== ''
	&& drawn[0].children[0].classList.contains( 'admin-dashboard-todo-title' ) && drawn[0].children[1].classList.contains( 'admin-dashboard-todo-text' ) );
check( '...a text the server wrote itself has no title, only its sentence', titleOf( drawn[1] ) === null && drawn[1].children[0].classList.contains( 'admin-dashboard-todo-text' ) );

// The values are what a person or a file produced
show( { tiles : [], notices : [ { text : '/_admin/dashboard/notice/mail', values : [ '<b>x</b>', '$&' ], link : '' } ] } );
check( 'a value containing markup or a replacement pattern stays text, as it stands', ownText( notices()[0] ) === 'Mail delivery has been failing since <b>x</b> ($& failed attempts).' );

show( { tiles : [], notices : [ { text : '/_admin/dashboard/notice/mail', values : [ 7 ], link : 3 } ] } );
check( 'a number is filled in as its text, a missing value leaves the blank, and a link that is no string is none', ownText( notices()[0] ) === 'Mail delivery has been failing since 7 (%s failed attempts).'
	&& links( notices()[0] ).length === 0 );

// What the Legal module tells: the placeholder, the title of a section a person wrote, the language
const unknownWords = text('/_admin/dashboard/notice/legal-unknown');
show( { tiles : [], notices : [
	{ text : '/_admin/dashboard/notice/legal-unknown', values : [ '#/project/company/contact/email#', 'Hosting <i>$&</i>', 'de_DE' ], link : '#elements/elements/privacy/hosting' },
	{ text : '/_admin/dashboard/notice/legal-more', values : [ '3' ], link : '' },
] } );
check( 'a notice of the legal texts fills its three values in as text, whatever a section is called', unknownWords.split('%s').length === 4 && notices().length === 2
	&& ownText( notices()[0] ).indexOf( unknownWords.split('%s')[0]+ '#/project/company/contact/email#' ) === 0 && ownText( notices()[0] ).indexOf( 'Hosting <i>$&</i>' ) !== -1 && ownText( notices()[0] ).indexOf( '(de_DE)' ) !== -1 );
check( '...with a link into the section it is about', links( notices()[0] ).length === 1 && links( notices()[0] )[0].href === '#elements/elements/privacy/hosting' );
check( '...and the line that counts the rest has no link and its number in it', links( notices()[1] ).length === 0 && ownText( notices()[1] ) === text('/_admin/dashboard/notice/legal-more').replace( '%s', '3' ) && text('/_admin/dashboard/notice/legal-more').indexOf( '%s' ) !== -1 );

show( { tiles : [ { panel : 'users', value : '3', label : 'Users', kind : 'stock' } ] } );
check( 'an answer without notices draws none, and the card of what is to do all the same', notices().length === 0 && wrap.children[0].id === 'admin-dashboard-todo' );

show( { tiles : [], notices : [] } );
check( '...an empty list the same', notices().length === 0 );

show( { tiles : [], notices : 'broken' } );
check( '...and a notices that is no list is ignored rather than thrown at', notices().length === 0 );

// --- the activity: a date is written in the one form of the workbench ----------------

show( { tiles : [], notices : [], lastBackup : '2024-05-03' } );
check( 'the last backup is no tile of Operations: the state row says it, an answer that still carries it draws no card for it', findAll( wrap, el => el.classList.contains('nino-admin-tile--backups') || el.id === 'admin-dashboard-stock' ).length === 0 );

show( { tiles : [], notices : [], recentActivity : [ '2024-05-03 10:15  admin@example.com  Upload Image /logo', 'a line that is no line of the log' ] } );
const activity = findAll( wrap, el => el.id === 'admin-dashboard-activity' )[0];
check( 'a line of the activity is the time in the form of the workbench, the account and the sentence as it is stored', activity.children[0].textContent === Nino.adminUi.dateText('2024-05-03 10:15')+ ' · admin@example.com · Upload Image /logo'
	&& activity.children[1].textContent === 'a line that is no line of the log' );

const all = findAll( wrap, el => el.classList.contains('admin-dashboard-more') )[0];
check( '"Show all" is a link to the Log with the class of a link-button - the target the guide gives a quiet action in a text - and no arrow of characters in it', all !== undefined && all.tagName === 'A' && all.href === '#logs' && all.classList.contains('nino-admin-linkbutton')
	&& all.textContent === text('/_admin/dashboard/label/all') && /[\u2190-\u21ff]/.test( all.textContent ) === false );
check( '...and stands after the list it belongs to', activity.parentNode.children[activity.parentNode.children.indexOf( activity ) + 1] === all );

pinHeadAreas();
pinTile();
pinViews();
pinState();
pinOperations();

check( 'every address the panel drew - a tile, a type, the log - is written by the router and read back by it as the same screen', codec.written.length > 2 && codec.mismatches.length === 0 );

done();


// --- the head --------------------------------------------------------------

/** The element an area draws: a card with its data as text */
function area( name ) {
	return function( data ) {
		const card = element('div');
		card.id = 'area-'+ name;
		card.textContent = String( ( data || {} ).text );
		return card;
	};
}

/** An area is registered by name and drawn from the answer's head, above the notices; the kernel draws none of its own */
function pinHeadAreas() {

	show( { tiles : [], notices : [ { text : '/_admin/dashboard/notice/mail', values : [ 'x', '1' ], link : '' } ] } );
	check( 'with no area registered the dashboard opens on its card of what is to do', wrap.children[0].id === 'admin-dashboard-todo' && wrap.children.length === 1 );

	show( { tiles : [], notices : [], head : { first : { text : 'no one asked' } } } );
	check( '...and a head in the answer that no script registered is not drawn', wrap.children.length === 1 && wrap.children[0].id === 'admin-dashboard-todo' );

	panel.head.add( 'first', area( 'first' ) );
	panel.head.add( 'second', area( 'second' ) );
	const answer = { tiles : [], notices : [ { text : '/_admin/dashboard/notice/mail', values : [ 'x', '1' ], link : '' } ], head : { second : { text : 'Two <b>x</b>' }, first : { text : 'One' } } };
	show( answer );
	check( 'the areas stand first, before what is to do, in the order they were registered whatever the answer\'s order', wrap.children[0].id === 'area-first' && wrap.children[1].id === 'area-second'
		&& wrap.children[2].id === 'admin-dashboard-todo' && wrap.children.length === 3 );
	check( '...what the server sent is text', wrap.children[1].textContent === 'Two <b>x</b>' && wrap.children[1].children.length === 0 );

	show( Object.assign( {}, answer, { head : { second : { text : 'Only' } } } ) );
	check( 'an area the answer does not carry is not drawn', wrap.children[0].id === 'area-second' && findAll( wrap, el => el.id === 'area-first' ).length === 0 );

	show( Object.assign( {}, answer, { head : 'broken' } ) );
	check( '...and a head that is no object draws none', findAll( wrap, el => /^area-/.test( el.id ) ).length === 0 && wrap.children[0].id === 'admin-dashboard-todo' );

	panel.head.add( 'null', function() { return null } );
	show( Object.assign( {}, answer, { head : { 'null' : { text : 'x' }, first : { text : 'One' } } } ) );
	check( 'an area that draws nothing leaves no gap', wrap.children[0].id === 'area-first' && wrap.children[1].id === 'admin-dashboard-todo' );

	panel.head.add( 'first', area( 'again' ) );
	show( Object.assign( {}, answer, { head : { second : { text : 'Two' }, first : { text : 'One' } } } ) );
	check( 'registering a name again replaces its area, and the area goes last', findAll( wrap, el => el.id === 'area-first' ).length === 0 && wrap.children[0].id === 'area-second' && wrap.children[1].id === 'area-again' );

	pinHeadAreaThatFails();

	const before = panel.head._areas.length;
	panel.head.add( '', area( 'x' ) );
	panel.head.add( 'broken', 'not a function' );
	check( 'a name that is empty and a renderer that is no function register nothing', panel.head._areas.length === before );
}

/** An area that throws or draws what is no element is named in the console and left out; the other areas and the rest of the Dashboard are drawn */
function pinHeadAreaThatFails() {

	const answer = { tiles : [ { panel : 'users', value : '3', label : 'Users', kind : 'stock' } ], notices : [], head : { fine : { text : 'Fine' }, bad : { text : 'x' }, 'also-fine' : { text : 'Also' } } };
	const failing = {
		'throws' : function() { throw new Error('boom') },
		'a string' : function() { return '<b>text</b>' },
		'a number' : function() { return 7 },
		'an object' : function() { return { tagName : 'DIV' } },
		'null' : function() { return null },
	};

	panel.head._areas = [];
	panel.head.add( 'fine', area( 'fine' ) );
	panel.head.add( 'bad', failing['null'] );
	panel.head.add( 'also-fine', area( 'also-fine' ) );

	Object.keys( failing ).forEach( function( kind ) {
		panel.head._areas[1].render = failing[kind];
		warned.length = 0;
		show( answer );
		const ids = Array.from( wrap.children ).map( c => c.id );
		check( 'an area that '+ kind+ ' leaves the others and the cards drawn', ids.join() === 'area-fine,area-also-fine,admin-dashboard-todo,admin-dashboard-stock' );
		check( '...'+ ( kind === 'null' ? 'and says nothing, an area may draw none' : 'and is named in the console, by its name' ), kind === 'null' ? warned.length === 0 : warned.length === 1 && warned[0].indexOf('"bad"') !== -1 );
	} );
}


// --- the tile --------------------------------------------------------------

/** The elements of a drawn tile that carry a class */
function byClass( root, name ) {
	return findAll( root, el => el.classList.contains( name ) );
}

/** The text of each row of a drawn tile, in order */
function rows0( root ) {
	return byClass( root, 'admin-dashboard-tile-row' ).map( row => row.textContent );
}

/** The text of the first element of a class, or null */
function textOf( root, name ) {
	const found = byClass( root, name )[0];
	return found === undefined ? null : found.textContent;
}

/** Nino.admin.dashboard.tile(): one card for any canonical tile, drawn from text alone */
function pinTile() {

	const keyed = '/_admin/dashboard/label/all';
	const resolved = text( keyed );
	check( 'the fill key the tile is probed with has a word', resolved !== '' && resolved !== keyed );

	const keyedMore = '/_admin/dashboard/label/activity';
	const resolvedMore = text( keyedMore );
	check( 'the fill key of the more has a word that is not the action\'s', resolvedMore !== '' && resolvedMore !== keyedMore && resolvedMore !== resolved );

	const full = { name : 'elements:posts', key : 'posts', label : keyed, count : '12', kind : 'todo',
		action : { label : keyed, address : '#elements/elements/posts/@new' }, more : { label : keyedMore, address : '#elements/elements/posts' },
		figures : [ { value : '3', label : 'Open' }, { value : slashed, label : keyed } ],
		rows : [ { label : slashed, hint : slashed, tail : slashed, mark : slashed, address : '#elements/elements/posts/post-1' }, { label : 'Plain', hint : '', tail : '', mark : '', address : '' } ],
		series : [ 1, 3, 2, 5 ], options : {}, perm : '' };

	askedKeys.length = 0;
	const card = panel.tile( full );

	check( 'a tile is a card of the design system with the class of the module, its name and its kind on it', card.tagName === 'DIV' && card.classList.contains( 'nino-admin-card' ) && card.classList.contains( 'admin-dashboard-tile' )
		&& card.dataset.tile === 'elements:posts' && card.dataset.kind === 'todo' );
	check( '...the title is the label, a fill key resolved, and the count stands beside it', textOf( card, 'admin-dashboard-tile-title' ) === resolved && byClass( card, 'admin-dashboard-tile-title' ).length === 1 && byClass( card, 'admin-dashboard-tile-title' )[0].tagName === 'H2'
		&& textOf( card, 'admin-dashboard-tile-count' ) === '12' && byClass( card, 'admin-dashboard-tile-title' )[0].parentNode === byClass( card, 'admin-dashboard-tile-count' )[0].parentNode );
	const action = byClass( card, 'admin-dashboard-tile-action' )[0];
	const more = byClass( card, 'admin-dashboard-tile-more' )[0];
	check( '...the action and the more are links with the address the router writes, the label of the action a resolved fill key', action !== undefined && more !== undefined && action.tagName === 'A'
		&& action.href === '#elements/elements/posts/@new' && action.textContent === resolved
		&& more.tagName === 'A' && more.href === '#elements/elements/posts' && more.textContent === resolvedMore );

	// The big action: the main button across the tile. It is built by the design system's own button, because a link that only
	// carries the class of that button gets its colour and no shape
	const followed = [];
	const makeElement = sandbox.document.createElement;
	sandbox.document.createElement = function( tag ) {
		const made = makeElement( tag );
		if( tag === 'a' )
			made.click = function() { followed.push( made.href ) };
		return made;
	};
	const bigCard = panel.tile( full, { big : true } );
	const bigAction = byClass( bigCard, 'admin-dashboard-tile-action' )[0];
	const bigMore = byClass( bigCard, 'admin-dashboard-tile-more' )[0];
	check( 'with { big : true } the action is a button of the design system, kind primary, with the label of the action resolved', bigAction !== undefined && byClass( bigCard, 'admin-dashboard-tile-action' ).length === 1
		&& bigAction.tagName === 'BUTTON' && bigAction.classList.contains( 'nino-admin-btn-primary' ) && bigAction.classList.contains( 'nino-admin-linkbutton' ) === false && bigAction.textContent === resolved );
	check( '...the button follows the address of the action as a link is followed, and only when it is pressed', followed.length === 0 && ( fire( bigAction, 'click' ), followed.join() === '#elements/elements/posts/@new' ) );
	check( '...the more stays the link it is, after the button in the same row', bigMore !== undefined && bigMore.tagName === 'A' && bigMore.href === '#elements/elements/posts' && bigMore.parentNode === bigAction.parentNode
		&& bigAction.parentNode.classList.contains( 'admin-dashboard-tile-links' ) && bigAction.parentNode.children.indexOf( bigAction ) < bigAction.parentNode.children.indexOf( bigMore ) );
	check( '...the rest of the card is drawn as without the option', JSON.stringify( byClass( bigCard, 'admin-dashboard-tile-row' ).map( row => row.textContent ) ) === JSON.stringify( rows0( card ) )
		&& byClass( bigCard, 'admin-dashboard-tile-figure' ).length === 2 && textOf( bigCard, 'admin-dashboard-tile-count' ) === '12' );
	[ [ 'no options', undefined ], [ 'an empty object', {} ], [ 'big false', { big : false } ], [ 'big that is no bool', { big : 'yes' } ], [ 'big 1', { big : 1 } ], [ 'options that are no object', 'big' ], [ 'null', null ] ].forEach( function( [ kind, given ] ) {
		const plainAction = byClass( panel.tile( full, given ), 'admin-dashboard-tile-action' )[0];
		check( 'with '+ kind+ ' the action is the link it is for every tile', plainAction !== undefined && plainAction.tagName === 'A' && plainAction.classList.contains( 'nino-admin-linkbutton' ) && plainAction.href === '#elements/elements/posts/@new' );
	} );
	check( 'a big action whose address the router does not write draws no button, and the more is still drawn', byClass( panel.tile( Object.assign( {}, full, { action : { label : 'A', address : '#nopanel' } } ), { big : true } ), 'admin-dashboard-tile-action' ).length === 0
		&& byClass( panel.tile( Object.assign( {}, full, { action : { label : 'A', address : '#nopanel' } } ), { big : true } ), 'admin-dashboard-tile-more' ).length === 1 );
	check( '...and a tile with no action draws none, big or not', byClass( panel.tile( { name : 'a:b', label : 'T' }, { big : true } ), 'admin-dashboard-tile-action' ).length === 0 && findAll( panel.tile( { name : 'a:b', label : 'T' }, { big : true } ), el => el.tagName === 'BUTTON' ).length === 0 );
	check( '...the label of a big action is text: markup in it stays text', byClass( panel.tile( Object.assign( {}, full, { action : { label : '<img src=x onerror=alert(1)>', address : '#elements' } } ), { big : true } ), 'admin-dashboard-tile-action' )[0].textContent === '<img src=x onerror=alert(1)>'
		&& findAll( panel.tile( Object.assign( {}, full, { action : { label : '<img src=x onerror=alert(1)>', address : '#elements' } } ), { big : true } ), el => el.tagName === 'IMG' ).length === 0 );
	sandbox.document.createElement = makeElement;
	check( 'the stylesheet of the module arranges the big action: a rule for the class the script sets', /(^|\n)[^{}\n]*\.admin-dashboard-tile-action-big[^{}]*\{[^}]+\}/.test( source( '_admin/Nino/Modules/Dashboard/assets/admin.css' ) ) === true
		&& bigAction.classList.contains( 'admin-dashboard-tile-action-big' ) === true );

	const figures = byClass( card, 'admin-dashboard-tile-figure' );
	check( 'a figure is a value and a label: the label a resolved fill key, the value the text it is', figures.length === 2 && textOf( figures[0], 'admin-dashboard-tile-figure-value' ) === '3' && textOf( figures[0], 'admin-dashboard-tile-figure-label' ) === 'Open'
		&& textOf( figures[1], 'admin-dashboard-tile-figure-value' ) === slashed && textOf( figures[1], 'admin-dashboard-tile-figure-label' ) === resolved );

	const rows = byClass( card, 'admin-dashboard-tile-row' );
	check( 'a row with an address is a link to it, a row without one is no link', rows.length === 2 && rows[0].tagName === 'A' && rows[0].href === '#elements/elements/posts/post-1' && rows[1].tagName !== 'A' && rows[1].href === '' );
	check( 'the label, the hint, the tail and the mark of a row are text, a string that starts with a slash too: it is not read as a fill key', rows.length === 2 && textOf( rows[0], 'admin-dashboard-tile-row-label' ) === slashed
		&& textOf( rows[0], 'admin-dashboard-tile-row-hint' ) === slashed && textOf( rows[0], 'admin-dashboard-tile-row-tail' ) === slashed && textOf( rows[0], 'admin-dashboard-tile-row-mark' ) === slashed );
	check( '...a row has no hint, tail or mark drawn for what it does not have', rows.length === 2 && textOf( rows[1], 'admin-dashboard-tile-row-label' ) === 'Plain' && byClass( rows[1], 'admin-dashboard-tile-row-hint' ).length === 0
		&& byClass( rows[1], 'admin-dashboard-tile-row-tail' ).length === 0 && byClass( rows[1], 'admin-dashboard-tile-row-mark' ).length === 0 );

	const bareRow = byClass( panel.tile( { name : 'a:b', label : 'T', rows : [ { label : 'Bare' } ] } ), 'admin-dashboard-tile-row' )[0];
	check( '...a row with the label alone is drawn the same', bareRow !== undefined && bareRow.children.length === 1 && bareRow.tagName !== 'A' );

	const words = panel.tile( Object.assign( {}, full, { count : slashed } ) );
	check( 'a count that starts with a slash is the text it is', textOf( words, 'admin-dashboard-tile-count' ) === slashed );
	check( 'only the labels of the tile, the action, the more and a figure ask for a word: nothing of a count, a value or a row does', askedKeys.indexOf( slashed ) === -1 && askedKeys.indexOf( keyed ) !== -1 );

	const svg = findAll( card, el => el.tagName === 'SVG' );
	check( 'a series is one small svg that only decorates and draws in the colour of the text', svg.length === 1 && svg[0].attributes['aria-hidden'] === 'true'
		&& findAll( svg[0], el => el.tagName === 'POLYLINE' ).length === 1 && findAll( svg[0], el => el.tagName === 'POLYLINE' )[0].attributes.stroke === 'currentColor'
		&& findAll( svg[0], el => el.tagName === 'POLYLINE' )[0].attributes.points.split(' ').length === 4 );
	check( '...a flat series is drawn too', findAll( panel.tile( { name : 'a:b', label : 'T', series : [ 2, 2, 2 ] } ), el => el.tagName === 'SVG' ).length === 1 );
	check( '...but a single number is no line', findAll( panel.tile( { name : 'a:b', label : 'T', series : [ 2 ] } ), el => el.tagName === 'SVG' ).length === 0 );
	[ [ 1, '2' ], [ 1, NaN ], [ 1, Infinity ], [ 1, null ], 'text', {}, [] ].forEach( function( series ) {
		check( '...nor is '+ JSON.stringify( series ) , findAll( panel.tile( { name : 'a:b', label : 'T', series : series } ), el => el.tagName === 'SVG' ).length === 0 );
	} );

	// Nothing but entries that are no objects: no empty list is drawn
	const hollow = panel.tile( { name : 'a:b', label : 'T', figures : [ null, 'x', 5 ], rows : [ null, 'x', 5 ] } );
	check( 'a list of figures or rows that holds no object draws nothing', hollow.children.length === 1 && findAll( hollow, el => el.tagName === 'UL' ).length === 0 );
	check( 'a count of zero is drawn, as stock and as todo', textOf( panel.tile( { name : 'a:b', label : 'T', count : '0' } ), 'admin-dashboard-tile-count' ) === '0' && textOf( panel.tile( { name : 'a:b', label : 'T', kind : 'todo', count : '0' } ), 'admin-dashboard-tile-count' ) === '0'
		&& textOf( panel.tile( { name : 'a:b', label : 'T', count : 0 } ), 'admin-dashboard-tile-count' ) === '0' );

	// The one tile that has nothing but its name and its title
	const bare = panel.tile( { name : 'a:b', label : 'Title' } );
	check( 'a tile with only a label draws its title and nothing more', textOf( bare, 'admin-dashboard-tile-title' ) === 'Title' && bare.children.length === 1 && bare.dataset.kind === 'stock'
		&& byClass( bare, 'admin-dashboard-tile-count' ).length === 0 && findAll( bare, el => [ 'UL', 'A', 'SVG' ].indexOf( el.tagName ) !== -1 ).length === 0 );
	check( '...and one that is no object draws a card too', panel.tile( null ).classList.contains( 'admin-dashboard-tile' ) && panel.tile( 'x' ).dataset.tile === '' );
	check( 'a kind that is not todo is stock', panel.tile( { name : 'a:b', label : 'T', kind : 'urgent' } ).dataset.kind === 'stock' );

	// The mark of a tile with something to do
	const marked = function( data ) { return panel.tile( Object.assign( { name : 'a:b', label : 'T' }, data ) ).classList.contains( 'is-todo' ) };
	check( 'a todo with a count other than nothing or zero is marked', marked( { kind : 'todo', count : '1' } ) === true && marked( { kind : 'todo', count : '12 new' } ) === true );
	check( '...a todo with no count, an empty one or zero is not', marked( { kind : 'todo' } ) === false && marked( { kind : 'todo', count : '' } ) === false && marked( { kind : 'todo', count : '0' } ) === false && marked( { kind : 'todo', count : null } ) === false );
	check( '...and a stock never is', marked( { kind : 'stock', count : '12' } ) === false && marked( { count : '12' } ) === false );
	check( '...the count of a marked tile is a pill of the design system, in the state of a warning', byClass( card, 'admin-dashboard-tile-count' )[0].classList.contains( 'nino-admin-badge' ) && byClass( card, 'admin-dashboard-tile-count' )[0].dataset.state === 'warn'
		&& byClass( panel.tile( { name : 'a:b', label : 'T', count : '12' } ), 'admin-dashboard-tile-count' )[0].classList.contains( 'nino-admin-badge' ) === false );

	// Markup in any field is the text it is
	const evil = '<img src=x onerror=alert(1)>';
	const text2 = panel.tile( { name : evil, label : evil, count : evil, action : { label : evil, address : '#elements' }, more : { label : evil, address : '#elements' }, figures : [ { value : evil, label : evil } ],
		rows : [ { label : evil, hint : evil, tail : evil, mark : evil } ] } );
	check( 'markup in any field is text: no element but the ones the tile makes', findAll( text2, el => el.tagName === 'IMG' || el.tagName === '#TEXT' || el.tagName === 'SCRIPT' ).length === 0
		&& findAll( text2, el => el.textContent === evil ).length === 10 && text2.dataset.tile === evil );

	pinTileAddresses();
}

/** An address is drawn as a link only where the router writes it, as it is: any other is no link, and a tile that has only that to show for its action does not draw it */
function pinTileAddresses() {

	const good = [ '#elements', '#elements/types', '#elements/elements/posts', '#elements/elements/posts/post-1', '#elements/elements/posts/@new', '#elements/types/@new', '#elements/elements/a%2Fb/%40new',
		'#users/roles/@new', '#elements/elements/%C3%A4' ];
	good.forEach( function( address ) {
		const row = byClass( panel.tile( { name : 'a:b', label : 'T', rows : [ { label : 'R', address : address } ] } ), 'admin-dashboard-tile-row' )[0];
		check( 'the address '+ address+ ' is a link, written by the router', row !== undefined && row.tagName === 'A' && row.href === address );
	} );

	const bad = [ 'javascript:alert(1)', 'https://example.org/', '//example.org/', '#', '#Elements', '#nopanel', '#elements/nopanel', '#elements/nopanel/x', '#elements/elements/%zz', '#elements/elements//x', '#elements/elements/',
		'#elements/elements/a b', '#elements/elements/%0A', '#elements/elements/%00', '#elements/elements/@New', '#elements/elements/%41', '#elements/elements/@new/', '#elements/types/<x>', '#elements/elements/"onclick="x', '',
		null, undefined, 5, [ '#elements' ], { address : '#elements' }, '#'+ 'a'.repeat( 5000 ) ];
	bad.forEach( function( address ) {
		const tile = panel.tile( { name : 'a:b', label : 'T', rows : [ { label : 'R', address : address } ], action : { label : 'A', address : address }, more : { label : 'M', address : address } } );
		const row = byClass( tile, 'admin-dashboard-tile-row' )[0];
		check( 'the address '+ JSON.stringify( String( address ).slice( 0, 40 ) )+ ' is no link: the row stays, the action and the more are not drawn', row !== undefined && row.tagName !== 'A' && row.href === '' && textOf( row, 'admin-dashboard-tile-row-label' ) === 'R'
			&& findAll( tile, el => el.tagName === 'A' ).length === 0 );
	} );
	// The router reads at most 4096 characters after the #: at the limit a link, one over none
	const edge = '#elements/elements/';
	[ [ 4096, true ], [ 4097, false ] ].forEach( function( [ length, linked ] ) {
		const address = edge+ 'a'.repeat( length - ( edge.length - 1 ) );
		const row = byClass( panel.tile( { name : 'a:b', label : 'T', rows : [ { label : 'R', address : address } ], action : { label : 'A', address : address } } ), 'admin-dashboard-tile-row' )[0];
		check( 'an address of '+ length+ ' characters after the # that the router writes back as it is '+ ( linked === true ? 'is a link' : 'is none, one over the limit of the router' ), row !== undefined && ( row.tagName === 'A' ) === linked );
	} );
	check( 'an action or a more that is no object, or has no address, is not drawn', findAll( panel.tile( { name : 'a:b', label : 'T', action : 'x', more : null } ), el => el.tagName === 'A' ).length === 0
		&& findAll( panel.tile( { name : 'a:b', label : 'T', action : { label : 'A' } } ), el => el.tagName === 'A' ).length === 0 );

	// A tab that is called by its panel's name before it is a screen of its own, written #panel/tab
	const own = shellRouter( { builder : [ [ 'builder', 'builder' ], [ 'builder-frames', 'frames' ] ], plain : [] } );
	const keep = Nino.admin.router;
	Nino.admin.router = own.stub( { exists : own.router.exists } );
	const row = byClass( panel.tile( { name : 'a:b', label : 'T', rows : [ { label : 'R', address : '#builder/frames/@new' }, { label : 'S', address : '#plain' }, { label : 'U', address : '#builder/frames' } ] } ), 'admin-dashboard-tile-row' );
	Nino.admin.router = keep;
	check( 'a tab named by its panel and its own name is a link to that screen, and a panel without tabs too', row.length === 3 && row[0].href === '#builder/frames/@new' && row[1].href === '#plain' && row[2].href === '#builder/frames' && own.mismatches.length === 0 );
}


// --- the views -------------------------------------------------------------

/** A page of its own - the script in fresh state - over the storage given: { Nino, list, answers } */
function freshPage( storage ) {

	const list = element('div');
	list.id = 'dashboard-list';
	const answers = [];
	const alone = { admin : { router : codec.stub( { exists : codec.router.exists } ) }, events : { bindCallback : function() {} },
		http : { sendRequest : function( uri, method, callback, data ) { answers.push( callback ) } }, content : { getText : function( key ) { return text( key ) } } };
	const own = { console : sandbox.console, document : Object.assign( documentOf( list ), { createTextNode : sandbox.document.createTextNode } ), Nino : alone };
	own.document.documentElement = { lang : 'de' };
	own.window = { Nino : alone, sessionStorage : storage };
	const context = vm.createContext( own );
	load( '_admin/assets/Nino.admin.js', context );
	load( '_admin/Nino/Modules/Dashboard/assets/admin.js', context );
	alone.admin.dashboard.views.add( 'hello', viewCard( 'hello' ) );

	return { Nino : alone, list, answers };
}

function twoViews() {
	return { tiles : [], notices : [], views : [ { name : 'hello', label : 'Hello' }, { name : 'betrieb', label : '/_admin/dashboard/view/operations' } ], viewData : { hello : { text : 'Hi' } } };
}

/** A page of its own whose sessionStorage throws at every call, as a browser that denies it does: the Dashboard opens on its first view, and a choice is no error */
function pinDeniedStorage() {

	const page = freshPage( { getItem : function() { throw new Error('denied') }, setItem : function() { throw new Error('denied') } } );
	page.Nino.admin.dashboard.init();
	let threw = null;
	try {
		page.answers[0]( { status : 200, responseJSON : twoViews() } );
	} catch( error ) {
		threw = error;
	}
	check( 'where the browser denies the sessionStorage an answer is drawn and nothing throws', threw === null );
	check( '...where the browser denies the sessionStorage the dashboard opens on its first view', tabsOf( page.list ).length === 2 && page.list.children[page.list.children.length - 1].id === 'view-hello' );
}

/** The view chosen is kept by the session: a page loaded again, with the script in fresh state and the same storage, opens on it */
function pinReload() {

	const kept = {};
	const storage = { getItem : function( key ) { return Object.prototype.hasOwnProperty.call( kept, key ) ? kept[key] : null }, setItem : function( key, value ) { kept[key] = String( value ) } };

	const before = freshPage( storage );
	before.Nino.admin.dashboard.init();
	before.answers[0]( { status : 200, responseJSON : twoViews() } );
	tabsOf( before.list )[1].click();

	const after = freshPage( storage );
	after.Nino.admin.dashboard.init();
	after.answers[0]( { status : 200, responseJSON : twoViews() } );
	check( 'a view chosen is the one a page loaded again opens on, through the sessionStorage', selectedTab( after.list ) === text('/_admin/dashboard/view/operations') && findAll( after.list, el => el.id === 'view-hello' ).length === 0 );
}

/** The element a view draws: a card with its data as text */
function viewCard( name ) {
	return function( data ) {
		const card = element('div');
		card.id = 'view-'+ name;
		card.textContent = String( ( data || {} ).text );
		return card;
	};
}

/** A pane of the shell around the list: the head the strip of tabs goes to, as Panels::panesHtml() writes it */
function paneAround( list ) {

	const pane = element('div');
	pane.dataset.panel = 'dashboard';
	const head = element('div');
	head.className = 'admin-panel-head';
	const title = element('h2');
	title.className = 'admin-panel-title';
	head.appendChild( title );
	pane.appendChild( head );
	pane.appendChild( list );

	return { pane, head };
}

/** The tabs of the strip of an element, in their order, with the text they show */
function tabsOf( root ) {
	return findAll( root, el => el.attributes !== undefined && el.attributes.role === 'tab' );
}

function selectedTab( root ) {
	const tab = tabsOf( root ).find( el => el.attributes['aria-selected'] === 'true' );
	return tab === undefined ? null : tab.textContent;
}

/** The views are the tabs of the pane: one view has none, two have a strip in the head, the address and the session follow the choice */
function pinViews() {

	const operations = text('/_admin/dashboard/view/operations');
	const empty = text('/_admin/dashboard/empty/view');
	check( 'the words of the views: the tab of Operations and the sentence of a view that shows nothing, each in the interface language and not the key', operations !== '' && operations !== '/_admin/dashboard/view/operations'
		&& empty !== '' && empty !== '/_admin/dashboard/empty/view' && operations !== empty );

	const around = paneAround( wrap );
	mount.appendChild( around.pane );
	const outside = function() { return findAll( around.pane, el => el.attributes !== undefined && el.attributes.role === 'tablist' ) };

	const shown = { tiles : [ { panel : 'users', value : '3', label : 'Users', kind : 'stock' } ], notices : [], recentActivity : [], elements : [] };
	const both = Object.assign( {}, shown, { views : [ { name : 'hello', label : 'Hello' }, { name : 'betrieb', label : '/_admin/dashboard/view/operations' } ], viewData : { hello : { text : 'Hi <b>x</b>' } },
		head : { first : { text : 'One' } } } );

	panel.head._areas = [];
	panel.head.add( 'first', area( 'first' ) );
	panel.views.add( 'hello', viewCard( 'hello' ) );

	// One view: no strip, the view is what the dashboard shows, the address is the panel's
	bar.hash = '';
	show( Object.assign( {}, shown, { views : [ { name : 'betrieb', label : '/_admin/dashboard/view/operations' } ] } ) );
	check( 'one view has no tab', outside().length === 0 && tabsOf( around.pane ).length === 0 );
	check( '...it is Operations, drawn as the dashboard is: the card of what is to do', findAll( wrap, el => el.id === 'admin-dashboard-todo' ).length === 1 );
	check( '...and the address is the one of the panel', bar.hash === '#dashboard' );

	show( Object.assign( {}, shown, { views : [ { name : 'hello', label : 'Hello' } ], viewData : { hello : { text : 'Only' } } } ) );
	check( 'one view of a feature has no tab either, and Operations is not drawn', tabsOf( around.pane ).length === 0 && wrap.children.length === 1 && wrap.children[0].id === 'view-hello' && findAll( wrap, el => el.id === 'admin-dashboard-todo' ).length === 0 );

	// Two views: a strip in the head, after the name, in the order of the answer
	bar.hash = '';
	show( both );
	const tabs = tabsOf( around.head );
	check( 'two views are two tabs in the head of the pane, in the order of the answer, the label a fill key resolved', tabs.length === 2 && tabs[0].textContent === 'Hello' && tabs[1].textContent === operations );
	check( '...the strip stands after the name of the panel', around.head.children.length === 2 && around.head.children[0].className.indexOf('admin-panel-title') !== -1 && around.head.children[1].classList.contains('admin-panel-tabs') );
	check( '...the list does not hold it', findAll( wrap, el => el.attributes !== undefined && el.attributes.role === 'tablist' ).length === 0 );
	check( '#dashboard opens the first view, and the address says so, in the one form: #dashboard/dashboard/<name>', selectedTab( around.head ) === 'Hello' && bar.hash === '#dashboard/dashboard/hello' );
	check( '...the view of the feature is drawn from its data, as text, and Operations is not', findAll( wrap, el => el.id === 'view-hello' )[0].textContent === 'Hi <b>x</b>' && findAll( wrap, el => el.id === 'admin-dashboard-todo' ).length === 0 );
	check( '...the areas of the head stand over the view', wrap.children[0].id === 'area-first' && wrap.children[1].id === 'view-hello' );

	// A tab chosen: no new request, the address and the memory of the session are written, the areas are the ones that were drawn
	const asked = requests.length;
	const goes = bar.goes;
	const areaBefore = wrap.children[0];
	tabs[0].click();
	check( 'the tab that is on, chosen, writes nothing and draws nothing', bar.goes === goes && wrap.children[1] === findAll( wrap, el => el.id === 'view-hello' )[0] );
	tabs[1].click();
	check( 'a tab chosen draws that view and asks the server for nothing', requests.length === asked && findAll( wrap, el => el.id === 'admin-dashboard-todo' ).length === 1 && findAll( wrap, el => el.id === 'view-hello' ).length === 0 );
	check( '...it writes the address as a step of the person, #dashboard/dashboard/betrieb', bar.goes === goes + 1 && bar.hash === '#dashboard/dashboard/betrieb' );
	check( '...the strip shows it and stays where it was', selectedTab( around.head ) === operations && tabsOf( around.head )[0] === tabs[0] );
	check( '...the areas of the head stay the elements they were, over every view', wrap.children[0] === areaBefore && wrap.children[0].id === 'area-first' );
	check( '...and the session remembers it, under a key of its own', stored['nino-admin-dashboard-view'] === 'betrieb' );
	tabs[0].click();
	check( 'a tab chosen after another draws the first view and writes it', findAll( wrap, el => el.id === 'view-hello' ).length === 1 && bar.hash === '#dashboard/dashboard/hello' && stored['nino-admin-dashboard-view'] === 'hello' );

	// #dashboard: the view last chosen, else the first; an address with a view goes before the memory
	tabs[1].click();
	bar.hash = '#dashboard';
	show( both );
	check( '#dashboard opens the view the session remembers, and writes it', selectedTab( around.head ) === operations && bar.hash === '#dashboard/dashboard/betrieb' && findAll( wrap, el => el.id === 'admin-dashboard-todo' ).length === 1 );
	bar.hash = '#dashboard/dashboard/hello';
	show( both );
	check( 'an address with a view goes before the memory', selectedTab( around.head ) === 'Hello' && bar.hash === '#dashboard/dashboard/hello' && findAll( wrap, el => el.id === 'view-hello' ).length === 1 );
	const extra = Object.assign( {}, both, { views : [ { name : 'hello', label : 'Hello' }, { name : 'gone', label : 'Gone' } ] } );
	bar.hash = '';
	show( extra );
	tabsOf( around.head )[1].click();
	check( 'the choice of a view that is gone is what the session remembers until it is asked for', stored['nino-admin-dashboard-view'] === 'gone' );
	bar.hash = '#dashboard';
	show( both );
	check( 'a memory of a view the account does not have is none: the first is opened', selectedTab( around.head ) === 'Hello' && bar.hash === '#dashboard/dashboard/hello' );
	bar.hash = '#dashboard/dashboard/nothing';
	show( both );
	check( 'an address with a view that is not there opens the first and is written over', selectedTab( around.head ) === 'Hello' && bar.hash === '#dashboard/dashboard/hello' );

	// The panel is opened from the rail: the address is written at once, from what is known
	tabsOf( around.head )[1].click();
	bar.hash = '#dashboard';
	const sets = bar.sets;
	panel.showCurrent();
	check( 'opening the panel writes the view of the memory at once and asks the server', bar.sets > sets && bar.hash === '#dashboard/dashboard/betrieb' && requests[requests.length - 1].action === 'dashboard/summary' );
	requests[requests.length - 1].callback( { status : 200, responseJSON : both } );
	check( '...the answer does not move it', bar.hash === '#dashboard/dashboard/betrieb' && selectedTab( around.head ) === operations );

	// Fewer views than before: the strip goes
	show( Object.assign( {}, shown, { views : [ { name : 'betrieb', label : '/_admin/dashboard/view/operations' } ] } ) );
	check( 'an answer with one view takes the strip away, and the address is the panel\'s', tabsOf( around.pane ).length === 0 && bar.hash === '#dashboard' );

	// The session cannot hold anything: the choice is kept in the page
	const keep = sandbox.window.sessionStorage;
	sandbox.window.sessionStorage = { getItem : function() { throw new Error('denied') }, setItem : function() { throw new Error('denied') } };
	bar.hash = '#dashboard';
	show( both );
	bar.hash = '#dashboard/dashboard/hello';
	show( both );
	let threw = null;
	try {
		tabsOf( around.head )[1].click();
	} catch( error ) {
		threw = error;
	}
	check( 'a tab chosen where the browser denies the sessionStorage throws nothing', threw === null );
	check( '...it is drawn and written all the same', findAll( wrap, el => el.id === 'admin-dashboard-todo' ).length === 1 && bar.hash === '#dashboard/dashboard/betrieb' );
	bar.hash = '#dashboard';
	show( both );
	check( '...and the choice is kept in the page', selectedTab( around.head ) === operations );
	sandbox.window.sessionStorage = keep;
	pinDeniedStorage();
	pinReload();

	// A view that fails or shows nothing: a sentence, and the strip and the head stay
	[ [ 'throws', function() { throw new Error('boom') }, true ], [ 'draws a string', function() { return '<b>x</b>' }, true ], [ 'draws an object that is no element', function() { return { tagName : 'DIV' } }, true ],
		[ 'draws nothing', function() { return null }, false ], [ 'is not registered', null, false ] ].forEach( function( [ kind, render, named ] ) {
		if( render === null )
			delete panel.views._renders.hello;
		else
			panel.views._renders.hello = render;
		warned.length = 0;
		bar.hash = '#dashboard/dashboard/hello';
		let threw = null;
		try {
			show( both );
		} catch( error ) {
			threw = error;
		}
		check( 'a view that '+ kind+ ' throws nothing out of the dashboard', threw === null );
		const sentence = findAll( wrap, el => el.className.indexOf('nino-admin-empty') !== -1 );
		check( 'a view that '+ kind+ ' shows the sentence of an empty view, not an empty dashboard', sentence.length === 1 && sentence[0].textContent.indexOf( empty ) !== -1 && wrap.children[0].id === 'area-first' && tabsOf( around.head ).length === 2 );
		check( '...'+ ( named === true ? 'and is named in the console, by its name' : 'and says nothing in the console' ), named === true ? warned.length === 1 && warned[0].indexOf('"hello"') !== -1 : warned.length === 0 );
	} );
	panel.views.add( 'hello', viewCard( 'hello' ) );
	panel.views.add( 'betrieb', function() { return element('div') } );
	panel.views.add( '', viewCard( 'x' ) );
	panel.views.add( 'broken', 'no function' );
	check( 'a view is registered by a name and a function; the name of Operations, an empty name and a function that is none register nothing', Object.keys( panel.views._renders ).join() === 'hello' );

	// An answer that lists no valid view, and one with entries that are no views
	show( Object.assign( {}, shown, { views : [] } ) );
	check( 'an answer with no view shows the sentence, not an empty dashboard', findAll( wrap, el => el.className.indexOf('nino-admin-empty') !== -1 ).length === 1 && tabsOf( around.pane ).length === 0 );
	show( Object.assign( {}, shown, { views : [ null, 'x', { name : 'Bad name', label : 'L' }, { name : 'hello' }, { name : 'hello', label : 'Hello' }, { name : 'hello', label : 'Second' } ], viewData : { hello : { text : 'T' } } } ) );
	check( 'an entry that is no view, a name that is no slug and a name given twice are left out of the strip', tabsOf( around.pane ).length === 0 && wrap.children[wrap.children.length - 1].id === 'view-hello' );

	// A load that fails leaves no tabs standing over the error
	show( both );
	check( 'the strip is there before the load that fails', tabsOf( around.head ).length === 2 );
	panel.init();
	requests[requests.length - 1].callback( { status : 500, responseJSON : { error : 'boom', code : 'x' } } );
	check( 'a load that fails leaves no tabs standing', tabsOf( around.pane ).length === 0 );

	mount.removeChild( around.pane );

	// Where the script is drawn somewhere other than a pane there is no head: the strip is the first row of the list
	mount.appendChild( wrap );
	panel.views.add( 'hello', viewCard( 'hello' ) );
	const loose = { tiles : [], notices : [], views : [ { name : 'hello', label : 'Hello' }, { name : 'betrieb', label : '/_admin/dashboard/view/operations' } ], viewData : { hello : { text : 'Loose' } } };
	bar.hash = '#dashboard/dashboard/hello';
	show( loose );
	check( 'with no head of a pane the strip is the first row of the list, and a tab chosen keeps it there', wrap.children[0].attributes.role === 'tablist' && wrap.children[1].id === 'view-hello' );
	tabsOf( wrap )[1].click();
	check( '...the view is drawn under it', wrap.children[0].attributes.role === 'tablist' && wrap.children[1].id === 'admin-dashboard-todo' && tabsOf( wrap ).length === 2 );
	bar.hash = '';

	bar.hash = '';
	panel.head._areas = [];
	panel._data = null;
}

// --- the row of the state of the website --------------------------------------

/** The cells of the row, in the order they stand */
function cellsOf( root ) {
	return findAll( root, el => el.classList.contains( 'admin-dashboard-state-cell' ) );
}

/** The row of the state: one link per cell of the answer, in its order, with the word, the value and the state as the answer gives them */
function pinState() {

	const row = ( key, value, state, address, more ) => Object.assign( { key : key, label : '/_admin/dashboard/state/'+ key, value : value, state : state, address : address }, more || {} );
	const word = key => text( '/_admin/dashboard/state/'+ key );
	const stated = ( cell ) => [ 'is-ok', 'is-warn', 'is-none' ].filter( name => cell.classList.contains( name ) );
	const badgeOf = ( cell ) => findAll( cell, el => el.classList.contains( 'nino-admin-badge' ) );

	const answer = [
		row( 'backup', '/_admin/dashboard/state/date', 'ok', '#backups', { values : [ '2026-12-10' ], moments : true } ),
		row( 'mail', '/_admin/dashboard/state/mail-failing', 'warn', '#config', { values : [ '2026-12-01 06:02' ], moments : true } ),
		row( 'maintenance', '/_admin/dashboard/state/off', 'none', '#maintenance' ),
		row( 'updates', '/_admin/dashboard/state/upgrades', 'warn', '#features', { values : [ '3' ] } ),
	];

	show( { tiles : [], notices : [], state : answer } );

	const stateRow = findAll( wrap, el => el.id === 'admin-dashboard-state' )[0];
	const cells = cellsOf( wrap );

	check( 'the row of the state is the first thing of Operations, above what is to do, and holds one cell per entry of the answer in its order',
		stateRow !== undefined && wrap.children[0] === stateRow && wrap.children[1].id === 'admin-dashboard-todo' && cells.length === 4 && cells.map( cell => cell.dataset.cell ).join() === 'backup,mail,maintenance,updates' );
	check( '...it is made of the tiles of the design system, in the one grid of the workbench that lays them side by side', stateRow.className === 'nino-admin-stats' && cells.every( cell => cell.classList.contains( 'nino-admin-tile' ) ) );
	check( '...every cell is a link to the screen the answer names, as the router writes it', cells.every( cell => cell.tagName === 'A' ) && cells.map( cell => cell.href ).join() === '#backups,#config,#maintenance,#features' );

	const part = ( cell, name ) => findAll( cell, el => el.classList.contains( name ) )[0].textContent;
	check( 'a cell says its word and its value: the label and the value are fill keys of the interface language', part( cells[2], 'nino-admin-tile-label' ) === word( 'maintenance' ) && part( cells[2], 'nino-admin-tile-value' ) === word( 'off' ) && word( 'off' ) !== '' );
	check( '...the places of a value are filled with its values, in order, as text', part( cells[3], 'nino-admin-tile-value' ) === word( 'upgrades' ).replace( '%s', '3' ) && word( 'upgrades' ).indexOf( '%s' ) !== -1 );
	check( '...a value that is a moment is written as the workbench writes it, the minute too', part( cells[0], 'nino-admin-tile-value' ) === Nino.adminUi.dateText( '2026-12-10' ) && part( cells[1], 'nino-admin-tile-value' ) === word( 'mail-failing' ).replace( '%s', Nino.adminUi.dateText( '2026-12-01 06:02' ) ) );
	check( '...so the word of a state of attention and the one of a state that is calm are two texts', word( 'mail-failing' ) !== word( 'running' ) && word( 'backup-missed' ) !== word( 'date' ) && word( 'on' ) !== word( 'off' ) );

	check( 'the state is a class of the cell, one of three', stated( cells[0] ).join() === 'is-ok' && stated( cells[1] ).join() === 'is-warn' && stated( cells[2] ).join() === 'is-none' && stated( cells[3] ).join() === 'is-warn' );
	check( 'a cell that asks for attention says so in a word as well as in a class, one that is calm or is no judgement has no such word',
		badgeOf( cells[1] ).length === 1 && badgeOf( cells[1] )[0].textContent === word( 'warn' ) && word( 'warn' ) !== '' && badgeOf( cells[3] ).length === 1 && badgeOf( cells[0] ).length === 0 && badgeOf( cells[2] ).length === 0 );

	// What the server sent is text, and a state the script does not know is no judgement
	show( { tiles : [], notices : [], state : [ { key : 'feature', label : '<b>Errors</b>', value : '<i>$& 3</i>', state : 'error', address : '#logs' }, { key : 'keyed', label : slashed, value : slashed, state : 'ok', address : '#logs' } ] } );
	const own = cellsOf( wrap );
	check( 'the label and the value of a feature are set as text, whatever they hold', own.length === 2 && findAll( own[0], el => el.tagName !== 'A' && el.children.length === 0 && el.textContent === '<b>Errors</b>' ).length === 1
		&& part( own[0], 'nino-admin-tile-value' ) === '<i>$& 3</i>' && findAll( own[0], el => el.tagName === 'B' || el.tagName === 'I' ).length === 0 );
	check( '...a state that is none of the three is no judgement, with no word of attention', stated( own[0] ).join() === 'is-none' && badgeOf( own[0] ).length === 0 );
	check( '...and a text that starts with a slash but is no key of the interface is shown as it is', part( own[1], 'nino-admin-tile-label' ) === slashed + '' || part( own[1], 'nino-admin-tile-label' ) === moduleEn[slashed] );

	// What the row leaves out
	show( { tiles : [], notices : [], state : [ row( 'gone', '/_admin/dashboard/state/off', 'none', '#nowhere' ), row( 'bad', '/_admin/dashboard/state/off', 'none', 'javascript:alert(1)' ), null, 'x', { label : 'No key', value : 'v', state : 'ok', address : '#logs' }, row( 'fine', '/_admin/dashboard/state/off', 'none', '#logs' ) ] } );
	check( 'an entry that is no cell, and one whose address the router does not read, is no cell of the row; the others stay', cellsOf( wrap ).map( cell => cell.dataset.cell ).join() === 'fine' );

	[ [], null, 'broken', undefined, [ null ] ].forEach( function( empty ) {
		show( { tiles : [], notices : [], state : empty } );
		check( 'a state of '+ JSON.stringify( empty ) + ' draws no row at all, not an empty one', findAll( wrap, el => el.id === 'admin-dashboard-state' ).length === 0 && wrap.children[0].id === 'admin-dashboard-todo' );
	} );

	// The row belongs to Operations: another view is drawn without it
	show( { tiles : [], notices : [], state : answer } );
	panel.views.add( 'hello', () => element( 'div' ) );
	show( { views : [ { name : 'hello', label : 'Hello' } ], viewData : { hello : {} } } );
	check( 'a view that is no Operations has no row', findAll( wrap, el => el.id === 'admin-dashboard-state' ).length === 0 );
	panel.views._renders = {};
}


// --- Operations: what is to do, the activity, the stock ---------------------------------------------------------

/** The lines of a list inside an element */
function lines( root ) {
	return findAll( root, node => node.tagName === 'LI' );
}

/** The lines of the card of the stock as drawn, none where the card is not */
function stockLines() {
	const card = findAll( wrap, el => el.id === 'admin-dashboard-stock' )[0];
	return card === undefined ? [] : lines( card );
}

/** The cards of Operations as the answer of the server fills them: the state, what is to do, the activity, the stock and a card for each series */
function pinOperations() {

	const ids = () => Array.from( wrap.children ).map( child => child.id );
	const rows = ( root, kind ) => findAll( root, el => el.dataset !== undefined && el.dataset.kind === kind );
	const sentence = ( key, ...values ) => values.reduce( ( said, value ) => said.replace( '%s', String( value ) ), text( key ) );

	const cell = { key : 'backup', label : '/_admin/dashboard/state/backup', value : '/_admin/dashboard/state/date', state : 'ok', address : '#backups', values : [ '2026-12-10' ], moments : true };
	const answer = {
		state : [ cell ],
		notices : [ { text : '/_admin/dashboard/notice/untranslated', values : [ '4', 'en_US' ], link : '#text' } ],
		tiles : [
			{ panel : 'text', value : '4', label : '/_admin/dashboard/label/activity', kind : 'todo' },
			{ panel : 'images', value : '0', label : '/_admin/dashboard/label/all', kind : 'todo' },
			{ panel : 'submissions', value : '', label : '/_admin/dashboard/view/operations', kind : 'todo' },
			{ panel : 'users', value : '3', label : '/_admin/dashboard/empty/view', kind : 'stock' },
			{ panel : 'maintenance', value : '', label : '/_admin/dashboard/label/todo', kind : 'stock' },
		],
		recentActivity : [ '2024-05-03 10:15  admin@example.com  Upload Image /logo' ],
		elements : [ { type : 'posts', title : 'Posts', count : 12 }, { type : 'pages', title : 'Pages', count : 3 } ],
	};

	panel.head._areas = [];
	panel.head.add( 'first', area( 'first' ) );
	panel.views._renders = {};
	bar.hash = '';
	show( Object.assign( {}, answer, { views : [ { name : 'betrieb', label : '/_admin/dashboard/view/operations' } ], head : { first : { text : 'Hello' } } } ) );

	check( 'Operations is the head, the state, what is to do, the activity and the stock, in this order, one card each', ids().join() === 'area-first,admin-dashboard-state,admin-dashboard-todo,admin-dashboard-activity-card,admin-dashboard-stock'
		&& [ 2, 3, 4 ].every( at => wrap.children[at].classList.contains( 'nino-admin-card' ) ) );
	check( '...and no grid of tiles of one size: the row of the state is the one place that lays tiles side by side, and no tile of the answer is one', findAll( wrap, el => el.classList.contains( 'nino-admin-stats' ) ).length === 1
		&& findAll( wrap, el => el.id === 'admin-dashboard-tiles' || el.classList.contains( 'nino-admin-tile--users' ) ).length === 0 && findAll( wrap, el => el.classList.contains( 'nino-admin-tile' ) ).length === cellsOf( wrap ).length );
	const heading = card => findAll( card, el => el.tagName === 'H2' )[0].textContent;
	check( '...each card has a title of the interface language, and the three are three words', [ 2, 3, 4 ].every( at => heading( wrap.children[at] ) !== '' ) && heading( wrap.children[2] ) === text('/_admin/dashboard/label/todo')
		&& heading( wrap.children[3] ) === text('/_admin/dashboard/label/activity') && heading( wrap.children[4] ) === text('/_admin/dashboard/label/stock')
		&& new Set( [ 2, 3, 4 ].map( at => heading( wrap.children[at] ) ) ).size === 3 && text('/_admin/dashboard/label/todo') !== '/_admin/dashboard/label/todo' );

	// What is to do
	const todo = wrap.children[2];
	const items = lines( todo );
	check( 'what is to do is a list: first the notices, then each tile of the kind todo with a count that is not 0', items.length === 2 && items[0].dataset.kind === 'notice' && items[1].dataset.kind === 'tile' && items[1].dataset.tile === 'text' );
	check( '...a notice has its short title, its whole sentence under it and a link into the panel it names, labelled with the word of the Dashboard', titleOf( items[0] ) === text('/_admin/dashboard/notice/title/untranslated')
		&& ownText( items[0] ) === sentence( '/_admin/dashboard/notice/untranslated', 4, 'en_US' ) && links( items[0] ).length === 1 && links( items[0] )[0].href === '#text' && links( items[0] )[0].textContent === text('/_admin/dashboard/notice/open') );
	const head = findAll( items[1], el => el.classList.contains( 'admin-dashboard-todo-head' ) )[0];
	const count = findAll( items[1], el => el.classList.contains( 'admin-dashboard-todo-count' ) )[0];
	const words = { keys : text('/_admin/dashboard/label/activity'), slots : text('/_admin/dashboard/label/all'), requests : text('/_admin/dashboard/view/operations'), users : text('/_admin/dashboard/empty/view'), maintenance : text('/_admin/dashboard/label/todo') };
	check( 'the labels of the fixture are five different fill keys with a word each, so a label drawn raw is no word', Object.values( words ).every( word => word !== '' && word.charAt(0) !== '/' ) && new Set( Object.values( words ) ).size === 5 );
	check( '...a tile with something to do has its label, a fill key resolved, for a title, its count in a pill of a warning and a link to its panel', titleOf( items[1] ) === words.keys && count.textContent === '4' && count.classList.contains( 'nino-admin-badge' ) && count.dataset.state === 'warn'
		&& head.children[0].textContent === words.keys && head.children[1] === count && links( items[1] ).length === 1 && links( items[1] )[0].href === '#text' );
	const none = findAll( todo, el => el.classList.contains( 'admin-dashboard-todo-none' ) );
	check( 'every tile of the kind todo with no count or 0 is one line of the labels, with commas, and has no row', none.length === 1 && none[0].textContent === sentence( '/_admin/dashboard/todo/nothing', words.slots+ ', '+ words.requests )
		&& text('/_admin/dashboard/todo/nothing').indexOf( '%s' ) !== -1 && findAll( todo, el => el.dataset !== undefined && [ 'images', 'submissions' ].indexOf( el.dataset.tile ) !== -1 ).length === 0 );
	check( '...it stands under the rows', todo.children[todo.children.length - 1] === none[0] && findAll( todo, el => el.className.indexOf( 'nino-admin-empty' ) !== -1 ).length === 0 );
	check( '...and a tile of the kind stock is no row of it', findAll( todo, el => el.dataset !== undefined && el.dataset.tile === 'users' ).length === 0 );

	// What there is
	const stock = wrap.children[4];
	const entries = lines( stock );
	// What a line of the stock says, null where it has no such part: a line that is not as expected is a FAIL, never a crash
	const stockLink = entry => entry === undefined ? undefined : findAll( entry, el => el.tagName === 'A' )[0];
	const part = ( entry, at ) => { const link = stockLink( entry ); return link === undefined || link.children[at] === undefined ? null : link.children[at].textContent };
	const target = entry => { const link = stockLink( entry ); return link === undefined ? null : link.href };
	check( 'the stock is a list of lines, one for each tile of the kind stock, a word (a fill key resolved) and a number, each a link into the panel it counts', entries.length === 3 && target( entries[0] ) === '#users'
		&& part( entries[0], 0 ) === words.users && part( entries[0], 1 ) === '3' && target( entries[1] ) === '#maintenance' );
	check( '...a tile with no number is the word alone', entries.length > 1 && stockLink( entries[1] ) !== undefined && stockLink( entries[1] ).children.length === 1 && part( entries[1], 0 ) === words.maintenance );
	check( '...a tile of the kind todo is in no line of it', entries.every( ( entry, at ) => [ words.keys, words.slots, words.requests ].indexOf( part( entries[at], 0 ) ) === -1 ) );
	check( '...the elements are one line, how many in how many types, a link to the Elements', entries.length > 2 && target( entries[2] ) === '#elements' && stockLink( entries[2] ).children.length === 1
		&& part( entries[2], 0 ) === sentence( '/_admin/dashboard/stock/elements', 15, 2 ) && findAll( stock, el => el.id === 'admin-dashboard-elements' || el.classList.contains( 'nino-admin-meter-track' ) ).length === 0 );

	// One element, one type: the sentence in the singular
	const forms = [ [ 1, 1, 'elements-one-type' ], [ 1, 2, 'elements-one' ], [ 5, 1, 'elements-type' ], [ 0, 0, 'elements' ], [ 9, 2, 'elements' ] ];
	forms.forEach( function( [ total, types, key ] ) {
		const list = Array.from( { length : types }, ( unused, at ) => ( { type : 't'+ at, title : 'T'+ at, count : at === 0 ? total : 0 } ) );
		show( { tiles : [], notices : [], elements : list } );
		check( 'the elements line for '+ total+ ' in '+ types+ ' is the sentence of the key '+ key, stockLines().length === 1 && part( stockLines()[0], 0 ) === sentence( '/_admin/dashboard/stock/'+ key, total, types ) && text('/_admin/dashboard/stock/'+ key) !== '' );
	} );
	check( '...and the four sentences are four texts, each with its two places', [ 'elements', 'elements-one', 'elements-type', 'elements-one-type' ].map( key => text('/_admin/dashboard/stock/'+ key) ).every( said => said.split('%s').length === 3 )
		&& new Set( [ 'elements', 'elements-one', 'elements-type', 'elements-one-type' ].map( key => text('/_admin/dashboard/stock/'+ key) ) ).size === 4 );

	show( { tiles : [], notices : [] } );
	check( 'where there is neither a tile of the stock nor a type there is no card of it', findAll( wrap, el => el.id === 'admin-dashboard-stock' ).length === 0 );
	show( { tiles : [ { panel : 'users', value : '3', label : 'Users', kind : 'stock' } ], notices : [] } );
	check( 'an answer with no list of types has the tiles of the stock alone', stockLines().length === 1 );
	show( { tiles : [ { panel : 'users', value : '3', label : 'Users' } ], notices : [] } );
	check( 'a tile with no kind is a stock', stockLines().length === 1 && rows( wrap, 'tile' ).length === 0 );

	// Nothing to do: a calm sentence in a card that is there, and the tiles with nothing open under it
	const calm = text('/_admin/dashboard/empty/todo');
	show( { tiles : [], notices : [] } );
	const quiet = findAll( wrap, el => el.id === 'admin-dashboard-todo' )[0];
	const calmBox = findAll( quiet, el => el.className.indexOf( 'nino-admin-empty' ) !== -1 );
	check( 'with no notice and no tile at all the card holds the sentence of an empty state, no list and no line of the tiles', calm !== '' && calm !== '/_admin/dashboard/empty/todo' && calmBox.length === 1 && calmBox[0].textContent.indexOf( calm ) !== -1
		&& lines( quiet ).length === 0 && findAll( quiet, el => el.classList.contains( 'admin-dashboard-todo-none' ) ).length === 0 && findAll( quiet, el => el.tagName === 'H2' ).length === 1 );
	show( { tiles : [ { panel : 'text', value : '0', label : 'Missing keys', kind : 'todo' }, { panel : 'images', value : '0', label : 'Missing slots', kind : 'todo' } ], notices : [] } );
	const allZero = findAll( wrap, el => el.id === 'admin-dashboard-todo' )[0];
	check( 'with every tile of the kind todo at 0 the card says so and the one line names them all: no row, no empty list', findAll( allZero, el => el.className.indexOf( 'nino-admin-empty' ) !== -1 ).length === 1 && lines( allZero ).length === 0
		&& findAll( allZero, el => el.classList.contains( 'admin-dashboard-todo-none' ) )[0].textContent === sentence( '/_admin/dashboard/todo/nothing', 'Missing keys, Missing slots' ) );
	show( { tiles : [ { panel : 'text', value : '2', label : 'Missing keys', kind : 'todo' } ], notices : [] } );
	const onlyTile = findAll( wrap, el => el.id === 'admin-dashboard-todo' )[0];
	check( 'one tile with something to do is enough for a list, and then there is no sentence of an empty state and no line of the ones with nothing', lines( onlyTile ).length === 1 && findAll( onlyTile, el => el.className.indexOf( 'nino-admin-empty' ) !== -1 ).length === 0
		&& findAll( onlyTile, el => el.classList.contains( 'admin-dashboard-todo-none' ) ).length === 0 );

	pinNoticeTitles();
	pinSeriesCards();
}

/** Every sentence of a notice has the short title of its kind: the kinds the server tells are five, the sentences of the legal texts are one */
function pinNoticeTitles() {

	const sentences = Object.keys( moduleEn ).filter( key => key.startsWith( '/_admin/dashboard/notice/' ) && key.startsWith( '/_admin/dashboard/notice/title/' ) === false && key !== '/_admin/dashboard/notice/open' );
	check( 'the module has the sentences of the notices the server tells: the failing mail, the outbox, the missing feature, the texts and the legal texts', sentences.length >= 10 );

	const kinds = {};
	sentences.forEach( function( key ) {
		show( { tiles : [], notices : [ { text : key, values : [], link : '' } ] } );
		const row = notices()[0];
		kinds[key] = row === undefined ? null : titleOf( row );
	} );
	check( 'every sentence of a notice is drawn with a title, and the title is a word of the interface language, not its key', sentences.every( key => kinds[key] !== null && kinds[key] !== '' && kinds[key].indexOf( '/_admin/' ) === -1 ) );
	check( '...the title says the kind: the five kinds have five titles, and every sentence of the legal texts has the same one', new Set( Object.values( kinds ) ).size === 5
		&& sentences.filter( key => key.indexOf( '/notice/legal-' ) !== -1 ).every( key => kinds[key] === text('/_admin/dashboard/notice/title/legal') )
		&& kinds['/_admin/dashboard/notice/mail-cron'] === kinds['/_admin/dashboard/notice/mail-cron-never'] && kinds['/_admin/dashboard/notice/mail'] !== kinds['/_admin/dashboard/notice/mail-cron'] );

	const titles = Object.keys( moduleEn ).filter( key => key.startsWith( '/_admin/dashboard/notice/title/' ) );
	check( 'a title is a word in both interface languages', titles.length === 5 && titles.every( key => moduleEn[key] !== '' && moduleDe[key] !== undefined && moduleDe[key] !== '' && moduleDe[key] !== moduleEn[key] ) );

	show( { tiles : [], notices : [ { text : '/_admin/dashboard/notice/mail', values : [ 'x', '1' ], link : '' }, { text : 'A text of the server', values : [], link : '' } ] } );
	check( 'a text that is no key of the module has its sentence and no title', titleOf( notices()[1] ) === null && ownText( notices()[1] ) === 'A text of the server' );
}

/** A tile that has a series is a card of its own, with its number and a line of its course, and is in no list */
function pinSeriesCards() {

	const charted = { panel : 'submissions', value : '120', label : 'Visits', kind : 'stock', series : [ 1, 3, 2, 5 ] };
	const answer = { tiles : [ charted, { panel : 'users', value : '3', label : 'Users', kind : 'stock' } ], notices : [] };
	show( answer );

	const cards = findAll( wrap, el => el.id === 'admin-dashboard-series-submissions' );
	check( 'a tile with a series is a card of its own, after the stock, with its label for a title and its number beside it', cards.length === 1 && wrap.children[wrap.children.length - 1] === cards[0] && cards[0].classList.contains( 'nino-admin-card' )
		&& findAll( cards[0], el => el.tagName === 'H2' )[0].textContent === 'Visits' && findAll( cards[0], el => el.classList.contains( 'admin-dashboard-tile-count' ) )[0].textContent === '120' );
	check( '...it draws the course as a line that only decorates, and leads to its panel', findAll( cards[0], el => el.tagName === 'SVG' ).length === 1 && findAll( cards[0], el => el.tagName === 'POLYLINE' )[0].attributes.points.split(' ').length === 4
		&& findAll( cards[0], el => el.tagName === 'A' ).length === 1 && findAll( cards[0], el => el.tagName === 'A' )[0].href === '#submissions' );
	check( '...and it is in no list: the stock holds the other tile alone', stockLines().length === 1 && findAll( wrap, el => el.id === 'admin-dashboard-stock' )[0].textContent.indexOf( 'Visits' ) === -1 );

	show( { tiles : [ Object.assign( {}, charted, { kind : 'todo', value : '5' } ) ], notices : [] } );
	check( 'a tile of the kind todo that has a series is the card too, not a row of what is to do, and the card marks it as the tile does', lines( findAll( wrap, el => el.id === 'admin-dashboard-todo' )[0] ).length === 0
		&& findAll( wrap, el => el.id === 'admin-dashboard-series-submissions' )[0].classList.contains( 'is-todo' ) );

	show( { tiles : [ Object.assign( {}, charted, { series : [] } ) ], notices : [] } );
	check( 'an empty series is none: the tile is a line of the stock', findAll( wrap, el => el.id === 'admin-dashboard-series-submissions' ).length === 0 && stockLines().length === 1 );

	show( { tiles : [ Object.assign( {}, charted, { series : [ 1, 'x', 3 ] } ) ], notices : [] } );
	const broken = findAll( wrap, el => el.id === 'admin-dashboard-series-submissions' );
	check( 'a series that holds no number is a card with the number and without a line', broken.length === 1 && findAll( broken[0], el => el.tagName === 'SVG' ).length === 0 && findAll( broken[0], el => el.classList.contains( 'admin-dashboard-tile-count' ) )[0].textContent === '120' );
}
