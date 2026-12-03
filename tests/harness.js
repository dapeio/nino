/**
 *	Nino
 *	harness.js		The shared half of the JavaScript smoke tests: check() and
 *								the summary line, the readers of a source file and of the
 *								fills of a text file, and the element stand-in the panel
 *								suites draw their screens in. Every *-js-smoke.js loads
 *								this instead of carrying the same few lines itself;
 *								harness.php is its PHP counterpart.
 *
 *								It is not a test: the CI loop runs tests/*-js-smoke.js,
 *								and this file does not match that.
 *
 *								A suite takes what it uses, check()s away and ends with
 *								done():
 *
 *									const { check, done, element } = require( './harness.js' );
 *
 *									check( label, condition )			One assertion, one line of output
 *									done()								The summary line, and the exit status
 *									source( relative )					The text of a file of the checkout
 *									fills( relative )					The [[/key]] => 'value' lines of a text file
 *									load( relative, context, filename )	A script of the checkout, run in a context
 *									classList( el, initial )			A class list over a Set, one with className
 *									element( tag )						An element stand-in: tree, listeners, matcher, isConnected, toggleAttribute
 *									findAll( root, predicate )			Every descendant the predicate accepts
 *									fire( el, name, event )				Calls the listeners of an event
 *									matches( el, selector )				Whether an element answers a selector
 *									documentOf( mount )					A document stand-in over one mount element
 *									shellRouter( structure )			The real router of the workbench shell over a page that has the panels and tabs of the structure, a history that is numbered
 *									adminPage()						The building blocks and the real shell (router, registry of unsaved input) in one page of dialogs that open modally
 *									addressFixture()					The table both languages write addresses by: tests/fixtures/addresses.json
 *
 *	Usage: require it from tests/<name>-js-smoke.js and run that with node.
 */

/* global setImmediate */

'use strict';

const fs = require('fs');
const path = require('path');
const vm = require('vm');

const started = Date.now();

let checks = 0;
let failures = 0;

// Whether done() has printed the summary
let summed = false;

// The element that has the focus: one in the whole suite, as a page has one -
// a suite that builds several pages shares it, so a focus() in one page takes
// the focus from an element of another
let inFocus = null;


// --- the verdict -----------------------------------------------------------

/**
 *	One assertion, one line of output. Only true passes: a truthy value that
 *	is no boolean is a condition written wrongly, not a pass
 *
 *	@param		{string}	label
 *	@param		{boolean}	condition
 *
 *	@return		{void}
 */
function check( label, condition ) {
	checks++;
	if( condition === true ) {
		console.log( '  ok  - '+ label );
		return;
	}
	failures++;
	console.log( 'FAIL  - '+ label );
}

/**
 *	Print the summary and set the exit status: 0 when every check passed. The
 *	status is set and not exited with, so that what the suite still has queued
 *	runs; a suite whose script leaves a timer behind that it must not wait for
 *	ends with process.exit() after this
 *
 *	@return		{void}
 */
function done() {
	const seconds = ( ( Date.now() - started ) / 1000 ).toFixed( 1 );
	console.log( '\n'+ checks+ ' checks, '+ failures+ ' failed, '+ seconds+ 's' );
	summed = true;
	process.exitCode = failures === 0 ? 0 : 1;
}

/**
 *	A suite that ends before its end is a failed check, with the line of the suite it ended at, and the summary follows: a throw - a check
 *	reads a request the script never sent - or a promise left rejected would otherwise end the run in a stack with no FAIL line and no
 *	count. The status is 1, set before anything is printed. A suite that waits for something that never comes, or exits before done(),
 *	is told by the listener of the exit event below, where a check has run
 *
 *	The work is done when the other listeners of the event have run: a suite that has a listener of its own, which counts the throw and
 *	prints the summary, is not counted a second time, and its summary stays the only one. A throw after the summary is a FAIL line
 *	and the status, no second summary
 *
 *	@param		{*}				error
 *	@param		{string}	[origin]		'unhandledRejection' for a promise
 *
 *	@return		{void}
 */
