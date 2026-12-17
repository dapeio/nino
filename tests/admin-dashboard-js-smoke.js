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
 *	Usage: node tests/admin-dashboard-js-smoke.js
 */

'use strict';

const vm 		= require('vm');
const { check, done, fills, load, documentOf, findAll, element, shellRouter } = require( './harness.js' );

// The links the panel draws are written by the router's own codec
const codec = shellRouter();

/** The text a notice shows: its own, and the label of its link */
function notices() {
	return findAll( mount, function( el ) { return el.className === 'nino-admin-notice' } );
}

function links( notice ) {
	return findAll( notice, function( el ) { return el.tagName === 'A' } );
}

function ownText( notice ) {
	return notice.textContent;
}


// --- the words -------------------------------------------------------------

const moduleEn = fills('_admin/Nino/Modules/Dashboard/text/en_US.php');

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

const Nino = {
	admin : { router : codec.stub( { exists : codec.router.exists } ) },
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
sandbox.window = { Nino : Nino };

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

show( { tiles : [ { panel : 'users', value : '3', label : 'Users' } ], lastBackup : '2024-05-03',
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
check( 'the notices stand above the tiles', wrap.children[0].className === 'nino-admin-notice' && wrap.children[1].className === 'nino-admin-notice'
	&& wrap.children[2].id === 'admin-dashboard-tiles' );
check( '...and the tiles carry the Dashboard\'s own class, not the one of the tiles of a directory', wrap.children[2].className === 'nino-admin-stats' );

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

show( { tiles : [ { panel : 'users', value : '3', label : 'Users' } ] } );
check( 'an answer without notices draws none, and the tiles as before', notices().length === 0 && wrap.children[0].id === 'admin-dashboard-tiles' );

show( { tiles : [], notices : [] } );
check( '...an empty list the same', notices().length === 0 );

show( { tiles : [], notices : 'broken' } );
check( '...and a notices that is no list is ignored rather than thrown at', notices().length === 0 );

// --- the tile and the activity: a date is written in the one form of the workbench ----------------

show( { tiles : [], notices : [], lastBackup : '2024-05-03', recentActivity : [ '2024-05-03 10:15  admin@example.com  Upload Image /logo', 'a line that is no line of the log' ] } );
const backupTile = findAll( wrap, el => el.classList.contains('nino-admin-tile--backups') )[0];
check( 'the date of the last backup is written as the workbench writes a day, not as it is stored', backupTile !== undefined && backupTile.children[0].textContent === Nino.adminUi.dateText('2024-05-03') && backupTile.children[0].textContent !== '2024-05-03' );
show( { tiles : [], notices : [], lastBackup : null } );
check( '...and a project that has none shows a dash', findAll( wrap, el => el.classList.contains('nino-admin-tile--backups') )[0].children[0].textContent === '–' );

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
	check( 'with no area registered the dashboard opens on its notices', wrap.children[0].className === 'nino-admin-notice' && wrap.children.length === 2 );

	show( { tiles : [], notices : [], head : { first : { text : 'no one asked' } } } );
	check( '...and a head in the answer that no script registered is not drawn', wrap.children.length === 1 && wrap.children[0].id === 'admin-dashboard-tiles' );

	panel.head.add( 'first', area( 'first' ) );
	panel.head.add( 'second', area( 'second' ) );
	const answer = { tiles : [], notices : [ { text : '/_admin/dashboard/notice/mail', values : [ 'x', '1' ], link : '' } ], head : { second : { text : 'Two <b>x</b>' }, first : { text : 'One' } } };
	show( answer );
	check( 'the areas stand first, before the notices and the tiles, in the order they were registered whatever the answer\'s order', wrap.children[0].id === 'area-first' && wrap.children[1].id === 'area-second'
		&& wrap.children[2].className === 'nino-admin-notice' && wrap.children[3].id === 'admin-dashboard-tiles' );
	check( '...what the server sent is text', wrap.children[1].textContent === 'Two <b>x</b>' && wrap.children[1].children.length === 0 );

	show( Object.assign( {}, answer, { head : { second : { text : 'Only' } } } ) );
	check( 'an area the answer does not carry is not drawn', wrap.children[0].id === 'area-second' && findAll( wrap, el => el.id === 'area-first' ).length === 0 );

	show( Object.assign( {}, answer, { head : 'broken' } ) );
	check( '...and a head that is no object draws none', findAll( wrap, el => /^area-/.test( el.id ) ).length === 0 && wrap.children[0].className === 'nino-admin-notice' );

	panel.head.add( 'null', function() { return null } );
	show( Object.assign( {}, answer, { head : { 'null' : { text : 'x' }, first : { text : 'One' } } } ) );
	check( 'an area that draws nothing leaves no gap', wrap.children[0].id === 'area-first' && wrap.children[1].className === 'nino-admin-notice' );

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

	const answer = { tiles : [ { panel : 'users', value : '3', label : 'Users' } ], notices : [], head : { fine : { text : 'Fine' }, bad : { text : 'x' }, 'also-fine' : { text : 'Also' } } };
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
		check( 'an area that '+ kind+ ' leaves the others and the tiles drawn', ids.join() === 'area-fine,area-also-fine,admin-dashboard-tiles' );
		check( '...'+ ( kind === 'null' ? 'and says nothing, an area may draw none' : 'and is named in the console, by its name' ), kind === 'null' ? warned.length === 0 : warned.length === 1 && warned[0].indexOf('"bad"') !== -1 );
	} );
}


// --- the tile --------------------------------------------------------------

/** The elements of a drawn tile that carry a class */
function byClass( root, name ) {
	return findAll( root, el => el.classList.contains( name ) );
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