function stopped( error, origin ) {
	process.exitCode = 1;
	const after = summed;
	setImmediate( function() {
		process.exitCode = 1;
		if( after === false && summed === true )
			return;
		try {
			const stack = String( error?.stack ?? '' );
			const at = /[\w.-]+-smoke\.js:\d+/.exec( stack );
			const message = String( error?.message ?? error ).replace( /\s+/g, ' ' ).slice( 0, 160 );
			check( 'the suite runs to its end - it '+ ( origin === 'unhandledRejection' ? 'left a promise rejected: "' : 'threw "' )+ message+ '"'+ ( at !== null ? ' at '+ at[0] : '' ), false );
			if( after === false )
				done();
		}
		catch( problem ) {
			process.exitCode = 1;
		}
	} );
}

process.on( 'uncaughtException', stopped );

// A suite that ends with no summary after a check has run - it waits for what never comes, or exits before done() - fails a check and gets its
// summary. A process that ran no check is no suite that was cut short (a script that uses this file as a library, a suite that refuses to start
// and exits with its own status and sentence): it gets no line, and its status stays. A status the process set itself, other than 0, stays too
process.on( 'exit', function() {
	if( summed === true || checks === 0 )
		return;
	const own = Number( process.exitCode ) || 0;
	try {
		check( 'the suite runs to its end - it ended without reaching done()', false );
		done();
	}
	catch( problem ) {
		// The status is set below, whatever could not be written
	}
	process.exitCode = own !== 0 ? own : 1;
} );


// --- the files -------------------------------------------------------------

/**
 *	The text of a file of the checkout, by its path from the checkout root:
 *	the directory above tests/, where this file is, wherever the suite is
 *	run from. A file that is not there throws
 *
 *	@param		{string}	relative		A path from the checkout root, eg. '_admin/assets/Nino.admin.js'
 *
 *	@return		{string}							Its text
 */
function source( relative ) {
	return fs.readFileSync( path.join( __dirname, '..', relative ), 'utf8' );
}

/**
 *	The fills of one text file, key => value - enough of the php to read
 *	a `'[[/key]]' => 'value',` line, with the two escapes a single-quoted
 *	string has, \' and \\
 *
 *	@param		{string}	relative		A path from the checkout root
 *
 *	@return		{Object}
 */
function fills( relative ) {
	const map = {};
	const re = /'\[\[(\/[^\]]+)\]\]'\s*=>\s*'((?:[^'\\]|\\.)*)'/g;
	const text = source( relative );
	let match;
	while( ( match = re.exec( text ) ) )
		map[match[1]] = match[2].replace( /\\(['\\])/g, '$1' );
	return map;
}

/**
 *	Run a script of the checkout in a context, the way a browser runs it
 *
 *	@param		{string}	relative		A path from the checkout root
 *	@param		{Object}	context			A vm.createContext() context
 *	@param		{string}	filename		What a stack trace calls it, the file's name by default
 *
 *	@return		{*}
 */
function load( relative, context, filename ) {
	return vm.runInContext( source( relative ), context, { filename : filename || path.basename( relative ) } );
}


// --- an element stand-in: enough tree to find things in --------------------

/**
 *	The class list of an element, over a Set. Given an element it is a view of
 *	its className, so a class assigned there and a class added here are one
 *	list, as in a page, and every change is written back to className; without
 *	one it holds the classes itself (a body, a card). has() is the Set's own
 *	name for contains()
 *
 *	@param		{Object|null}	el				The element it belongs to
 *	@param		{string[]}		initial		The classes it starts with
 *
 *	@return		{Object}
 */
function classList( el, initial ) {

	const held = new Set( initial || [] );

	if( el && initial )
		el.className = [ ...held ].join(' ');

	const values = function() { return el ? new Set( String( el.className ).split(/\s+/).filter( Boolean ) ) : held };
	const write = function( set ) { if( el ) el.className = [ ...set ].join(' ') };

	const list = {
		add : function( value ) { const set = values(); set.add( value ); write( set ) },
		remove : function( value ) { const set = values(); set.delete( value ); write( set ) },
		contains : function( value ) { return values().has( value ) },
		toggle : function( value, force ) {
			const set = values();
			if( force === undefined ? set.has( value ) === false : Boolean( force ) )
				set.add( value );
			else
				set.delete( value );
			write( set );
			return set.has( value );
		},
	};
	list.has = list.contains;

	return list;
}

/**
 *	@param		{string}	name				A data-* attribute, eg. 'data-original-key'
 *
 *	@return		{string}							The key of its dataset entry, 'originalKey'
 */
function datasetKey( name ) {
	return name.slice( 5 ).replace( /-([a-z])/g, function( match, letter ) { return letter.toUpperCase() } );
}

/**
 *	Whether an element answers a selector: a tag, #id, .class (several), [name]
 *	or [name="value"] - alone or one after the other, as in input.wide[name="x"] -
 *	and a comma list of those. A data-* attribute is read from the dataset as
 *	well. No combinators: a suite that needs a descendant selector asks with
 *	findAll() or keeps a matcher of its own. Whatever else a selector holds - a
 *	combinator, :not(), a value without quotes - makes its part match nothing,
 *	without a word: a query that finds nothing may be one the stand-in cannot read
 *
 *	@param		{Object}	el
 *	@param		{string}	selector
 *
 *	@return		{boolean}
 */
function matches( el, selector ) {
	return selector.split(',').some( function( part ) {
		part = part.trim();
		const token = /([a-z][a-z0-9-]*|\*)|#([\w-]+)|\.([\w-]+)|\[([\w-]+)(?:="([^"]*)")?\]/iy;
		let at = 0;
		while( at < part.length ) {
			token.lastIndex = at;
			const found = token.exec( part );
			if( found === null )
				return false;
			at = token.lastIndex;
			if( found[1] !== undefined && found[1] !== '*' && el.tagName !== found[1].toUpperCase() )
				return false;
			if( found[2] !== undefined && el.id !== found[2] )
				return false;
			if( found[3] !== undefined && String( el.className ).split(/\s+/).indexOf( found[3] ) === -1 )
				return false;
			if( found[4] !== undefined ) {
				const own = found[4] in el.attributes ? el.attributes[found[4]] : undefined;
				const data = found[4].indexOf('data-') === 0 ? el.dataset[datasetKey( found[4] )] : undefined;
				const value = own !== undefined ? own : data;
				if( value === undefined || ( found[5] !== undefined && value !== found[5] ) )
					return false;
			}
		}
		return part !== '';
	} );
}

/**
 *	Every descendant of an element stand-in that a predicate accepts: the
 *	tree walked through children, depth first. The root itself is not asked
 *
 *	@param		{Object}		root
 *	@param		{Function}	predicate		Called with each descendant; true keeps it
 *
 *	@return		{Object[]}								The descendants it kept, depth first
 */
function findAll( root, predicate ) {
	const found = [];
	( function walk( node ) {
		( node.children || [] ).forEach( function( child ) {
			if( predicate( child ) === true )
				found.push( child );
			walk( child );
		} );
	} )( root );
	return found;
}

/**
 *	Call the listeners an element holds for an event, the way a page would:
 *	each one with the element as `this` and an event that names its type and
 *	its target and can be prevented and stopped, plus whatever `event` adds -
 *	a key, or a target further down. Tolerates a control that is not on
 *	screen, so that a panel that threw its own buttons away reports as failed
 *	checks rather than as a crashed test
 *
 *	@param		{Object|null}	el
 *	@param		{string}			name			The event, eg. 'click'
 *	@param		{Object}			event
 *
 *	@return		{void}
 */
function fire( el, name, event ) {
	if( el === null || el === undefined )
		return;
	( el.listeners[name] || [] ).slice().forEach( function( fn ) {
		fn.call( el, Object.assign( { type : name, preventDefault : function() {}, stopPropagation : function() {}, target : el }, event ) );
	} );
}

/**
 *	A listener that takes itself off once it has run
 *
 *	@param		{Object}		el
 *	@param		{string}		name
 *	@param		{Function}	fn
 *
 *	@return		{Function}
 */
function once( el, name, fn ) {
	const wrapper = function( event ) {
		el.removeEventListener( name, wrapper );
		return fn.call( this, event );
	};
	wrapper.listener = fn;
	return wrapper;
}

/**
 *	What is an attribute and a property in one: id, class and a data-* entry.
 *	Null takes it off again
 *
 *	@param		{Object}				el
 *	@param		{string}				name			The attribute
 *	@param		{string|null}		value
 *
 *	@return		{void}
 */
function reflect( el, name, value ) {
	if( name === 'id' )
		el.id = value ?? '';
	else if( name === 'class' )
		el.className = value ?? '';
	else if( name === 'inert' )
		el.inert = value !== null;
	else if( name.indexOf('data-') === 0 && value === null )
		delete el.dataset[datasetKey( name )];
	else if( name.indexOf('data-') === 0 )
		el.dataset[datasetKey( name )] = value;
}

/**
 *	One element: what a panel script reads and writes of one, a tree to put it
 *	in and a matcher to find it again. A text node is one of these too -
 *	element('#text')
 *
 *	@param		{string}	tag
 *
 *	@return		{Object}
 */
const markupWrites = [];

function element( tag ) {

	const el = {
		tagName : String( tag ).toUpperCase(),
		nodeType : 1,
		className : '',
		textContent : '',
		type : '',
		id : '',
		href : '',
		title : '',
		placeholder : '',
		src : '',
		maxLength : -1,
		rows : 0,
		checked : false,
		selected : false,
		disabled : false,
		hidden : false,
		inert : false,
		tabIndex : 0,
		focused : false,
		selectionStart : 0,
		selectionEnd : 0,
		// Nothing overflows in a document that has no layout, so a script that asks
		// whether a box does - the "expand" hint of a card - is told no, which is
		// the honest answer for a stand-in
		scrollHeight : 0,
		clientHeight : 0,
		// A custom property is set with setProperty() and read back under its name
		style : { setProperty : function( name, value ) { this[name] = String( value ) } },
		dataset : {},
		attributes : {},
		children : [],
		listeners : {},
		// The options the last listener of each event was added with
		listenerOptions : {},
		parentNode : null,
		appendChild : function( child ) { child.parentNode = el; child.removed = false; el.children.push( child ); return child },
		removeChild : function( child ) {
			const at = el.children.indexOf( child );
			if( at !== -1 )
				el.children.splice( at, 1 );
			child.parentNode = null;
			child.removed = true;
			return child;
		},
		insertBefore : function( child, reference ) {
			const at = reference ? el.children.indexOf( reference ) : -1;
			child.parentNode = el;
			child.removed = false;
			if( at === -1 )
				el.children.push( child );
			else
				el.children.splice( at, 0, child );
			return child;
		},
		insertAdjacentElement : function( where, child ) {
			if( where !== 'afterend' )
				throw new Error( 'only afterend is stood in for' );
			// A node is in one place: put somewhere else, it leaves the one it was in
			if( child.parentNode !== null )
				child.parentNode.removeChild( child );
			child.parentNode = el.parentNode;
			child.removed = false;
			el.parentNode.children.splice( el.parentNode.children.indexOf( el ) + 1, 0, child );
			return child;
		},
		after : function( node ) { el.insertAdjacentElement( 'afterend', node ) },
		replaceWith : function( other ) {
			el.parentNode.children[ el.parentNode.children.indexOf( el ) ] = other;
			other.parentNode = el.parentNode;
			other.removed = false;
			el.parentNode = null;
			el.removed = true;
		},
		remove : function() { if( el.parentNode !== null ) el.parentNode.removeChild( el ) },
		setAttribute : function( name, value ) {
			el.attributes[name] = String( value );
			reflect( el, name, String( value ) );
		},
		getAttribute : function( name ) { return el.attributes[name] ?? null },
		hasAttribute : function( name ) { return name in el.attributes },
		toggleAttribute : function( name, force ) {
			const on = force === undefined ? !( name in el.attributes ) : force === true;
			if( on === true )
				el.setAttribute( name, '' );
			else
				el.removeAttribute( name );
			return on;
		},
		removeAttribute : function( name ) {
			delete el.attributes[name];
			reflect( el, name, null );
		},
		addEventListener : function( name, fn, options ) {
			el.listeners[name] = el.listeners[name] || [];
			el.listeners[name].push( options && options.once === true ? once( el, name, fn ) : fn );
			el.listenerOptions[name] = options;
		},
		removeEventListener : function( name, fn ) {
			const list = el.listeners[name] || [];
			const at = list.findIndex( function( held ) { return held === fn || held.listener === fn } );
			if( at !== -1 )
				list.splice( at, 1 );
		},
		// An event goes from its target up through the parents when it bubbles, as in a page
		dispatchEvent : function( event ) {
			for( let node = el; node !== null; node = event.bubbles === true ? node.parentNode : null )
				fire( node, event.type, Object.assign( {}, event, { target : el } ) );
			return true;
		},
		querySelector : function( selector ) { return el.querySelectorAll( selector )[0] ?? null },
		// ':scope > ' in front of a selector limits the question to the children: how the panel head is asked for
		querySelectorAll : function( selector ) {
			if( selector.indexOf(':scope > ') === 0 )
				return el.children.filter( function( child ) { return matches( child, selector.slice( 9 ) ) } );
			return findAll( el, function( node ) { return matches( node, selector ) } );
		},
		// Whether a node is this element or below it - and still held by its parent: a node that innerHTML emptied away keeps its parentNode here, and is not inside in a page
		contains : function( node ) {
			for( let held = node; held !== null && held !== undefined; held = held.parentNode ) {
				if( held === el )
					return true;
				if( held.parentNode !== null && held.parentNode !== undefined && held.parentNode.children.indexOf( held ) === -1 )
					return false;
			}
			return false;
		},
		matches : function( selector ) { return matches( el, selector ) },
		closest : function( selector ) {
			for( let node = el; node !== null; node = node.parentNode )
				if( matches( node, selector ) )
					return node;
			return null;
		},
		// Taking the focus takes it from the element that had it
		focus : function() {
			if( inFocus !== null && inFocus !== el )
				inFocus.focused = false;
			inFocus = el;
			el.focused = true;
		},
		blur : function() {
			el.focused = false;
			if( inFocus === el )
				inFocus = null;
		},
		click : function() { fire( el, 'click' ) },
		setSelectionRange : function( start, end ) {
			el.selectionStart = start;
			el.selectionEnd = end;
		},
		// Nothing to select in a document that has no layout; a script that selects the text of a field before it copies it (Nino.clipboard()) is let through
		select : function() {},
	};

	el.classList = classList( el );

	/*	The `control` of a label is built in and can only be read: the assignment is dropped without a word (an error in strict mode), whatever a block
		meant by it. With a `for` it is the element of that id - and only when the label hangs somewhere, where a page can look for the id (a label
		that is not in the page yet answers null); without one, the first element in it that can be labelled; and none, null	*/
	if( el.tagName === 'LABEL' )
		Object.defineProperty( el, 'control', {
			enumerable : true,
			configurable : true,
			get : function() {

				const labelable = function( node ) { return [ 'SELECT', 'TEXTAREA', 'BUTTON', 'METER', 'OUTPUT', 'PROGRESS' ].indexOf( node.tagName ) !== -1 || ( node.tagName === 'INPUT' && node.type !== 'hidden' ) };

				if( 'for' in el.attributes ) {

					if( el.parentNode === null )
						return null;

					let root = el;

					while( root.parentNode !== null )
						root = root.parentNode;

					const found = findAll( root, function( node ) { return node.id === el.attributes['for'] } )[0];

					return found !== undefined && labelable( found ) ? found : null;
				}

				return findAll( el, function( node ) { return node !== el && labelable( node ) } )[0] ?? null;
			},
		} );

	// A control's value is always a string in a browser, whatever was assigned;
	// an option that was given none reads its text, and a select reads its
	// selected option's - the first one that can be chosen when none is
	// selected, but for an assignment that matched no option: that leaves none
	// selected, and the value empty, until the options change
	let held = null;
	let unmatched = null;
	Object.defineProperty( el, 'value', {
		enumerable : true,
		configurable : true,
		get : function() {
			if( el.tagName !== 'SELECT' )
				return held ?? ( el.tagName === 'OPTION' ? String( el.textContent ) : '' );
			const unchanged = unmatched !== null && unmatched.length === el.children.length && unmatched.every( function( option, at ) { return option === el.children[at] } );
			const chosen = el.children.filter( function( option ) { return option.selected === true } ).pop() ?? ( unchanged ? undefined : el.children.find( function( option ) { return option.disabled !== true } ) );
			return chosen === undefined ? '' : chosen.value;
		},
		set : function( next ) {
			if( el.tagName !== 'SELECT' ) {
				held = String( next );
				return;
			}
			el.children.forEach( function( option ) { option.selected = option.value === String( next ) } );
			unmatched = el.children.some( function( option ) { return option.selected === true } ) ? null : el.children.slice();
		},
	} );

	// In the page unless it, or an element above it, was taken out of its parent -
	// removed, replaced, or emptied away by an innerHTML assignment. One that was
	// never put anywhere is as much a root as a mount is: there is no document
	// node to ask
	Object.defineProperty( el, 'isConnected', {
		get : function() {
			for( let node = el; node !== null; node = node.parentNode )
				if( node.removed === true || ( node.parentNode !== null && node.parentNode.children.indexOf( node ) === -1 ) )
					return false;
			return true;
		},
	} );

	// Assigning innerHTML empties the element; the markup itself is not parsed, but every assignment of something is written down in markupWrites,
	// for a suite that holds that what a person typed is never written as markup
	Object.defineProperty( el, 'innerHTML', {
		get : function() { return '' },
		set : function( html ) {
			if( String( html ) !== '' )
				markupWrites.push( { tag : el.tagName, html : String( html ) } );
			el.children.length = 0;
		},
	} );

	Object.defineProperty( el, 'firstChild', { get : function() { return el.children[0] ?? null } } );

	return el;
}

/**
 *	A document over one mount element: createElement() is element(),
 *	createTextNode() makes a text node of one (see element()) that holds the
 *	text, getElementById() finds the mount, or what is drawn under it, and the
 *	queries run over the mount. No root, no body, nothing in focus
 *
 *	@param		{Object}	mount
 *
 *	@return		{Object}
 */
function documentOf( mount ) {
	return {
		createElement : element,
		// An icon is an svg: the namespace is not drawn, the element is the tag's
		createElementNS : function( space, tag ) { return element( tag ) },
		createTextNode : function( text ) { return Object.assign( element('#text'), { textContent : String( text ) } ) },
		getElementById : function( id ) {
			return mount.id === id ? mount : ( findAll( mount, function( el ) { return el.id === id } )[0] ?? null );
		},
		querySelector : function( selector ) { return mount.querySelector( selector ) },
		querySelectorAll : function( selector ) { return mount.querySelectorAll( selector ) },
		documentElement : null,
		body : null,
		activeElement : null,
	};
}

// --- the router of the workbench shell, for the suites that write addresses --

/**
 *	The structure of the workbench as the shell renders it, which tests/fixtures/addresses.json
 *	holds: panel => [ [ screen, tab ], ... ], an empty list for a panel with no tabs
 *
 *	@return		{Object}
 */
function addressFixture() {
	return JSON.parse( source( 'tests/fixtures/addresses.json' ) );
}

/**
 *	The real router (_admin/assets/script.js) over a page stand-in that has the panes
 *	of a structure, a location and a history that numbers its entries. A suite that
 *	writes addresses takes its codec from here instead of writing one of its own:
 *	href() is what the router writes, read() reads an address as the router does,
 *	and check() writes a state and reads it back - a state a panel wrote that does
 *	not come back as the same screen and the same parts is in `mismatches`
 *
 *	@param		{Object}	[structure]		panel => [ [ screen, tab ], ... ]; the structure of the fixture where left out
 *
 *	@return		{Object}							{ router, box, entries, states, panes, index, mismatches, written, href, read, check, show, stub }
 */
function shellRouter( structure ) {

	structure = structure ?? addressFixture().structure;

	const panes = Object.keys( structure ).map( function( panel ) {
		const tabs = structure[panel].map( function( tab ) { return { dataset : { tab : tab[0], addressTab : tab[1] } } } );
		return { dataset : { panel : panel }, querySelectorAll : function() { return tabs } };
	} );
	const ids = new Set( [ 'admin-page-wrap' ] );

	Object.keys( structure ).forEach( function( panel ) {
		ids.add( 'admin-content-'+ panel );
		structure[panel].forEach( function( tab ) { ids.add( 'admin-tab-'+ tab[0] ) } );
	} );

	let on = '';
	const wrap = { classList : { contains : function( name ) { return name === 'show-'+ on } } };
	const entries = [ '' ];
	const states = [ null ];
	let at = 0;

	const box = {
		console : console,
		location : { hash : '' },
		history : {
			went : [],
			states : states,
			get state() { return states[at] },
			pushState : function( state, title, url ) { entries.splice( at + 1 ); states.splice( at + 1 ); entries.push( url ); states.push( state ); at++; box.location.hash = url },
			replaceState : function( state, title, url ) { if( url !== undefined ) { entries[at] = url; box.location.hash = url } states[at] = state },
			go : function( delta ) { this.went.push( delta ) },
		},
		document : {
			documentElement : null,
			body : null,
			getElementById : function( id ) { return id === 'admin-page-wrap' ? wrap : ( ids.has( id ) ? {} : null ) },
			querySelectorAll : function( selector ) { return selector === '#admin-content-wrap > [data-panel]' ? panes : [] },
		},
	};

	box.window = box;
	box.Nino = { events : { bindCallback : function() {} } };

	load( '_admin/assets/script.js', vm.createContext( box ) );

	const router = box.Nino.admin.router;
	const out = { router, box, entries, states, panes, mismatches : [], written : [], index : function() { return at } };

	// The screen on show: what set() and go() ask of the page before they write
	out.show = function( screen ) { on = screen };

	out.href = function( screen, parts ) { return router.href( screen, parts ) };
	// The parts of an address as the router reads them, for a suite that feeds a panel what the address says: a string that is
	// an at sign and a lowercase word is the word, any other string a key, and { key : '@new' } the key that reads like the word
	out.parts = function() {
		const items = Array.from( arguments ).map( item => typeof item === 'object' ? item.key : ( /^@[a-z][a-z0-9-]*$/.test( item ) === true ? router.word( item.slice( 1 ) ) : item ) );
		return out.read( router.href( 'dashboard', items ) ).parts;
	};
	out.word = function( name ) { return router.word( name ) };
	out.wordOf = function( parts, at ) { return router.wordOf( parts, at ) };
	out.isWord = function( parts, at, name ) { return router.isWord( parts, at, name ) };

	// An address read as the router reads it, whatever the bar shows
	out.read = function( hash ) {
		const was = box.location.hash;
		box.location.hash = hash;
		try {
			return router.current();
		} finally {
			box.location.hash = was;
		}
	};

	// A state written and read back
	out.check = function( screen, parts ) {

		const hash = router.href( screen, parts );
		const back = out.read( hash );
		// A word is written as an object (router.word()) and read back as a part that says it is one
		const isWord = part => typeof part === 'object' && part !== null;
		const expected = ( parts ?? [] ).map( part => isWord( part ) === true ? part.word : String( part ) );
		const same = back.panel === screen && back.known === true && JSON.stringify( back.parts ) === JSON.stringify( expected )
			&& JSON.stringify( back.parts.words ) === JSON.stringify( ( parts ?? [] ).map( isWord ) );

		out.written.push( { screen, parts, hash } );

		if( same === false )
			out.mismatches.push( { screen, parts, hash, back } );

		return hash;
	};

	// The router a panel suite hands the panel: it writes through the codec - so that every state the panel
	// writes, and every link it draws, is checked to be read back - and answers what `extras` replaces
	out.stub = function( extras ) {
		return Object.assign( {
			go : function( screen, parts ) { out.check( screen, parts ) },
			set : function( screen, parts ) { out.check( screen, parts ) },
			href : function( screen, parts ) { return out.check( screen, parts ) },
			current : function() { return { panel : '', parts : [], known : false } },
			word : function( name ) { return router.word( name ) },
			wordOf : function( parts, at ) { return router.wordOf( parts, at ) },
			isWord : function( parts, at, name ) { return router.isWord( parts, at, name ) },
			leave : function( names, leaving, proceed ) { proceed() },
		}, extras );
	};

	return out;
}


// --- the workbench page: the building blocks and the real shell over one document -------------

/**
 *	The workbench of a page, in one context: Nino.admin.js (the building blocks), script.js (the real router and the real registry of
 *	unsaved input) and a document whose dialogs open modally and close the way a browser's do, over a location and a history that
 *	number their entries as the shell's do. What a suite of the building blocks that write addresses and ask before input is lost
 *	needs, so that it holds the blocks to the very router and registry the panels use. The words are the keys themselves
 *
 *	@param		{Object}		[structure]		panel => [ [ screen, tab ], ... ] as in shellRouter(); the fixture's where left out
 *	@param		{Object}		[options]			{ screen } the screen on show
 *
 *	@return		{Object}									{ ui, admin, router, dirty, Nino, box, context, doc, page, body, dialogs, entries, went, hash(), back(), forward(), index(), hashchange(), runTimers(), show( screen ) }
 */
function adminPage( structure, options ) {

	structure = structure ?? addressFixture().structure;
	options = options ?? {};

	const page = element('div');
	const doc = documentOf( page );
	const dialogs = [];
	const ids = new Set( [ 'admin-page-wrap' ] );
	const panes = Object.keys( structure ).map( function( panel ) {
		ids.add( 'admin-content-'+ panel );
		const tabs = structure[panel].map( function( tab ) { ids.add( 'admin-tab-'+ tab[0] ); return { dataset : { tab : tab[0], addressTab : tab[1] } } } );
		return { dataset : { panel : panel }, querySelectorAll : function() { return tabs } };
	} );

	let on = options.screen ?? '';
	const wrap = Object.assign( element('div'), { classList : { contains : function( name ) { return name === 'show-'+ on }, add : function() {}, remove : function() {}, toggle : function() {} } } );
	wrap.id = 'admin-page-wrap';
	page.appendChild( wrap );

	const entries = [ '' ];
	const states = [ null ];
	let at = 0;
	const went = [];
	const timerIds = new Map();
	let lastTimer = 0;

	const box = {
		console : console,
		location : { hash : '' },
		history : {
			get state() { return states[at] },
			pushState : function( state, title, url ) { entries.splice( at + 1 ); states.splice( at + 1 ); entries.push( url ); states.push( state ); at++; box.location.hash = url },
			replaceState : function( state, title, url ) { if( url !== undefined ) { entries[at] = url; box.location.hash = url } states[at] = state },
			go : function( delta ) { went.push( delta ) },
		},
		document : doc,
		matchMedia : function() { return { matches : false } },
		// A timer is kept and run by the suite that asks for it, never by the clock
		timers : [],
		// A timer that was cleared is not run: it leaves the list under the number setTimeout() gave it
		setTimeout : function( fn ) { const id = ++lastTimer; box.timers.push( fn ); timerIds.set( id, fn ); return id },
		clearTimeout : function( id ) {
			const fn = timerIds.get( id );
			timerIds.delete( id );
			if( fn !== undefined && box.timers.indexOf( fn ) !== -1 )
				box.timers.splice( box.timers.indexOf( fn ), 1 );
		},
		listeners : [],
		addEventListener : function( name, fn ) { if( name === 'hashchange' ) box.listeners.push( fn ) },
		removeEventListener : function( name, fn ) { const at = box.listeners.indexOf( fn ); if( at !== -1 ) box.listeners.splice( at, 1 ) },
	};

	box.window = box;

	const baseGet = doc.getElementById;
	doc.getElementById = function( id ) { return id === 'admin-page-wrap' ? wrap : ( ids.has( id ) ? {} : baseGet( id ) ) };
	const baseAll = doc.querySelectorAll;
	doc.querySelectorAll = function( selector ) { return selector === '#admin-content-wrap > [data-panel]' ? panes : baseAll( selector ) };
	doc.body = element('body');
	doc.documentElement = { lang : 'en' };
	// The element that has the focus, as the page has it: one that was taken out of the page has lost it, and the page has no element in focus
	Object.defineProperty( doc, 'activeElement', { get : function() { return inFocus !== null && inFocus.isConnected === false ? null : inFocus }, configurable : true } );
	doc.createElement = function( tag ) {
		const created = element( tag );
		if( tag === 'dialog' ) {
			created.open = false;
			created.showModal = function() { created.open = true; created.modal = true };
			created.show = function() { created.open = true; created.modal = false };
			created.close = function() { created.open = false; fire( created, 'close' ) };
			dialogs.push( created );
		}
		return created;
	};

	const Nino = { events : { bindCallback : function() {} }, content : { getText : function( key ) { return key } } };

	box.Nino = Nino;

	const context = vm.createContext( box );

	load( '_admin/assets/script.js', context );
	load( '_admin/assets/Nino.admin.js', context );

	// The browser's own move through the history: the address the entry holds, written as the browser does - and the number of the entry the shell reads back
	const step = function( to ) {

		at = to;
		box.location.hash = entries[at];
	};

	return {
		ui : Nino.adminUi, admin : Nino.admin, router : Nino.admin.router, dirty : Nino.admin.dirty, Nino : Nino, box : box, context : context, doc : doc, page : page, body : doc.body, dialogs : dialogs, entries : entries, went : went,
		hash : function() { return box.location.hash },
		show : function( screen ) { on = screen },
		// Back and Forward: the entry the browser moves to is what the address says. The shell answers it with arrive() and its panels' showCurrent(); a suite calls those itself
		back : function() { step( Math.max( 0, at - 1 ) ) },
		forward : function() { step( Math.min( entries.length - 1, at + 1 ) ) },
		index : function() { return at },
		// The browser's event for an address that changed (typed, followed, Back, Forward): what listens to it hears it
		// The timers that were set, run now - in the order they were set
		runTimers : function() { const due = box.timers.splice( 0 ); due.forEach( function( fn ) { fn() } ) },
		hashchange : function() { box.listeners.slice().forEach( function( fn ) { fn( { type : 'hashchange' } ) } ) },
	};
}

module.exports = { markupWrites, check, done, source, fills, load, classList, element, findAll, fire, matches, documentOf, shellRouter, adminPage, addressFixture };
