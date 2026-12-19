# The Workbench Interface

The rules every screen of the workbench keeps: the kernel's panels, the panels of a feature, the setup wizard and the recovery page. Their aim is one sentence - **the same task looks the same, is called the same and behaves the same wherever it is done.** What a screen is built from is in the [panel recipe](recipes/admin-panel.md) ("Designing an admin frontend" is the reference of the classes and `Nino.adminUi.*` blocks); this chapter says which of them a screen uses for which task, and what it must not build itself.

The words **MUST**, **MUST NOT** and **SHOULD** are normative, as in the [agent guide](../AGENTS.md). A panel that is changed is brought to every rule of this chapter, its stylesheet included, in the same change; a panel that is new keeps them from its first line. The [checklist](#checklist) at the end is the review of a view.

## Principles

1. **One task, one block.** What the kernel has as a block (`Nino.adminUi.*`, a `.nino-admin-*` class) a panel does not build itself, not even "nearly the same". Where a block is missing it is added to the kernel, not to the panel.
2. **Every view has the same build:** head, context bar, content, bar - or, for a work surface, head or context bar, surface, bar. Each part has one place for each thing - the way back at the top left, the main button at the bottom right, delete at the bottom left; in a dialog what goes back stands at the left of its row and the main answer at the far right ([Anatomy](#anatomy-of-a-view), [Dialogs](#dialogs)).
3. **One way of saving per view:** a form with Save in the bar, a work surface with its save bar, or an immediate action with its answer as a toast - never mixed ([Saving](#saving)).
4. **Words from the list.** The same thing has the same name everywhere; a button says what it does; no raw key stands without a word before it ([Words](#words)).
5. **Nothing is lost silently, nothing is asked twice.** Unsaved input reports to the shell; a question is asked by the table of levels; where there is an undo, it replaces the question ([Dialogs](#dialogs)).
6. **The keyboard, 390 px, light and dark belong to the task.** Targets are at least 24 px, text at least 12 px, contrast at least 4.5 : 1, the page never scrolls sideways, the focus is visible, and nothing means something by colour alone.

## Anatomy of a view

A view has one of two forms. A list or a form has a head and its content is one column; a work surface fills the height, and has the head of its pane over it where it is a screen of a panel with tabs (Design, the Theme lab) - a surface that has none has the context bar over it.

```
A view with a head
head ─────────── title · tabs (first level) ························ ? ┐  Nino.adminUi.panelHead()
context bar ──── ‹ Back to …   [tools of the view]                      ┤  Nino.adminUi.contextBar()
content          one column; a form in it ends at 62 rem, or split()    │
bar ──────────── [Delete thing] [Import] [● Changed]   line  [Side] [Main]  ┤  actionBar() / listActions() / saveBar()

A work surface with a head
head ─────────── title · tabs (first level) ························ ? ┐  Nino.adminUi.panelHead()
surface          [settings] │ Preview  [Shows] [Width]  [reload]       ┤  split( { fill, tools } ), one scroll bar for each column
                            │ [the preview]                             │
bar ──────────── [● Changed] line   [Undo] [Redo] [Save]               ┘  saveBar()

A level under such a surface, and a work surface with no head
context bar ──── Panel · ‹ Back to …  Name  code [icons]   [tools]  ?   ┐  contextBar( { back, title, code, icons, tools } )
surface          [outline] [settings] [preview]                         ┤  split( { fill, aside } ), one scroll bar for each column
bar ──────────── [● Changed] line   [Undo] [Redo] [Save]               ┘  saveBar()
```

The bar at the foot of a form ends its buttons where the form ends: from 64 rem on, in a view whose form is at its widest (62 rem), the ground of the bar still runs across the whole width, but the main button stands at the right edge of the cards, not at the edge of the screen; where the form fills its column and on a phone the bar is as it is. A bar is a child of its form, so a panel does nothing for it. The row of a dialog has two parts: what goes back at the left, the further answers and the main answer at the right ([Dialogs](#dialogs)).

The bars lie over the edge of what scrolls: the context bar at the head of the pane, the bar at the foot, and - below 64 rem, in the setup wizard too, where from 64 rem on the rail is a column at the side - the rail as a bar over the whole width at the head of the page. A field that the Tab key, `focus()` or a refused save brings into view is scrolled clear of them: the scroller keeps free the height of the rail where it sticks to the head and of the highest bar fixed to the foot, which the page measures (`Nino.adminUi.keepClear()`), and a view sets no padding of its own for it.

| Part | Rule | Block |
|---|---|---|
| Head | A list or form view has the head with the panel's title and the "?" of its manual - the Dashboard too. The tabs of the first level stand in the head and nowhere else. A count at a tab is a badge, not a part of the word. | `panelHead()`, `tabBadge()` |
| Work surface | A work surface - a draft with a preview that is saved as a whole - uses the whole height. **It may have a head**: the title of the panel large and its tabs beside it (`panelHead().tabs( strip )`, as in Design and the Theme lab), the "?" at the end; the surface stands directly under it, and the head stays flush at the top of the pane and keeps its height - from 64 rem the pane that holds a surface has no padding for it to bleed through, and under 64 rem the head bleeds through the padding to both edges as any head does. Over such a surface there is no context bar; the context bar belongs to the levels under it (a component, the forms of a block): the way back and the name of the thing. **A surface with no head** - a work surface of a panel that has no tabs - has the context bar in its place: the panel's name stands small in the context bar above the way back (`contextBar( { panel } )`, which then gives the head of the pane way: its heading stays for a screen reader) and stays the heading of the view, which the focus goes to (`panelLabel : false` leaves the small name out of the bar where the title says it - the head still gives way and the "?" still stands in the bar; a bar in a level that is hidden does not count, so the head is back with the list); the "?" of the manual is an icon button at the right of the context bar. The name of the thing, its quiet identifier (`code`) and the tools of the view stand in the context bar; `split( { fill : true } )` follows the head or the bar directly - no gap, no frame - and reaches down to the bar. The page does not scroll: each column has a scroll bar of its own, and the preview's is the one of its page. What is rarely needed (the frame of a page, an identifier, markup) is behind an icon button beside the name (`icons`). The list of the same panel keeps its head. | `panelHead()`, `contextBar()`, `split( { fill } )` |
| Address | Every view has an address in the one form of [Addresses](#addresses): `#panel/tab/part`. Reloading and the browser's back button keep it. | `Nino.admin.router`, `levels()` |
| Way back | Exactly ONE back link, at the left of the context bar: "Back to <name of the level above>" - one wording, the name from the head of the pane or given. A deeper level replaces the link; it does not put a second one under it. | `contextBar( { back } )`, `levels()` |
| Tools of the view | The page a preview shows ("Shows"), its width (Mobile, Tablet, Desktop as one strip - `icons : true` draws a phone, a tablet and a monitor with the word as name and tooltip) and "Reload" are one group, `previewTools()`. **On a work surface with a head** they stand in the bar over the preview, `split( { fill : true, tools } )`: the title "Preview", the group, and the button that loads the preview once more - the group leaves its own Reload out (`previewTools( { reload : false } )`) where the bar has one. The context bar is then left to the levels under the surface (the way back and the name), and its tools are what belongs to that level. A surface that is given no `tools` has no bar over its preview. **On a work surface with no head** the group stands at the right of the context bar (`contextBar( { tools } )`); where the bar is narrower than 56 rem they fold into a menu behind ONE icon button, "Tools", that closes with Esc, a click beside it, the focus leaving it and a click into the preview. On a split view that is no surface they stand in the bar over the preview. Never in the content. | `previewTools()`, `split( { tools } )`, `contextBar( { tools } )` |
| Working language | The language in which content is shown and edited is chosen once for the whole workbench, at the foot of the rail. No panel has a language switch of its own. A view with values that depend on the language shows the working language as a quiet badge in the context bar as soon as it is not the native one. The interface language ("Interface language", the picker in the account menu) and the working language ("Edit content in") have two different names and two places. The rail shows it as a select under the address of the account; folded and on a phone it stands in the account menu beside the interface language, and only a project of more than one language has it. A change asks before it throws unsaved input of a view that follows the language away (Save, Discard, Cancel), and the open view draws again in the new language. A panel reads and sets it, and a view that depends on it follows it. | `Nino.admin.workLocale`, `Nino.adminUi.localeBadge()` |
| Introduction | None. No open paragraph stands over a form or a list: what explains a view stands behind the "?" of its head, what explains a section behind the (?) of its title, what explains a field behind the (?) of its name. The one lead that is left is the sentence a step of the setup wizard says before its fields - the wizard has no head and no manual of its own - and `hint( text, 'lead' )` is for that alone. | `panelHead()`, `sectionHelp()`, `fieldHelp()` |
| Section | A group of a form is a `fieldset > legend`. A section of a view without a form has a title of its own. Nothing is larger than the panel's title under it. A section that opens and closes is an accordion, and only that. | `fieldset`, `accordion()` |
| Surface | A card is `.nino-admin-card` (a `fieldset` is one). A panel draws no frames, radii or shadows of its own. | `.nino-admin-card` |
| Two columns | Settings at the left, a preview at the right: only `split()`. On a work surface the settings column has room around it (its padding) and a line to the preview, and nothing else between the two: no frame, no rounded edge, no gap; an accordion in it is no box of its own, with no frame and no radius. At 390 px its switch says "Settings | Preview" unless the view has a better fixed name. Settings that are wide forms (a block's fields) take `settingsWidth : 'wide'`: 480 px where the default is 23 rem, half of the view at the most - it has an effect from a view of 46 rem on, where there is room, and is never narrower than without it. | `split()`, `previewFrame()` |
| Three columns | A column that lists the parts of the draft (an outline) stands at the left edge of the surface: `split( { aside : { content, label, collapsed, rail } } )`. It folds: open it is a column on the white ground of the preview, folded a strip of 48 px that holds what the caller gives for it (the icons of the parts). The button at its top - the list icon and the double arrow of the rail's button - stays in both, says `aria-expanded`, is named by what the column holds ("Outline"), and keeps the focus. Whether it is folded is held for the session for each view. At 390 px it stands over the settings. A work surface of the outline and the preview alone has no settings (`settings` is left out): two columns, the preview taking all the rest, and the switch at 390 px is named by the outline. | `split( { aside } )` |
| The page in the preview | A page that is shown in the preview of the workbench is marked (`previewFrame( { mark : 'loose' } )`): the header of Basis that stays at the top of a page scrolls away there, so it takes none of the room of the page that is worked on. The kernel writes the mark on the page from the first byte, for a request that holds a draft and asks for it; a public page is never marked. | `previewFrame( { mark } )` |

```js
// The level "thing" under "Routes": one back link that says where it leads, the tools of the level beside it
mount.appendChild( Nino.adminUi.contextBar( {
	back  : { to : mount, onClick : function() { Nino.adminUi.backTo( 'routes-list', opener ) } },
	tools : [ reload ],
} ) );
// A work surface with a head: the title and the tabs of the panel in the head, the tools of the preview in the bar over it
Nino.adminUi.panelHead( mount ).tabs( strip.el );
const tools = Nino.adminUi.previewTools( { pages, page, width : 'desktop', reload : false, onPage, onWidth } );
mount.appendChild( Nino.adminUi.split( { id : 'theme-lab-split', fill : true, tools : tools.el, settings, preview : { src } } ).el );
// A work surface with no head: the name of the panel stands small over the link, the tools of the preview at the right of the bar
const bare = Nino.adminUi.previewTools( { pages, page, width : 'desktop', onPage, onWidth, onReload } );
Nino.adminUi.contextBar( { panel : Nino.adminUi.panelName( mount ), title : theme.name, code : theme.key,
	tools : [ keepButton, fileButton, bare.el ], within : mount } );
mount.appendChild( Nino.adminUi.split( { id : 'theme-lab-split', fill : true, settings, preview : { src } } ).el );
```

## Addresses

The address of a view is the part after the `#`, and it is written in ONE form for every panel of the workbench, the kernel's and a feature's:

```
#<panel>                              the panel, on its first screen, as it starts
#<panel>/<tab>                        a screen of the panel, as it starts
#<panel>/<tab>/<part>[/<part>...]     a state of that screen: the thing that is open, a tab of a list, a form that makes one
```

- **Every panel has at least one tab: its own screen, named like the panel.** There is no second form for a panel without tabs: `#routes/routes/@new` is the form of a new route, `#elements/elements/blog/post-1` an element, `#users/roles/@new` the form of a new role. `#<panel>` alone is the panel's first screen as it starts - the same as `#<panel>/<its first tab>`, and the form a link to a panel, the rail and a notice write. The reason is that what stands behind the panel is always a screen and never a thing: a thing can be called whatever it likes, a screen cannot be called `new`.
- **A tab is named by its uri without the name of the panel in front of it:** `types` of `elements` is `#elements/types`, `builder-frames` of `builder` is `#builder/frames`, the settings of a feature's panel `<panel>-settings` is `#<panel>/settings`. The server renders the name with the pane (`data-address-tab`, `Panels::panesHtml()`), the router reads it from there. The tab itself is still called by its uri everywhere in a panel's script: `Nino.admin.router.href( 'types', [ Nino.admin.router.word( 'new' ) ] )` is `#elements/types/@new`. A tab whose name another screen of its panel has is refused when the registry is built, with a warning.
- **A part is a word or a key, and the segment says which.** A *word* is a thing the workbench says - `@new`, `@scan`, `@rename`, `@inactive`, `@feature` - written with an at sign and a lowercase word, as it is. A *key* is the name of a thing from the data - a type, an element, an account, a route, a slot, a text key, or an element that is called `@new` - and is always ONE segment, whatever it holds: percent-encoded, a slash in it is `%2F` (`#text/text/template%2Fpage-home`), a space `%20`, an umlaut its bytes, every at sign `%40` (an account is `ada%40example.com`, the element `@new` is `%40new`). So a role, a menu or an element may be called `new` or `@new`: `new` is its key, `%40new` the key `@new`, and `@new` the form that makes one. The router tells them apart where it reads, at the segment as it is written, before it is decoded. A panel never splits a key at its slashes and never joins the segments of one.
- **Nothing writes an address by hand but `Nino.admin.router`.** A panel asks it: `href( screen, parts )` for the link of a row (a real `a`), `go()` for a move the person made, `set()` to keep the address true to what is on screen, `current()` for `{ panel, parts, known }` - the screen the address names, its parts, and `known`, false where the address names a tab the panel has not (the panel's start is shown and the address is written over) and true everywhere else - also where a broken part ended the parts, since what stood before it was read. A string in `parts` is a key; a word is made with `router.word( 'new' )`, and read with `router.isWord( parts, at, 'new' )` - never by comparing a part with `'@new'`, which a key can be. What the server writes - a notice, the `next` of an application, a link in a text - is written by `\Nino\AdminAddress::of( $panel, $parts, $tab )`, with `AdminAddress::word()` for a word, which writes the same.
- **A record is a part.** The entry that is open in the dialog of a [record](#the-record) is the one part of the address of its screen - `#images/images/page%2Fhome%2Fhero`, `#submissions/submissions/<id>` -, and nothing else of the directory is: its search, selects, sort and page are held by the screen as long as the panel is, and are not in the address. A person's own move to an entry adds one entry to the history, stepping to the next writes over it.
- **An address in any other form is no address, and nothing reads it.** The panel's start is shown, never an error and never an empty screen: an unknown panel opens the first panel of the rail, an unknown tab the panel as it starts, a part a panel does not know (a thing that is gone, a word it has not) its list - and the address is written over by the one the screen has. A part that is no part - an empty segment, a control character, a stray `%` - ends the parts there: what stands before it is read, the part and what follows are dropped, the panel and its tab stay. An address of more than 4096 characters is none. A directory with a record that gives `prefix` writes the true address over what it read: a part that was cut (`#panel/tab/ab%zz`) or a part too many is the directory's address, and the bar says so.
- **What the person does is the same everywhere.** Reloading shows the state of the address. Back and Forward walk the states of the workbench without loading the page: a person's own move - the rail, a tab, a row opened, a back link - adds an entry; keeping the address true to the screen replaces one. A move that leaves a form with unsaved input asks first, as its back link does (Save, Discard, Cancel), and on Cancel the address stays where the screen is. The title of the document follows the screen, and the focus goes where [Keyboard and focus](#keyboard-and-focus) says.

## Lists and tables

| Task | The one way | Block |
|---|---|---|
| The directory of a panel - the things it manages, as soon as a row shows more than a name and one detail or has actions of its own (pages, elements, redirects, fonts) | A **table** in `.nino-admin-table-scroll`: a search field over the full width above it that searches in the browser ("Search <things>"), sortable columns, small buttons at the right of each row (the [standard actions](#standard-actions) as icon buttons - edit, duplicate, up, down, delete in red; any other action as a short word), page size and paging below, "New <thing>" at the bottom right of the bar. The whole set is loaded and filtered in the browser. Every panel draws it as the [standard directory](#directory-and-record) - the category, the search, the filters, the table with the box to choose rows by and the paging, in one call - and opens what is a form in the dialog of a record. Under 40 rem, and where its table does not fit its frame, its rows are [cards](#the-rows-as-cards). | `Nino.adminUi.directory()`, `Nino.adminUi.table()` |
| Groups and short directories that are only opened (text groups, navigations, roles) | A **list**: a row of 53 px (the dense row of 46 px where it has no second line), the name in the strong weight, a quiet second line, a badge after the name, at the right at most three small actions and a "›" where the row opens - a row with the pencil among its actions has none, the pencil says it. The whole row is the target, a real `a` (with an address) or `button`. A group has a title over its list. No chain of brackets in the first line: "Logo (/logo, 500x100, no image)" becomes a name and a second line. | `Nino.adminUi.list( rows, options )` |
| Column heads of a table | Words, never the help text of the field; the column of the actions has no head. | `table()` |
| Entries whose look is the content (a theme, a block) | **Cards** with a preview picture, all of the same height; a head line (name and badges) without a wrap - the name has half of the line at least, the badges give way first -, no description where the picture shows it, at most three small buttons in ONE line at the bottom that share the width of the card - the [standard actions](#standard-actions) as icon buttons, any other action with a short word. Cards are used for nothing else. | `cards( items )`, `scaleFrame()` for the picture |
| Entries that are only read | A dense list. | `.nino-admin-list-dense` |
| Ordered rows in a draft | The row with icon buttons up, down and remove at the end. | `.nino-admin-move`, `iconButton()`, `tree()` |
| Entries one under another with children - the components of a page, the outline of a template | A **tree**, the one form: a type icon before the kind (bold) and the content quietly after it, a guide line down every entry that holds others with a branch to each child, the chosen row a tint with a hairline of the accent colour and **no shadow**, the buttons of a row (insert, up, down, remove in red) only under the pointer, with the focus in the row and on the chosen row - on a touch screen on the chosen row alone -, a hint on a line of its own, a lock and the word on a locked row, the way to the chosen row as a line over the tree that chooses its rows, and a loop as its icon with its pattern "per element" on a dashed accent line, a field it reads as a tag that is never cut short. A panel draws no tree of its own. | `tree()`, `path : true` |
| The same thing in several views (preview, outline, tree) | The pointer or the focus over a thing marks the same thing in every other view that is open, in every direction; the tree, the outline and the frame of the preview are joined by one switchboard and mark without moving the focus; a marked row that lies outside the window of the tree is rolled into view, a row in view stays where it is (`highlight( ids, { scroll : false } )` leaves the tree alone). The preview can show the thing under the pointer as well: `previewFrame().marks( { elements, keyAt, onHover, hover : true } )` draws a quiet frame of one pixel - two rings, the ground of the workbench inside and its ink outside, so that it is seen on a light page and on a dark one - on exactly the border box of the innermost element of the page that stands for what the pointer is over; it goes when the pointer leaves the page, is not drawn on what is marked (the solid box stays), and takes no pointer; `onHover( key )` tells the thing the pointer is over, so that the tree and the outline mark it too. Without `hover` the marks are as they were. | `hoverSync()`, `tree().highlight()`, `previewFrame().marks()` |
| Actions of a row | Opening is the row. Further actions: at most three small buttons at the end of the row, in the order of the bar (side ... main), the dangerous one last and as `danger`. "Deactivate" is not dangerous, "Delete" and "Remove" are. No 38 px buttons in a row. The icon buttons of a row are quiet until the pointer or the focus reaches the row - the symbol in the colour of the secondary text, no frame, no shadow, no ground, the delete button a red symbol - and the row under the pointer, the row with the focus in it and the button itself show them as buttons; the cards of a table, a coarse pointer and a tile show them as buttons always. A list (`rowActions()`) refuses a fourth. A table or a directory takes any number: with more than `actionsInline` (2 or 3, 3 by default) the first two stand - the buttons the panel gave, an icon or a word - and the rest are behind ONE icon button "More actions", so that three are in view (`rowActionsMenu()`). The menu is a menu of the kernel (`menuButton()`: arrow keys, Home and End, Esc closes and gives the focus back, a press beside it, a scroll outside the list and a resize of the window close it; it opens below the trigger where it fits above the fixed action bar, else above, else on the side with more room, scrolling inside it), the dangerous one last and red, a letter goes to the next entry that begins with it; an entry of a table's menu presses the button of the row, which stands in the row, hidden, while its dialog is open and gives the focus back to the menu button of the row - a panel does nothing for it; a table does that by itself (`actionsInline`). | `button( ..., { small : true } )`, `rowActions()`, `rowActionsMenu()`, `table( { actions } )`, `menuButton()` |
| Several rows at once | `table( { select : { actions } } )`: a box in front of every row, named by the row, and in the head one box for the rows of the page (none, some, all); the box of the head chooses the rows of the page that is shown; with one chosen a bar over the table says "n selected" and how many of them are not on this page (spoken as well), offers "Select all N matches" where the search matches more than the page shows, has the actions as buttons - what takes something away in red - and "Clear selection". A search, a sort and a page keep the choice; Shift and a click chooses a range. A table without the option has none of it. | `table( { select } )`, `selected()`, `clearSelection()` |
| New | "New <thing>" is the main button at the right of the bar of the list - in every panel. | `actionBar( { list : true, primary } )`; a list bar with several buttons (scan, import, export): `listActions( buttons )` |
| Search and filter | The search field of a table stands over its full width above it and searches in the browser; its placeholder is "Search <things>" (without "..."). Over a list a search field and what narrows it - a select, a chip that is on or off - stand in one bar. A select that picks a kind stands left of the search in the same line, with a name of its own for a screen reader; where the two do not fit - under 30 rem - the select stands over the search, both of the full width. The bar filters nothing: it draws, and tells what was chosen and typed, and the feature loads or filters. A table has it as `table( { filter } )`, a list that is no table - cards - as `filterBar( { filter, search } )`: the one bar, the table makes its toolbar of it. From 12 entries on a list SHOULD have a search. | `table( { search : true, searchText, filter } )`, `filterBar( { filter, search, items } )`, `chip()` |
| Rows as a file | A button "Export" in the bar of the list (`listActions()`). `Nino.admin.exportCsv( filename, rows, { columns, decode } )` writes the rows as CSV and `csvCell( value, { decode } )` one cell of it: `decode : false` writes the cell as it is (a stored source), the default decodes the entities of a value that was stored escaped; `columns` gives the head and the order of the columns, and a list of no rows is still a file with its head. | `exportCsv()`, `csvCell()` |
| Empty | A quiet card, the ground and the shadow of a card: an icon in a tinted circle, a title where the panel has one, one sentence and - where there is one - the next step as a button. The card brings no button of its own: a button stands in it only where the panel has a next step. Never a bare sentence, never a hint line. An empty result of a search or a filter says that it finds nothing, in the card without icon and title; a table draws both itself, and takes the title and the icon of a list without rows as `labels.emptyTitle` and `emptyIcon`. | `emptyState( text, action, { icon, title } )` |
| Parts of a view | The second level of tabs, under the head whose own tabs are the first: a tablist with the arrow keys that wraps into a second row at 390 px and never scrolls sideways. | `tabs( items )` |
| A list that failed to load | The error stands in place of the list. | `showError()` |
| Order | Where the order of a list changes without a form (routes), it is saved at once and said as a toast; in a form it belongs to the draft. | - |

## Directory and record

A panel that manages things shows them in a **directory** and opens one of them in a **record**. Both are blocks of the kernel; a panel draws neither by hand, whether it is the kernel's, the catalogue's or a project's.

### The five rules

1. **The directory of a panel is a table** - the category to narrow to (where there are categories), the search, the selects that narrow (where there are), the table with the box to choose rows by, its cells and its buttons, and the paging - as soon as an entry shows more than a name and one detail. It shows the state of an entry that one would otherwise see only after opening it (empty, missing, too long, inactive). Where the panel is a list of groups that are only opened, it stays a [list](#lists-and-tables). The one exception is a directory whose entries are known by their picture: it may offer [views](#views-of-a-directory), and the table is always one of them.
2. **An entry that is a form is opened in the record**: the large dialog, the name of the entry as its title, the fields of the guide, the bar at its foot (delete at the left, Save at the right, "Save and continue" where there is a row), the step to the previous and the next entry in its head.
3. **An entry that is a structure** - a tree, a list with rows of its own, an editor that fills the area, a draft with a preview - **stays a view of its own** over the whole area, with its way back and its bar ([Anatomy](#anatomy-of-a-view)).
4. **A record has an address**, `#panel/tab/<entry>` ([Addresses](#addresses)): a reload opens the directory with the record; Back closes it. Unsaved input is asked about before it is lost.
5. **After the record is closed the directory is as it was** - search, selects, sort, page, the rows that were chosen, the place it was scrolled to -, the row that was changed is drawn anew, and the focus is on it.

### The directory

`Nino.adminUi.directory( options )` draws everything in one order, whatever order the options are given in: **category, search, filters**, then the table and its paging. Under 40 rem only the search is in view; the category and the filters stand behind one button, "Filters", that counts the ones that narrow the list (a select that does not hold its first option, "all"); a select that narrows keeps the bar open. The directory owns no word: `labels` says them, and the shared fills (the range "1-25 of 60", the name of the button) are the defaults.

| Option | What it is |
|---|---|
| `mount`, `columns`, `rowKey`, `labels` | As of `table()`; `labels : { search, empty, noMatch, filter, range }`. A column says what it is in a card with `primary` and `narrow` ([cards](#the-rows-as-cards)); the four words of the select of the sort in a card are `labels : { sortBy, sortNone, sortUp, sortDown }`, with the shared fills as defaults |
| `category` | `{ id, label, value, options, match( row, value ) }` - the first select, left of the search; its first option is "all". `match` is asked with the value of that option too (`''` unless the caller gives another), and answers true for it. Left out where there are no categories - never a select with one option |
| `filters` | `[ { id, label, value, options, match( row, value ) } ]` - the selects after the search, in the order given; the first option of each is "all" |
| `select` | `{ label, rowLabel( row ), actions : [ { key, label, danger, run( keys, opener ) } ] }` - the box in front of every row, the box of the head for the rows of the page, the bar over the table with the actions for what is chosen (what takes away in red). Left out, no box |
| `actions( row )` | The small buttons at the end of a row: at most three in view, the first is what the keyboard opens the row by, the one that takes away is last |
| `onOpen( row )` | A click, Enter or Space on the row. The row is the target; where it holds buttons it is no stop of the Tab key, and its first button is |
| `views` | `{ id, list : [ { key, label, icon } ], value, label, tile( row, li, key ) }` - the rows as a table or as tiles, chosen by a row of icon buttons ([views of a directory](#views-of-a-directory)). Left out, the directory is the table and has no `view` in its state |
| `state`, `onState( state )` | What the person chose (`{ query, sort, page, pageSize, category, filters }`, and `view` where there are `views`), told with every choice and taken back by a directory that is drawn anew |
| `searchText( row )` | More text of a row that the search reads beside the cells - a key, the label a value was collected under |

The cells of a column are text unless the column says what it is (`cell`): `clamp` one line cut by an ellipsis with its text as tooltip (`max`: how wide it may get), `limit` a number against a limit - "812 / 800", over it marked by a badge with the word `over` -, `thumb` a picture of one size with the sign of "none" where there is none, `locales` the state of a value in each language as one mark each - "DE" as quiet text where the language has its value, "EN –" as a badge with a frame and a dash where it has none: the frame and the dash say it and not the colour, and each mark says its state to a screen reader as a word (`words : { ok, missing }`, the dash is hidden from it); it wraps where there are many -, `date` the moment as the workbench writes it, `badge` a word with a state, `text` the value as text, as a column with no kind has it; a kind that is none is an error of the caller. `fill` on a `clamp` column makes it take the room the other columns leave, so that its text ends in an ellipsis before the buttons of the row. The sign "›" that says that the row opens is left out of a row whose actions stand the pencil (the table reads the name of the icon from the button, `data-icon`; a pencil that is behind the menu of the row is not one in the row), and elsewhere it stands behind the name of the row on the line of its first line - also where the name is a `clamp` cell and where the cell holds the name with a second line (a key under it): what the cell holds is a box of the line and the sign is aligned at the top. A number column and its head stand at the right; a head of a column that cannot be sorted - a picture, the states of the languages, no label - is a word and no button. **A table that shows pictures pages by 25, every other by 50**; the range says "n-m of N".

### The rows as cards

Under 40 rem, and at any width where its table does not fit the frame it stands in, the directory draws no table with columns: **every row is a card**, drawn by the same call from the same `columns` - there is no second list of columns, no second markup and no panel code for it. The script measures: where the table would scroll sideways - in its own frame `.nino-admin-table-scroll`, or in a box around it that scrolls (the column of settings of the Lab, the content of a dialog) - it marks the mount of the table (`.nino-admin-table-wrap`) `is-cards` and the stylesheet makes cards of the rows; where the frame has the width that the table needed as a table, the mark goes and the table is drawn. The width a table needs is kept while it is a table (a card cannot be measured) and measured anew when the rows change - a search, a sort, a page, new rows. Without the script the stylesheet makes cards under 40 rem alone. A table of the kernel that is not a directory (`table()` without `cards`) is not changed by this ([see below](#narrow-widths)).

A card, from the top: the box of the row (where the directory has `select`) at the left, a **picture** (a column with `cell : 'thumb'`) next to it, and the **name** - strong, at the top, breaking its lines and never cut - with the sign "›" at its end (left out where the card has the pencil); under the name the other columns, one line each, as **"label: value"** in the order of the columns (the label is the head of the column, quiet; a long text of a `clamp` column ends in an ellipsis after two lines, the badges of `locales` stand in one row and wrap only where they must); and at its foot, over a hairline, the **buttons of the row** as one line at the right - the same buttons as in the table, each named by its `aria-label` and its tooltip, icon buttons 28 px with 8 px between them, the one that takes away last. A line whose value is empty is not drawn. The whole card opens the row, as the whole row does; a press on one of its buttons or on its box is theirs.

| Column option | What it is in a card |
|---|---|
| `primary : true` | The name of the card. Where no column says so, the first column that is no picture and no group of badges (`thumb`, `locales`) |
| `narrow : false` | The column is not in the card: what is said by the name, or stays in the record |
| `narrow : 'second'` | The column is the second line under the name, quiet and without its label |
| *(none)* | "Label: value" in the order of the columns. A column with no label is a line without one |

Choose the name by what a person calls the entry (the sender, the file, the page), not by the first column of the table - a date is rarely the name -, and leave out what the card repeats or what only the record is for (an address that stands in the record, a size). A card with more than five lines is a record: say `narrow : false` for what does not help to find the entry.

**There is no head to sort by**: the select **"Sort by"** stands in the bar over the cards - under 40 rem behind the button "Filters" with the category and the filters, from 40 rem in the line of the other selects, where the button is not drawn - the order the rows come in, then every sortable column ascending and descending (`labels.sortBy` and so on say the words). It is **not a filter**: the button does not count it, and it does not hold the bar open. A sort that was chosen by a head on a wide screen is what the select says, and the other way round; the state `sort` is the same. The strip over the cards holds the box of the head, with its words ("Select the rows of this page"). The bar of the chosen rows, the paging, the empty, the loading and the failed state are those of the table.

**What a screen reader hears.** A card is still a row of a table: the table is drawn once for every width, and it carries its roles (`table`, `rowgroup`, `row`, `cell`, `columnheader`) as attributes, so that a browser that no longer takes a `<table>` for one once the stylesheet has set its `display` to something else - Safari with VoiceOver does not - still announces a table with its rows, and each entry is read as one row: the box (named by the row), the name, then every line as "label: value" (the label is generated text of the line, in the order of the lines), then the buttons by their names. A list of `li` would have meant a second markup for the same rows and a redraw when the width changes; the table keeps one DOM, one set of keys and one focus for both. A line that the card leaves out (`narrow : false`) or that is empty is not in the tree either, so what is heard is what is seen.

The keyboard is the table's: the row is a stop of the Tab key where it holds no control, else its first button is the stop and Enter on the row opens it; the focus ring is drawn inside the card; the record and its steps are the same, and the focus goes back to the card when the record is closed.

**What is chosen is what is in view.** In the directory the box of the head chooses the rows of the page that is shown; the choice stays while the rows are paged - it is of the same rows - and is given up when the rows change: a category, a filter or a search. A bulk action therefore never reaches an entry that is hidden, and its question says how many it takes. A row that is deleted or no longer there leaves the choice, and what is said to a screen reader follows. The rule is the directory's (`table( { select : { clearOnChange : true } } )`, which `directory()` sets): a panel that still draws `table()` keeps the choice through a search, as it always has - an export that is put together over several searches stays - and a panel that moves to the directory gets the rule with it.

The rows can be given with the call, `directory( { rows, ... } )`, which is a `setRows( rows )` straight after it: `rows : []` is a directory with nothing in it and says so (`labels.empty`); a call **without** `rows` says that it is loading (`labels.loading`, "Loading ..." by default) until `setRows()` or `fail()` comes - the two are not the same state.

What the handle gives: `setRows( rows, { keep } )` the rows (all of them: the directory filters, sorts and pages in the browser; a panel whose rows would be many thousands reads them by the page - a `load` of a later patch, not built where nothing needs it), `update( rows, key )` the rows where the directory stands, the row of the key drawn anew and marked fresh, `rows()` the rows that are shown now - the search and the selects applied, the sort, **all pages** - which is the order a record walks, `state()`, `reveal( key )` brings the page of a row to the screen, `focusRow( key )` the focus to a row, `selected()`, `clearSelection()`, `notice( text )` one notice over the table (an entry that is not there), `loading( text )` the sentence "<Things> are loading ..." in place of the table, `fail( status, response, fallbackKey )` a load that failed in place of it.

### Views of a directory

A directory is a table, and the table is the rule ([rule 1](#the-five-rules)). A panel whose entries are known by what they look like - a theme, a block, a picture - may offer the rows as **tiles** as well, where the picture says more than the columns do. It does so with one option, `views`, and the table stays one of the views: a person who wants the columns has them one press away.

```js
Nino.adminUi.directory( { mount, columns, rowKey : 'key', labels, category, rows : blocks,
	views : { id : 'theme-lab-blocks', value : '3', label : text.view,
		list : [ { key : '3', label : text.tiles3, icon : 'layout-grid' }, { key : '4', label : text.tiles4, icon : 'grid-3x3' }, { key : 'table', label : text.table, icon : 'table' } ],
		tile : function( row, li, key ) { li.appendChild( drawTile( row, key ) ) } } } );
```

| What | How it is |
|---|---|
| The buttons | One group of icon buttons at the end of the toolbar, after the search and the selects (under 40 rem after the button "Filters"). Each is a real button named by its `label` - the name a screen reader says and its tooltip - and shows its icon; the view that is shown is pressed (`aria-pressed`). The group is named by `views.label`, or `labels.view`, or the word of the workbench ("View"). They are ordinary buttons: each is a stop of the Tab key, and Enter and Space press it. The icons of the two shapes of tiles are `layout-grid` (`--3`) and `grid-3x3` (`--4`); the table is `table` |
| `table` | The key `table` is the table, drawn as it is without `views`, with its sizes of page. It is the view that is chosen where `value` names none - or the first of the list where there is no `table` in it |
| Any other key | The rows **of the page** as tiles: `ul.nino-admin-tiles.nino-admin-tiles--<key>` with an `li[data-row]` for each row, and `tile( row, li, key )` called for each, in which the caller draws what a tile holds. The key is one word of letters, digits and hyphens - it is a class. A view that is no table needs a `tile`: a call without one is an error |
| Shapes | The stylesheet has two, for every view: `--3`, three columns with a picture of 16 : 9, and `--4`, four columns with one of 3 : 2. The picture of a tile is an element of the class `nino-admin-tiles-picture`, which takes the ratio of the shape. Under 40 rem every shape is one column. Another key is a list of one column, until the panel's stylesheet gives it its own shape |
| Paging | The category, the search, the selects and the sort hold for the tiles as for the table. Tiles page by **24**, and the select of the size offers 24, 48 and 96; the table pages as it does without views. The size is kept for each of the two forms - the table and the tiles - and a change of the view goes to the first page |
| What a tile has not | The box to choose rows by (`select`), the buttons of the row (`actions`) and the row that opens (`onOpen`) are the table's: a tile is what the caller draws in its item, and has the buttons the caller puts in it - the first two stand and the rest go behind one menu with `rowActionsMenu()` - from the fourth button with the default of three in a row, from the third with `inline` 2. The rows that were chosen in the table are given up with it when tiles are shown, as a search gives them up |
| State | `state()` and `onState` have `view`, the key that is shown - only where the directory has `views`; without them the directory has no such key and draws exactly what it drew before the option was. What a person chose is kept for each `views.id` for the session, in the page and in the sessionStorage of the browser, as the fold of the side column of a view is; a `state` that the caller gives goes before it, and that before `value`. Views with no `id` keep nothing |
| The handle | `update( rows, key )`, `reveal( key )` and `focusRow( key )` find the tile as they find the row: the tile of the entry that was changed is drawn anew and marked fresh, the page of tiles that holds an entry is brought to the screen, and a tile takes the focus (it is no stop of the Tab key of its own - what the caller drew in it is) |

### The record

`Nino.adminUi.record( options )` opens one entry of a directory in the large dialog: up to 72 rem wide, at most 90 % of the height, its content rolling inside; on a phone the whole screen, its bar at the foot. In its head stand the **name** of the entry, under it the **identifier** (`subtitle`), the **step** to the previous and the next entry with its place - "3 of 24", in the rows the directory shows now, by its search, its selects and its sort, **across its pages** - and the **cross** that closes it. **There is no Cancel in its bar**: the cross and Esc close the record (the one dialog that has a cross, because it is a view of its own). Alt+Shift+Left and Alt+Shift+Right are the steps. An entry that the directory hides - by a select, say - opens all the same and has no place and no steps.

| Option | What it is |
|---|---|
| `screen`, `dirty`, `directory` | The router's name of the panel's screen, the name of its entry of unsaved input (the screen by default), the directory the entries are in |
| `prefix` | The parts of the address that stand before the entry - an array of keys and words, or a function that answers it - for a directory that lies under a part of its screen and not at its head: the files of a folder, `#files/files/<folder>/<entry>`. The record opens and writes `#panel/tab/<prefix...>/<entry>`; an address that names the prefix alone is its directory; one that does not begin with the prefix is another view of the panel, and closes a record that is open (the panel draws that view). Only with `prefix` (`[]` for a directory at the head of its screen) does the record write the directory's address over a part that is none or one too many; a panel that leads its own views in the tab gives `prefix` or writes its addresses itself. The directory writes no address, so it takes no such option |
| `keyOf( row )`, `find( key )` | The string that names an entry in the address - one part, whatever it holds - and the row of a key, whether the directory shows it or not (`null` where it is none) |
| `title( row )`, `subtitle( row )`, `body( row, ctx )` | The name, the identifier, and the content: the fields of a form, or lines to read - `readLine()`, `messageBox()`, `imageFrame()`. All of it is set as text |
| `readOnly` | The entry is read and not edited: no state in the bar and **no Close** - the cross and Esc close the record, whatever it is. The bar has the destructive action at the left and at the right what can be done with the entry (its first action of kind `primary` is the main button); where the entry that is shown has no button at all, there is no bar |
| `save( row, ctx, done )`, `saveNext`, `reload( key, done )` | The save - `done( true, { row } )` after the panel has drawn the row anew with `directory.update()`, `done( false, { error } )` where it failed (`done( false, { error, row } )` where it failed after it had written part of the entry: the record takes that row - its name, its buttons -; `done( false, { made : true, row, error } )` where a save that makes an entry wrote it and failed after it, see "An entry that is being made" below), `done( false, { conflict : true, error } )` where another wrote first: the question of the guide stands on the record, and `ctx.overwrite` is true for the save that answers Overwrite. `saveNext` adds "Save and continue", which saves and goes on to the entry that followed - also where the save took the saved entry out of the rows the directory shows (the last empty text of a list of the empty ones) |
| `create : { blank(), word }`, `labels.createTitle`, `labels.createSave`, `labels.created`, `createAnother`, `labels.createAnother` | The record can open the form of an entry that is being made - see "An entry that is being made" below. `blank()` answers the row of the new entry, asked each time the form opens; `word` is the word of the address (`new` by default). The two labels are required with `create` (a `TypeError` where they or `blank()` are missing, or where the record is only read or has no `save`); `created` is the toast after the entry was made (the saved word where it is left out). `createAnother` adds the button `labels.createAnother` to the form of an entry that is being made, left of the main button: it saves the form as `createSave` does and, once the entry is made, opens the blank form in the same dialog (a `TypeError` without `create` or without the label). Without `create` the handle has no `create()` |
| `rekey` | `true` for a panel whose entries are named by something a person can edit (the URI of a route): where `save()` of an entry that exists says `done( true, { row } )` with a row whose `keyOf( row )` is another, the record takes the new key - `key()` answers it, the address is written over by the entry's new address (no entry is added to the history; the entry the record's own move made stays, so the cross still takes it back), and the focus goes to the row of the new key when the record closes. The panel has put the row in its directory by then: `find( newKey )` knows it, `find( oldKey )` answers `null`. Without `rekey` the key and the address stay what they were |
| `danger : { label, hidden( row ), stay, run( row, opener, done ) }` | The destructive action at the left of the bar. `stay : true` is for an action that takes away something of the entry and not the entry (the picture of an image slot): the record is not closed after it but drawn again as the entry is then (`find( key )` answers the changed row - the panel has put it in its rows), the default is that it closes. `run` asks the question of its level itself - `confirm( 'destructive', { ..., nested : true } )` - and acts; `done( true )` where it went, `done( false, { error } )` where it failed, `done( null )` where the answer was no |
| `actions`, `addressOf( row )` | Further buttons between the destructive one and the main one `[ { label, kind, run( row, ctx ), hidden( row ) } ]` - `hidden( row )` is true for an entry that the action does nothing for: **a button with no effect is not drawn**; it is asked of the entry when it is shown and after every save, of the row the save answered - for `danger` the same -, and a button that has the focus and goes gives it to the main button. `ctx.opener` is the button of the action: a question or a form that the action opens over the record gives the focus back to it (`opener : ctx.opener`, `nested : true`). `addressOf( row )` is what names the entry in the address, `null` for an entry that cannot be named by one: it opens all the same, the address stays the directory's and no entry is added to the history |
| `missing( key )` | The address names an entry that is not there: the panel says so over the directory, the address is the directory's |
| `onClose()` | Called once the record is gone, whichever way it went (the cross, Escape, Back, an address, a deletion): the place for a panel to let go of what its body kept, such as an editor that listens on the document |
| `ctx`, the handle | `ctx` is what `body`, `save` and the actions are given: `{ form, bar, row, key, status, go( delta ), close( { ask } ), touch( on ), redraw( { body, ask } ) }` - with `create` also `creating`, in a save `overwrite`, in an action `opener`. The handle the call answers is `{ open( key, { opener } ), follow(), close( { ask } ), redraw( { body, ask } ), isOpen(), key(), refresh() }`, with `create` also `create( { opener } )` and `creating()`. `ctx.close` and `ctx.redraw` are the calls of the handle for the entry that is open. See "Drawn anew, closed without a question" below |

**Drawn anew, closed without a question.** An action of the bar that changes the entry on the server (a state that is switched, a request that is withdrawn) says so to the record with `ctx.redraw()` - or `record.redraw()` of the handle - once the panel has put the changed row in its rows. Without an option the head (title, identifier) and the buttons of the bar follow `find( key )`: `hidden( row )` of the actions and of `danger` is asked of the row; the bar stays as it is, the body is not drawn and what was typed stays - the badge still says Changed. With `{ body : true }` the body is drawn anew as a step draws it: `body( row, ctx )` is called, and where the entry holds unsaved input the question - Save, Discard, Cancel - stands first; `{ body : true, ask : false }` draws it with no question and what was typed is gone. An editor that the body keeps is let go of at the start of `body()`, as it is for a step - `onClose()` is called when the record is gone, not for a drawing. The address stays and no entry is added to the history. The focus stays where it was where that element is still in the page; in a body that was drawn anew it goes to the field of the same key (`data-key`, else `name`, else `id`), else to the place it held in the order of the fields (the editable part of a rich text has no key), else to the head; a button of the bar that goes away gives it to the main button, in a record that is only read to its head. The answer is `true` where the entry was drawn and `false` where nothing was done: `find( key )` answers `null`, a save runs, a dialog stands on the record (the question of an action, a conflict, the question of the shell), no record is open or it is the form of an entry that is being made. Where the question about unsaved input is asked the answer is a Promise: `true` after Save or Discard once the body is drawn, `false` after Cancel; where it is not asked the answer is the boolean at once. `ctx.touch()` that `body()` calls while it builds the entry counts: the entry stands as changed (the badge, the question when it is left) as soon as it is drawn - for an entry that is drawn with something in it that is not stored (a copy). `ctx.close( { ask : false } )` and `record.close( { ask : false } )` close the record with no question, whatever was typed or touched, the way a deletion does: `onClose()` is called once, the entry of the history that the record added is taken back (else the address is the directory's), and the focus goes to the row, else to the search; the answer is `true`, and `false` where nothing was done (a save runs, a dialog stands on the record, no record is open). `close()` without the option asks as the cross does, and so does a step, `ctx.go( 0 )` included. `record.open( key )` over a record that is open shows that entry with no question - what was typed is gone, the address is written over, no entry is added to the history; a panel that opens another entry from its own code asks first if it needs to.

**An entry that is being made.** A record that was given `create` also opens the form of an entry that does not exist yet: `record.create( { opener } )` - the main button "New <thing>" at the right of the bar of the list calls it - opens the same large dialog with `labels.createTitle` as its title and the one main button `labels.createSave` ("Create <thing>"); it has no identifier, no steps and no place, and none of the buttons of an entry that exists - no destructive action, no further actions, no "Save and continue". `body( row, ctx )` is given `create.blank()` and `ctx.creating === true` (`false` for an entry that exists), so that the panel draws what only a new entry has, its key as a field. The address is `#panel/tab/<prefix...>/@new`, written with `router.word()`: a person's own move adds one entry to the history and marks it as the record's own, so the cross and Back are the same move, and an address that names the word (a reload, a link) opens the form with no entry of its own - an entry whose key is `@new` is the part `%40new` and stays an entry. Unsaved input is asked about as for an entry, and a Discard closes the form: the address is the directory's and the focus goes to the button that opened it. `save( row, ctx, done )` is called with the blank row and `ctx.creating === true`; `done( false, { error } )` leaves the form as it is, with the line saying why. `done( true, { row } )` - after the panel has put the new row in its directory - makes the record the record of that entry in the same dialog: `key()` answers `keyOf( row )` (`null` while the entry is being made; `creating()` says which), the address is written over by the entry's own (no new entry of the history), the title, the identifier, the steps, the place and the buttons are the entry's, the body is drawn anew with `ctx.creating === false`, the bar says Saved and the toast says `labels.created`; the cross then takes the one entry off the history and the focus goes to the new row. While the save of the form runs its fields take no input. A `done( true )` without a row, or with one that `find()` does not know, is a mistake of the caller: the form stays as it was and a `TypeError` is thrown (so it is for a `rekey` to a key that `find()` does not know). `done( false, { conflict : true, error } )` is, for a form that makes an entry, a refused save like any other - the error in the line, the form stays -, because there is no entry to reload or to overwrite. An entry that is made and has no address of its own (`addressOf` answers `null`) has the directory's address and no entry of the history: the one the form added is taken off it. A `create.word` that is no word of an address is refused when the record is made. The form has one further button where the panel gives `createAnother`: "Create and add another" (`labels.createAnother`), a side button left of `labels.createSave`. It sends the same save; when the save says `done( true, { row } )` the record asks `blank()` for the next form and shows it in the same dialog, with the address `@new` it has and no new entry of the history, the focus in its first field and the toast `labels.created` - the badge of the blank form says nothing, for nobody has saved it. Ctrl+S, the submit of the form and Enter in a one-line field are the main button, whatever the number of fields of the form. A save that wrote the entry and then failed with a later part (the second language of a copy) says `done( false, { made : true, row, error } )` with the row of the entry, which the panel has put in its directory: the form becomes the record of that entry - its key, its address written over, its title, steps and buttons, the body drawn with `ctx.creating === false`, in which the panel shows what was typed and not saved and marks the fields that were refused -, the line says the error, what was not saved stays unsaved input, and the next Save is a save of the entry. A `row` without `made` is no entry for the form; `made` without a row that `find()` knows is a `TypeError`. With `conflict : true` beside `made` the record asks the question of a conflict on the entry (Overwrite saves the entry with `ctx.overwrite` true, Reload reads it), where otherwise the line says the error. A new entry of at most four fields may still be made with a [`formDialog()`](#dialogs); the form of the record is for one that has more.

**One taking-away button.** At the left of the bar stands ONE button that takes something away, `danger`; `record()` refuses a further action of the kind `danger` (a `TypeError`), because two red buttons side by side are a slip waiting to be made and the bar has one place for what takes away. A panel that has two such actions - "Archive" and "Delete", "Remove the picture" and "Delete the slot" - gives the heavier one to `danger` and offers the other where the guide has a place for it: as a normal action of the bar (`kind` secondary) whose question names what it takes away and asks at the level `destructive`, or in the menu behind "More actions" of the row in the directory (`actions( row )` of the directory: the first two as they are, the rest in `menuButton()`, the dangerous one last and red), or as a view of its own. The menu exists only where the row has more actions than `actionsInline`: a row of three with two taking-away actions has no menu and shows both in red side by side, so such a row has enough other actions for the menu or the lighter action stands somewhere else. Nothing that takes away is ever drawn as a main or a side button.

**The address and the history.** What a person opens adds one entry to the history of the browser, however far they step through the entries after it - stepping writes over the address - and the cross takes that one entry off the history again (`history.go( -1 )`), so Back and the cross are the same move. The entry is marked as the record's own (`router.mark()`), and the mark stays through a reload, Back and Forward, so that the cross takes it off the history every time and no two entries of the directory stand in a row; a record that an address opened by typing or a link has no mark: closing writes the address of the directory over it. The step back that the cross asks of the history is answered by the record - the directory is not read again and not drawn again, and the row has the focus. The panel calls `record.follow()` from its `showCurrent()` and once its rows have come in; the record reads the address itself - one of this panel's names an entry or none, another panel's is not the record's to answer - so that a panel has nothing to tell it apart by. **A record stands over no other panel**: where the address leads away - typed, a link, Back, Forward - it closes (a record that holds unsaved input is asked about, once, by the shell). **Back closes the top layer first**: while a question stands on the record (the deletion, a conflict) Back closes that question, the record stays and the step through the history is taken back - there is never a question without its record. An entry that is taken away and is named by the address again (Forward) is "not found", and the entry of the history loses its mark; where the record holds unsaved input, an address that names an entry that is not there is asked about like any other way out, and `missing()` is called only once the question is answered (Discard, a Save that worked) and not at all after Cancel. Only the entry is in the address: what the directory shows (search, selects, sort, page) stays where it is, because the record stands over a directory that is not drawn again, and an address that carried it would be one a person cannot tell from another.

**A record with a file - the Images panel.** An entry that holds a file (the picture of an image slot) is saved as every record is, with **Save**: a file that is chosen is shown as a **preview in the browser** - the file read as a data address, which the policy of the workbench lets an `<img>` load and a `blob:` address it does not; the policy stays as it is - with its name (as text), its size and its weight under the frame, and nothing is sent. `Save` sends the picture first, in a request of its own, then the alt texts of the languages that were changed, in one request (the server takes them all or none); a record with no change sends nothing. A file the server refuses stands at the file field with the reason, nothing was written, what was typed stays; a picture that was written and alt texts that were not is said as it is - "the image is saved, the alt text is not: <reason>" - at the alt text and in the bar, the record takes the row as the server holds it now (the new picture, the button to remove it) and the typed texts stay as unsaved input; an answer that never came says that it is not known what was stored, the list is read again and the entry shows what the server holds. A file that the browser cannot read as a picture is refused at the field as the server would refuse it, and is not taken. The old file stays until the new one is written. A record that is closed or discarded has left nothing on the server: no file, no half state. **"Remove image" is the record's `danger`** and is an action of its own: it asks first (the question names the slot, and says where input that is typed and not saved is lost with the record), then acts at once - it does not wait for Save - and the record stays open, drawn as the entry is now (the empty place, no button to remove what is not there): the slot stays and a picture is often chosen at once. Where a panel keeps files like this, the stored name is built from the slot and never from the name the browser sent, which is only ever text.

**The state in the bar** says nothing when an entry is opened or stepped to - nothing was saved by anyone -, "Changed" from the first input (or from a `touch()` of the body while it was built), and "Saved" only after a save that went well. **Unsaved input** is asked about - Save, Discard, Cancel - when the record is closed, when it is stepped, on Back and on an address that is typed; Cancel keeps the record, with what was typed and with the address it had (the step through the history is taken back); the question stands on the record. **The focus** opens in the first field that is shown and not locked, the editable part of a rich text field included - in the name of an entry that is only read; a focus that the person put elsewhere while the save of "Create and add another" ran stays where it is - and goes back to its row when the record is closed; after a deletion it goes to the next row, else the previous, else the search. A step by the keyboard (Alt+Shift+Left and Right, named in the tooltip of the buttons) keeps the focus at the same place of the next entry - the same field - where there is one, else at its head.

### Recipe: a panel with a directory and a record

A panel "Things": its rows come from the server (`things/list`), they are drawn by the directory, an entry opens in the record (`#things/things/<key>`), is saved, taken away and stepped through. The block runs as it stands in a page of the workbench whose pane has a mount `things-list` and whose server answers `things/list`, `things/save` and `things/delete` - `tests/nino-ui-recipe-js-smoke.js` extracts this very block from this file and runs it as a panel.

```js
( function() {

	// The words of a panel are fills of the workbench's own text system, in both languages; the blocks own none
	const t = function( word ) { return Nino.content.getText( '/_admin/things/label/'+ word ) };
	const call = function( action, payload, done ) { Nino.adminUi.api.call( 'things/'+ action, payload, done ) };
	const fail = function( status, response ) { return Nino.adminUi.api.errorText( status, response, '/_admin/things/error/failed' ) };

	let rows = [];
	let directory = null;
	let record = null;

	// The content of the record: the fields of a form (a thing that is only read is drawn with readLine(), messageBox() and imageFrame()). The record keeps
	// what the body puts in ctx for the save
	const body = function( row, ctx ) {

		const fields = Nino.adminUi.el( 'div', 'nino-admin-dialog-fields' );

		fields.appendChild( Nino.adminUi.textField( { label : t('name'), value : row.name, maxLength : 80, counter : true, required : true } ) );

		return fields;
	};

	// The save: send the form, then bring the row and the directory to what is saved, and say so
	const save = function( row, ctx, done ) {

		const name = ctx.form.querySelector('input').value;

		call( 'save', { key : row.key, name : name }, function( status, response ) {

			if( status !== 200 )
				return done( false, { error : fail( status, response ) } );

			const saved = Object.assign( {}, row, { name : name } );

			rows = rows.map( function( one ) { return one.key === row.key ? saved : one } );
			directory.update( rows, row.key );
			done( true, { row : saved } );
		} );
	};

	// What takes an entry away asks the question of its level - on the record that is open: nested - and acts. By the time it says done( true ) the row is out of the rows and the directory
	const remove = function( row, opener, done ) {

		Nino.adminUi.confirm( 'destructive', {
			title : t('remove'),
			message : Nino.adminUi.format( t('remove-text'), row.name ),
			yes : t('remove'),
			no : Nino.adminUi.text('/_admin/common/label/cancel'),
			nested : true,
			opener : opener,
			onChoose : function( ok ) {

				if( ok === false )
					return done( null );

				call( 'delete', { key : row.key }, function( status, response ) {

					if( status !== 200 )
						return done( false, { error : fail( status, response ) } );

					rows = rows.filter( function( one ) { return one !== row } );
					directory.setRows( rows, { keep : true } );
					done( true );
				} );
			},
		} );
	};

	// The directory and the record over it, drawn once there are rows
	const draw = function( mount ) {

		directory = Nino.adminUi.directory( {
			mount : mount,
			rowKey : 'key',
			// Under 40 rem, and where the table does not fit its frame, a row is a card: `primary` is its name; a column that says `narrow : false` is left out of it
			columns : [ { key : 'name', label : t('name'), type : 'string', cell : 'clamp', fill : true, primary : true }, { key : 'size', label : t('size'), type : 'integer' } ],
			labels : { search : t('search'), empty : t('empty'), noMatch : t('nomatch') },
			actions : function( row ) { return [ Nino.adminUi.iconButton( 'pencil', t('edit'), function( event ) { record.open( row.key, { opener : event.currentTarget } ) }, { small : true } ) ] },
			onOpen : function( row ) { record.open( row.key, {} ) },
		} );

		record = Nino.adminUi.record( {
			screen : 'things',
			prefix : [],
			directory : directory,
			keyOf : function( row ) { return row.key },
			find : function( key ) { return rows.find( function( row ) { return row.key === key } ) ?? null },
			title : function( row ) { return row.name },
			subtitle : function( row ) { return row.key },
			saveNext : true,
			body : body,
			save : save,
			danger : { label : t('remove'), run : remove },
			missing : function() { directory.notice( t('missing') ) },
		} );
	};

	// The rows come from the server, all of them: the directory filters, sorts and pages in the browser. Once they are in, an address that names an entry opens it
	const load = function() {

		const mount = document.getElementById('things-list');

		call( 'list', {}, function( status, response ) {

			if( status !== 200 )
				return directory === null ? Nino.adminUi.showError( mount, status, response, '/_admin/things/error/failed' ) : directory.fail( status, response, '/_admin/things/error/failed' );

			rows = response.rows;

			if( directory === null )
				draw( mount );

			directory.setRows( rows, { keep : true } );
			record.follow();
		} );
	};

	// The shell shows the panel - first, on entering it again, and on every step of the history that it answers. The record reads the address itself and follows one of this
	// panel's; it has nothing to say to another, and the rows are read again only where it had nothing to say
	Nino.admin.things = {
		showCurrent : function() {

			if( directory === null )
				return load();

			if( record.follow() === false && record.isOpen() === false )
				load();
		},
	};

} )();
```

### What stands beside the script

The block above is the script of the panel. The rest is the panel of any panel ([the panel recipe](recipes/admin-panel.md#backend-skeleton) has all of it); for this one:

- **The words** are fills of the panel's text folder, `text()` of its class, one file for each language (`text/de_DE.php`, `text/en_US.php`) - without them the buttons have no name and the recipe stops at the first one with an error:

```php
return [
	'[[/_admin/things/label/name]]'      => 'Name',     '[[/_admin/things/label/size]]'   => 'Size',
	'[[/_admin/things/label/search]]'    => 'Search things', '[[/_admin/things/label/empty]]' => 'No things yet.', '[[/_admin/things/label/nomatch]]' => 'No thing found.',
	'[[/_admin/things/label/edit]]'      => 'Edit thing',    '[[/_admin/things/label/remove]]' => 'Delete thing',
	'[[/_admin/things/label/remove-text]]' => 'Delete the thing "%s"?', '[[/_admin/things/label/missing]]' => 'This thing does not exist (any more).',
	'[[/_admin/things/error/failed]]'    => 'The request failed.',
];
```

- **The server side** is the class `Admin` of the panel: `actions()` answers `things/list`, `things/save` and `things/delete`, `perm()` the right, `panes()` a pane with the mount `things-list`, `assets()` the script and `text()` the folder. **Every action starts with `guardPerm()`** - the right and the token are checked there, for each call: a deletion of several entries is that many calls of `things/delete`. The list answers `\Nino\Http::ok( $request, [ 'rows' => [ ... ] ] )` with all the rows, each with the `key` that names it in the address; `save` and `delete` answer `ok` or `fail( $request, 400|404, ... )`, whose sentence the panel says.

What the block does not do is what the blocks do: it writes no address, asks no question about unsaved input, steps no entry and sets no focus. **The `screen` is the uri of the panel's own screen** as the router knows it (`things` for a panel without tabs, the uri of the tab - `things-list` - otherwise): with any other name the record writes no address. Where the focus goes is the record's: to the row when it is closed, to the next row when the entry was taken away, to the search when none is left; the directory is not drawn again for that, so the rows are not read again either - the step back through the history that the cross asks for is answered by the record and reads nothing.

## Forms

| Task | The one way | Block |
|---|---|---|
| Field | The label stands at the LEFT of the field in every form, from a width of 48 rem (`.nino-admin-fieldgrid`) and in a dialog from 40 rem; in a narrow column (a phone, the sheet of properties, a dialog under 40 rem) it stands above. In the settings column of a `split()` the width of the column decides, not the window's: a `.nino-admin-fieldgrid` there has the name at the left where the column is at least 29 rem wide, and above the field where it is narrower. A label has at most two lines; one that needs three is worded too long and is shortened - the rest belongs behind the "?". The same look on a desktop and on a phone is no aim. A placeholder is never the label. | `textField()`, `numberField()`, `selectField()`, `textareaField()`, `checkField()`, `codeField()`, `.nino-admin-fieldgrid` |
| Help | ALWAYS behind the (?) icon at the name of the field - never as text under the field, in a dialog and in a sheet of properties too. The icon is a button of 24 px named "Help for <field>" with `aria-expanded`; a click or Enter opens the sentence as a small bubble at the field, Esc and a click beside it close it. The sentence is always in the document and tied to the field by `aria-describedby`, so a screen reader hears it without a click. It explains what the value does. What stays visible at the field as a note is read with it: the control - or the group - is described (`aria-describedby`) by the help and by the note. What is **not** help and stays visible at the field: the error, a counter, the limits of an upload, a conversion of the value ("= 1 h"), the result of a check (the contrast of a colour) and a warning with a consequence ("older ones are deleted", "a live site must leave this off"). A format ("one per line") is written twice: as the example value in the empty field (`placeholder`, an example and no substitute for the name) and in the help. The sentence is the option `help` of the field's block (`hint` draws the same); what stays visible is its option `note`. The label stands for the field: a press on the name or on the label's surface focuses the field, never the (?). The bubble opens under the (?), under the field where the field is there, else over the name - it never lies on the field it is about and never goes below the bar at the foot of the page. | `fieldHelp()`, `help`, `note` |
| The way back of one value | One icon button (`rotate-ccw`, 24 px, as quiet as the (?)) at the right end of the row that holds the name of the value, behind a badge or a measured value there; a value with no row of its own (one cell per device width, a switch) has it at the end of the row of its control. Never a word button and never under the field. Its name says what a press does with the name of the value: `/_admin/common/label/reset-default` ("Reset <field> to the default"), or the panel's own words where the value goes back to something other than its default (a suggestion, the value of the narrower width); it is the `aria-label` and the title. It sets the value in the draft and asks nothing - the draft is saved or discarded as a whole. Where there is nothing to set back the panel sets `button.disabled`: the button is then invisible and out of the tab order, but keeps its place, so that the row does not jump when a value is set. After a press the focus is in the control of the value. | `resetButton( name, onReset, { id, className, disabled, focus } )` |
| Explanation of a section | The same (?) at the title of the section (the legend of a fieldset), named "Help for <title>"; the section is a group named by the words of its title and described by the sentence. Never a paragraph under the title: only a warning and an empty state stay visible. | `sectionHelp()` |
| Required | A star after the name and `aria-required`. Every required field, in every form: a text, a select, a number, a tick, a list of ticks, the languages, a file, code, a moment (the choice of tiles has none yet). A required select or number that is empty is said at the field in a dialog as a required text is. | `.nino-admin-required`, `required` |
| Checking | When saving, not while typing (exceptions: the colour field and a counter). A form carries `novalidate`; the browser's own bubble never appears. An error is a sentence under the field and a sentence in the line of the bar, the focus goes to the first wrong field. A button is not disabled because the input is invalid. | `fieldError()`, `clearFieldErrors()`, `status.fail()` |
| Wording of errors | empty: "<Name> is missing." - wrong: "<Name> is not valid: <what is expected>." - taken: "<Name> is already taken." Whole sentences with a full stop. | fills `/_admin/common/error/*` |
| Yes or no | A switch: the track, then the word "On" or "Off" directly behind it, then the name - so the name begins at one place whichever word stands. Where the name needs two lines, the track and the word stand in the first. Several yes-or-no properties of one thing that belong together (what a role may do, which parts a page has) may be ONE list of ticks; a column of switches is for properties that stand apart. | `switchField()`, `checklist()` |
| One tick with its name (a consent, "this is the main one") | One box with the label at the left, as every field; a required one has its star. A yes or no that is a setting is a switch. | `checkField()` |
| Several of a set | A group of ticks - a fieldset with a legend for its name, the (?) of its help behind the words - and a value that is the list of the ticked, in the order of the options; a row may have a quiet state at its end ("12 text keys"). For a short list; a long one is searched (`elementList()`). | `checklist()`, `.nino-admin-checklist` |
| One of two to five | The steps bar. | `steps()` |
| One of many | A select; `required : true` for one that must be chosen - its first option is then an empty one, so that the select shows that nothing is chosen yet. | `selectField()` |
| A number | A number input in bounds: `min`, `max`, `step` (1 by default; 0.1 or 0.5 for a fraction) and a `unit` in brackets behind the name - the word of `/_admin/common/unit/<unit>`: seconds, minutes, hours, days, weeks, months, items, uris, per-hour, percent, characters and mm. A browser in German takes 12,5 and says 12.5 in the value of the input; `Nino.adminUi.numberOf( value )` reads that, or a text with a comma, as the number and answers null for an empty field and for anything that is no number. A form dialog takes the same options on a field of `type : 'number'` and gives its value as the input does, a string. | `numberField()`, `numberOf()`, `formDialog()` |
| Colour | Hex, picker and contrast. | `color()` |
| File | One button of the second kind - "Choose file", or the words the view gives it - with the name of the chosen file and its size beside it, "Remove" once there is one, the limits of the upload under it as a note and what is wrong with the file (too large, a type the field does not take) as the error of the field. The block does not upload: the view gets the `File` and sends it at once (and says so as a toast) or with the saving of the form - the view decides by [Saving](#saving), and a file it keeps in the form it reports as unsaved input. No bare `input[type=file]`. A place that takes photos from an editor sends them through `fitImage( file, want, done )`, not `checkImage()` alone: `done( file, rejection )` gets the file to send - the original, byte for byte, wherever it is within the bytes and pixels of the server, however large it is, else a copy drawn smaller in the browser, with no more pixels than the original. A copy is twice `want` (`{ width, height }` of the place, or nothing) on the side that needs more and not below `want`, except where the pixel limit of the server caps it; with no `want` its longest edge is 3000 px and not less than 1500; `want.edge`, the longest side a place accepts, goes before all of this: the original goes out only within it and no copy is longer. It is a PNG for a PNG, a GIF and a WebP with an alpha channel and a JPEG for any other. `checkImage()` judges whatever is sent, so the server keeps the last word. A picture the browser cannot decode goes on as it is; a HEIC is refused with `rejection.error`, the sentence that says what to do (it is no server code, so `errorText()` would put a status before it). Such a place sets no `maxBytes` on its `fileField()`, since the field would refuse the large photo before `fitImage()` sees it, and notes `uploadHint( { scaled : true } )` - "Large photos are scaled down on upload." - in place of the limits, which a photo does not have to meet. `fitPlan( source, want, limits )` is the rule alone, as data and with no picture. | `fileField()`, `uploadHint()`, `checkImage()`, `fitImage()`, `fitPlan()` |
| Code, CSS, JSON | A field of several lines in a fixed-width face, at 12 px, with a scroll bar of its own: no editor, no highlighting, no spell checking. The Tab key is the browser's and moves the focus on - a field that took it would be a trap for the keyboard. Where the account may edit the textfills it has the "[ ]" like any text field. | `codeField()` |
| Values in several languages | The form shows the working language of the workbench. All languages under one another only for short values that are required in EVERY language (the name and address of a page or route, an alt text): one row per language, the language as a badge in front, the working language first and marked, a row one line or several, what is wrong said at the row it is wrong in. A language is named by the one block of the workbench - "Deutsch", "English (US)" -, the code quiet behind the name only where two of the languages that stand together are named alike. | `localeRows()`, `Nino.adminUi.localeName()` |
| Date and time | Two native fields, a date and a time, with ONE value: an ISO string of the clock of the site, "2026-11-17T06:02" - the zone of the site, not the browser's, so nothing is converted; the zone is said under the field. Empty is allowed, a date alone is midnight, a time without a date is no value; the earliest and the latest moment are `min` and `max`. | `dateTime()` |
| A field whose work textfills decide | An icon "[ ]" in the form, size and place of the (?) icon, directly beside it at the name of the field. It appears only for accounts that may edit the field, and only at: multi-line text fields, HTML+ fields, technical values and the sources of loops. A click opens a dialog with the available textfills (search, name, notation, today's value in the working language); **a click on a row copies the notation to the clipboard**, says so as a toast and closes the dialog - nothing is pasted at the caret. Without https or localhost the browser has no clipboard: the click then selects the notation in the row, a sentence in the dialog says to copy it with the keyboard (no toast, no mark of success), and the dialog stays. After a copy the focus is back in the field. The icon is the option `fills` of the field's block, which the caller sets only for an account that may edit the field. Anyone who may design chooses every source of a loop - choosing a source is not editing it. | `fills`, `fillsDialog()` |
| Character counter | "235 / 8000" at the right below the field, as every block that counts draws it (a text, a text of several lines, the editor of rich text). | `.nino-admin-char-counter` |
| Width of a field | Three steps, set by the block of the field and never by a panel: short (10 rem) for a number, a date and a time; medium (at least 20 rem) for a choice from a list, which grows with its longest option up to the width of the form, so that a long title is never cut; full - the width of the form - for a text, several lines and code. A field is never wider than its row, and a short field is 10 rem on a phone as well (150 px at 390 px, the row 320 px). Under 48 rem, where the name stands above the field, a select is the row. The form itself ends at 62 rem: a list, a table, the dashboard, a work surface and a dialog are not bound by it. A moment (`dateTime()`) is two fields of its own widths. No further widths. | `.nino-admin-input--short`, `.nino-admin-input--medium`, `--nino-admin-field-short`, `--nino-admin-field-medium` |

```js
form.noValidate = true;
const name = Nino.adminUi.textField( { label : t('/_admin/roles/label/name'), name : 'name', required : true } );
// when saving
Nino.adminUi.clearFieldErrors( form );
if( name.input.value.trim() === '' ) {
	status.fail( t('/_admin/common/error/fields') );
	Nino.adminUi.fieldError( name.el, name.input, 'roles-name-error', Nino.adminUi.format( t('/_admin/common/error/missing'), t('/_admin/roles/label/name') ) );
	name.input.focus();
	return done( false );
}
```

## Saving

Three models. A view has exactly one.

| Model | When | Bar | Block |
|---|---|---|---|
| **A form** | the fields of a record or of a setting | `[Delete <thing>] [● Changed] ... line · [side actions] · [Save]` | `actionBar( { danger, status, secondary, primary } )`, `Nino.admin.dirty.watchForm()` |
| **B work surface** | a draft with a preview that is saved as a whole | `[Import] [● Changed] line ... [Undo] [Redo] [more] · [Save]` | `saveBar( { lead, buttons } )`, `previewFrame()`, `conflict()` |
| **C immediate** | one single action without a form: upload, switch on or off, the order of a list, back up, duplicate, copy | no bar (or only a list's bar: `actionBar( { list : true, primary } )`, `listActions()`) | the answer as a toast, `say()` |

- **The place at the left of the bar** is for what is brought into the surface - a button "Import" that takes a block, a style or a file from somewhere else into what is being worked on: `lead` of `saveBar()` (and of `actionBar()`), ordinary buttons before the state and behind the destructive one. Not for "Delete" (that is `danger`) and not for "Save" (that is the main button at the right). A bar that is one for several areas shows such a button in the area it belongs to with its `hidden`, which takes its place from the bar too; the Tab key goes through the bar as the eye does, from the left.
- **Exactly one main button per view, at the far right of the bar.** No Save button in the content, none per row. What reads "Apply" per row belongs to the form (model A) or is a view of its own.
- **The word:** "Save" for what exists; "Create <thing>" in a view or a dialog that creates; never "Apply", "OK", "Done". An effect beyond saving has a name of its own and stands to the LEFT of the main button ("Apply to website"), or it is the main button of a view of its own.
- **At the left** stand "Delete <thing>" (`danger`), the buttons of `lead` (see above) and beside them the state as a badge: "● Changed" / "✓ Saved".
- **The badge** says "● Changed" or "✓ Saved"; a screen whose saved state is something else gives the bar a quiet word (`set( { calm : 'Applied' } )`, shown with a check mark), and `kind : 'warn'` beside it makes that word a warning: the colour of a change, no check mark.
- **The line:** "Saving ..." (only after 0.4 s), then empty; an error stays until something changes. A save that went well has two answers and no third: the badge of the bar changes to "✓ Saved" and the toast says "Saved." - the line carries an error or a hint and never a success, with a time or without. Success is never written as a hint line in the content.
- **After saving the view stays as it is.** A new thing gets its address; there is no jump to the list.
- **Unsaved input** is reported by every view of the models A and B to `Nino.admin.dirty`; the shell asks "Save · Discard · Cancel". `save( done )` ends on every way with `done( ok )`. **Ctrl/Cmd+S** saves through the registry.
- **Conflict (409):** model B asks with `conflict()`; model A shows the server's sentence in the line and leaves the form as it is.
- **Immediate (C)** says what happened, for 4 s, and to a screen reader (`role="status"`). The form is **one toast**, `say( text )`, at the bottom right above the bar, at most one at a time, and never for an error: an error stays at the field, in the line of the bar or in `showError()`, and `say()` refuses it: a `kind` that is none of `success` (the default, a check mark) and `info` (an "i" in a circle, in blue) is drawn as `info`. The same toast says the success of a form that was saved or deleted.

```js
const bar = Nino.adminUi.actionBar( {
	danger  : Nino.adminUi.button( t('/_admin/routes/label/delete'), remove, { kind : 'danger' } ),
	status  : true,                // the badge "● Changed" / "✓ Saved" and the line; the shell paints the badge
	primary : Nino.adminUi.button( t('/_admin/common/label/save'), null, { type : 'submit' } ),
} );
form.appendChild( bar.el );        // danger first, ONE main button last - a second one is refused
Nino.admin.dirty.watchForm( 'routes', function() { return form }, save );
Nino.adminUi.say( t('/_admin/common/msg/saved') );
```

## Dialogs

| Case | Form |
|---|---|
| A question before an action | `confirm( level, { title, message, yes, no } )` (asked of an open dialog - a form that asks before it throws something away - it says `nested : true`, and Esc closes the question alone); where the question is about things - what a deletion takes and what it keeps - `details`, a list under the message; where the person should look at something first (a backup before an import), `link : { href, label }` - one link to an address of the workbench, in a paragraph of its own under the message: any other `href` draws no link and leaves the question as it is, and a click answers No, so that nothing is done, and follows the link |
| Make or copy something that needs only a name and at most four fields (duplicate, "save as"): every field of the table above is a `type` of a field of the dialog - a tick, a list of ticks, the languages, a file, code, a moment - not only a text and a select | `formDialog()` |
| Pick something (a block, a source, a component) | `pickDialog()`, size `wide`; things that fall into groups say `group`, things that are known by their look say `image` (tiles in a grid, a quiet surface where there is no picture) |
| One tile chosen in each of several groups, then taken over (the header and the footer of a page, a look for the day and one for the night) | `tileChoice( { label, help, note, groups : [ { key, label, help, note, value, items : [ { value, label, hint, image, draw } ] } ], draw, onChange } )` - a field of the dialog (`type : 'tiles'` in `formDialog()`, the value an object group => value), the content of `choiceDialog()` (`el`) or free on a page; see below |
| The properties of ONE part of a work surface (a component, a logo, the menu of a frame) while the surface stays in view | `propertiesDialog()`: the title is the kind and name of the part, inside an `accordion()` with one section open (the content); the values go into the draft and the preview at once, the sheet has only "Close" - saving is done with the bar of the surface |
| Choose from many things that are known by their picture, with filters, and take several | a directory with `views` in a `choiceDialog()` of the size `full`: the directory is its `content`, its answers are the ones that close it or do something about the whole list; it has no address of its own; a question on it is `confirm( ..., { nested : true } )`. `pickDialog()` stays for the small choice |
| Text to read (a manual, the available textfills, markup to look at) | `manualDialog()` |
| The command palette (Ctrl/Cmd+K) and the list of shortcuts (`?`) | the shell's own, on `choiceDialog()`: the palette is a field (`role="combobox"`) over a list (`role="listbox"`, groups, `aria-activedescendant`), the focus stays in the field; it has no row of buttons and closes with Esc and with a press beside it - the one dialog that does, because it asks no question and keeps nothing; for the group "Contents" it asks the server (`admin/find`, by the rights of the account); on a narrow window it stands at the top. No panel builds one of its own |
| One entry of a directory that is a form - the fields of a thing, a message to read - with an address of its own, steps to the entries around it and a bar | `record()`, the large dialog, see [Directory and record](#directory-and-record) |
| Everything else - every form of a record of its own with more than four fields, everything with an address of its own | a view of its own, no dialog |
| A section that opens inside a form | only `accordion()`; never a "Delete" or "Duplicate" form inside a form |

**Rules**

- **Block:** every dialog is `choiceDialog()` or a block on it. No `window.confirm()`, `alert()`, `prompt()`, no `<dialog>` of its own - not in the wizard and not on the recovery page either.
- **Details:** a question that is about things names them in `details`: lines of text, and groups `{ title, lines }` where the lines have a heading each ("Deleted", "Kept"). They are drawn as a list under the message, every line as text and never as markup. The caller cuts a long list short with a line of its own - "and 3 more" - so that the dialog stays a question and no report.
- **Title:** always. Verb and thing as a statement, without punctuation and without "...": "Delete element", "Duplicate theme". It is not a question. The text under it is the question in one sentence and - where something is lost - a second that says what.
- **Buttons:** one row in two parts. In every dialog at the left stands the answer that Escape is (Cancel, Close), outermost, then the choices with `back : true` in the order given (Back, Discard), and at the right the rest in the order given, the main answer last (a destructive main answer, "Delete element", too). A dialog with only Close or only Cancel has it at the left, as `secondary`. The cross of a record stays at the right of its head, which is no row of buttons. The answer that goes on is worded like the title ("Delete element"), never "Yes" or "OK". Exactly one button is `primary` or `danger`.
- **Danger:** `danger` and the focus never on the destroying button: it opens on Cancel. Otherwise the focus opens on the first field or the first button.
- **Keyboard:** a modal dialog keeps the Tab key in itself: the rest of the page is inert while it is open, Tab at the last control goes to the first and Shift+Tab at the first to the last.
- **Closing:** Esc is the answer that does nothing. No "x", no closing by a click beside the dialog. The focus returns to what opened it: the `opener` of a dialog is an element, anything that has a `focus()`, or a function that answers one of them when the dialog closes - the row of a list that was drawn again while the dialog was open. What is no longer in the page gets no focus; it goes to the name of the panel the dialog was opened in, as after any change of view. `onClose( value )` is called once the dialog is gone and the focus is back, on every way out - an answer, Esc, the cross - with the answer (`submit` or `cancel` of a form, `true` or `false` of a question). The one exception is the dialog of a [record](#the-record), which is a view of its own: it closes by the cross in its head and by Esc, and has no Cancel in its bar.
- **Sizes:** `narrow` 26 rem (a question), `form` 40 rem, `wide` 60 rem, `large` 72 rem (a record; the whole screen on a phone), `full` the screen less `--nino-admin-dialog-full-margin` (`--nino-admin-space-4`) on every side, in a height of its own and not a maximum, so that it does not grow and shrink with what the filters leave (a directory with `views`; the whole screen on a phone), `sheet` 28 rem at the right over the whole height. Title and answers stand, the content scrolls; at 390 px the dialog fills the width. The sheet of `propertiesDialog()` is not modal from 38 rem: no backdrop, the surface moves in and stays in use.
- **Checking in a dialog** is the checking of a form (`fieldError()`); the dialog stays open until the server has said yes.

**When a question is asked** (`level`; the shell's policy: development asks only `destructive`, production asks everything):

| Level | Actions |
|---|---|
| `destructive` | delete · remove from disk · restore (a backup, the last state) · overwrite (an import, a conflict) · reset to the default |
| `big` | apply to the website · activate or deactivate · rename an identifier · change the mode or the native language · log everybody out |
| `routine` | whatever is done all day |
| no question, but "Undo" | on a work surface with a history (model B): remove, move, insert. The line of the bar says so: "... Undo brings it back." |
| no question | taking something out of an unsaved draft (the "x" of a row) |

Typing the identifier (`confirm( ..., { typed } )`) is only for a thing that takes many others with it (an element type with all of its elements).

```js
Nino.adminUi.confirm( 'destructive', {
	title    : t('/_admin/elements/confirm/delete-title'),        // "Delete element"
	message  : Nino.adminUi.format( t('/_admin/elements/confirm/delete'), name ),
	yes      : t('/_admin/elements/confirm/delete-title'),
	no       : t('/_admin/common/label/cancel'),
	onChoose : function( ok ) { if( ok === true ) remove() },
} );
```


**Tiles chosen by group.** `Nino.adminUi.tileChoice()` is the block for "one of these in each of these groups, then take them over": each group is a radiogroup (`role="radiogroup"`, named by its heading) of the tiles of `pickDialog()` - a picture on a quiet surface of a fixed shape over the name, with an optional line of its own (`hint`) - and the chosen tile has the accent round it. A group has one stop for the Tab key (the chosen tile, the first where none is chosen), the arrow keys walk the tiles in every direction and choose the one they reach (Left and Right along the order, Up and Down to the tile over or under, Home and End to the ends; they stay in the group and do not wrap), Tab goes on to the next group. A tile that is `disabled` is passed over. The block sends nothing: `onChange( groupKey, value, values )` tells every change, `value()` is the object group => value (`null` for a group in which nothing is chosen) that the caller reads where it takes the choice over - the main answer of the dialog -, `set( key, value )` chooses without telling. What explains a group stands behind the (?) of its heading (`help`), what has to stay in view under it (`note`) is a quiet line; the whole has a `label` with the same two (`help` is shown only with a `label`). The picture of a tile is `image` (an address; decoration, loaded when it comes near) or what the caller draws into its surface with the hook `draw( face, item, group )` - on the item or on the whole -, and a picture that cannot be had in one step (the page in a frame) is drawn later into the very same surface, which the handle gives as `faces[group][value]`. The block owns no strings.

```js
const frames = Nino.adminUi.tileChoice( { label : 'Frames of this page', help : 'The header and the footer of the site.', groups : [
	{ key : 'header', label : 'Header', value : 'default', items : [ { value : 'default', label : 'Standard' }, { value : 'landing', label : 'Landing', image : '/preview/landing.webp' } ] },
	{ key : 'footer', label : 'Footer', value : 'none', items : [ { value : 'default', label : 'Standard' }, { value : 'none', label : 'None' } ], draw : drawTheFramePicture },
], onChange : function( group, value, values ) { setSaveable( values ) } } );
Nino.adminUi.choiceDialog( { title, message, content : frames.el, choices, onChoose : function( answer ) { if( answer === 'set' ) apply( frames.value() ) } } );
```

## Feedback

| What | Form | Place | Block |
|---|---|---|---|
| Error at a field | A sentence, red, `aria-invalid` | under the field | `fieldError()` |
| Saving refused or failed | A sentence, `role="alert"` | the line of the bar | `status.fail()`, `status.error()`, `saveBar().line` |
| A list or view could not load | A sentence | in place of the content | `showError()` |
| Success of a form | The badge "✓ Saved" and a toast "Saved."; the line of the bar stays empty (`status.saved()` empties it and says the toast) | the bar, the toast above it | `say()`, `status.saved()` |
| Success of an immediate action | A toast: one sentence with "✓", 4 s, `role="status"`, it stays while the pointer rests on it or the focus is in it, at most one | bottom right above the bar | `say()` |
| Something needs attention until it is fixed | A box with a sign and a sentence, optionally a link | at the top of the content | `notice()` |
| Work done in bundles (checking or importing n rows) | A bar and the sentence "3 of 12"; a screen reader is told at a quarter, a half and three quarters of the work, at the end and at a stop, never at every step; a stop is an alert. The line of a bar does not carry it | in the content of the view or the dialog where the work was started, kept in the page for the whole run | `progress( { total, label } )`: `set( done, total )`, `end()`, `fail( text )`, `el` |
| The explanation of a whole view | The "?" of the head, which opens its manual | in the head | `panelHead()` - never a paragraph over the content; `hint()` is quiet text for what stands beside a thing (a line in a card, a note at a tree row), never success, error or emptiness, never the help of ONE field (that stands behind the (?)) |
| The explanation of a section of a form | The (?) at the title of the section | in the title | `sectionHelp()` - never a paragraph under the title |
| Nothing there | A card with an icon, a sentence and, where it has one, a title | in place of the list | `emptyState()` |
| The state of a thing | A badge with a word | beside the name | `.nino-admin-badge[data-state]` |
| Loading | The sentence "<Thing> is loading ...", `aria-busy` | in place of the content | - (no spinner, no skeleton) |
| Locked | The button is `disabled`; the reason stands behind a (?) icon at the button (and as `title`) | at the button | - |
| Session expired, conflict | A dialog | - | the shell, `conflict()` |

Colour never says something alone: red has a word, a badge has its word or a sign (●, –), and a language that is complete is plain text where the one that is not has a frame and a dash. Red means "takes something away" or "has failed" - nothing else.

## Buttons and icons

| Kind | Class | For | Height |
|---|---|---|---|
| Main | `.nino-admin-btn-primary` | the one action of the view or dialog | 38 px |
| Normal | `.nino-admin-btn-secondary` | everything else | 38 px |
| Dangerous | `.nino-admin-btn-danger` | takes something away for good or switches the website off | 38 px |
| Small | the kind and `.nino-admin-btn--small` | in rows, cards, beside fields | 30 px |
| Icon | `iconButton()`, which writes the name of its icon as `data-icon` | up, down, remove, add, reload, settings, markup ... in rows and toolbars (in a row quiet until the pointer or the focus reaches the row, see [standard actions](#standard-actions)); `resetButton()` is the one of them that sets a value back | 28 x 28 px (24 px small) |
| Link | `.nino-admin-linkbutton` | a quiet action in a text ("Show all") | at least 24 px |

- Every button comes from `Nino.adminUi.button( text, onClick, { kind, small, icon, name, type } )` or `iconButton( icon, name, onClick, { danger, small } )`. No panel defines a button class; no button is without the class of its kind.
- **Icons are Lucide, everywhere.** A panel gets them from `Nino.adminUi.icon( name )`: an inline SVG in `currentColor`, 16 px, `aria-hidden`. Characters such as arrows, crosses and circled arrows are no icons and do not stand in buttons.
- **An icon without a word** only in rows and toolbars, and always with a name (`aria-label` and `title`). An icon before a word is set only by the block (`button( ..., { icon } )`), never by a character in the text. No "..." at a button.
- **Dangerous is red - on the website itself too:** "Delete" in the bar of a block carries the danger colour like every `danger` button.
- A navigation is a link (`a`), not a main button: "Edit" on a card is `secondary`.
- In every row of buttons the order is: side ... main (at the right). The dangerous one stands for itself (at the left of a bar, last in a row).

### Standard actions

The standard actions of a row, a list entry or a card are drawn as icon buttons: the same icon, the same order, the same name in every table, list and card of the workbench - kernel, catalogue and CRM.

| Action | Lucide icon | Where |
|---|---|---|
| Edit | `pencil` | row, list entry, card |
| Duplicate | `copy` | row, list entry, card |
| Move up | `arrow-up` | row of an ordered list |
| Move down | `arrow-down` | row of an ordered list |
| Delete, remove | `trash-2`, `danger` | row, list entry, card - always last |
| Add | `plus` | toolbar or row of a list; the "New <thing>" button above a directory keeps its words |
| Close | `x` | dialog, panel, tag |

- In a row the order is: edit, duplicate, up, down, delete.
- The pencil opens the row as the whole row does, so a row of a table or a list that has the pencil among its actions has no "›"; a row that opens and has no pencil keeps it. The row knows the pencil by `data-icon="pencil"` on the button, not by the name of the button.
- Icons in a row of a table or a list are quiet, in a dialog as well: only the symbol shows, in the colour of the secondary text (the delete button in red), until the pointer or the focus reaches the row, which draws them as buttons. The ordered rows of a draft (`.nino-admin-move` in a list row: up, down, delete) are quiet the same way. Always drawn as buttons: a button with a word, the icons in the head of a dialog and in toolbars, the (?) of a help and `resetButton()` beside a field, `.nino-admin-move` outside a list row (a form field), the icons in a card of a table or on a tile, and every icon where the pointer is coarse or cannot hover. The focus ring stays on a quiet icon.
- Rename has no icon of its own. It stands in the menu of the row - a table with more than `actionsInline` actions puts the rest behind "More actions" (`rowActionsMenu()`; a list refuses a fourth) - or is part of edit.
- The name of an icon button (`aria-label` and `title`) is the word of the action - the word the button with text carried: the fill in `/_admin/common/label/...` or the key of the panel. `iconButton( icon, name, onClick, { danger, small } )` sets both from `name` and throws without it.
- Where equal rows stand under each other, the `aria-label` also names the entry ("Delete Contact page"). `iconButton()` and `button()` take one name for `aria-label` and `title`, with no option for a second one; a panel that wants the entry in the `aria-label` sets the attribute on the returned element (`setAttribute( 'aria-label', ... )`). A menu of a row names its items by the `aria-label` first, so such a name shows in the menu too.
- The blocks: `iconButton()`; `rowActions( buttons )` for a list (at most three, a fourth throws, the dangerous one is moved last); `actions( row )` of `table()` (at most three in view, `actionsInline` 2 or 3, the rest in the menu); `rowActionsMenu( buttons, inline )` for a tile or a row a panel draws itself.
- Confirmations and flows stay as they are; only the form of the button is regulated.
- An action without a standard icon (download, restore, ...) stays a button with a word.

## Words

One word per thing. The fills are in `/_admin/common/label/*`; a panel takes them from there and writes none of its own for the same thing.

| Thing | German | English | Not |
|---|---|---|---|
| Take a thing away for good | **Löschen** / "<Ding> löschen" | Delete | Remove (for what is permanent) |
| Take a thing out of something, it stays (an image from its slot, a route from a navigation, a field from a draft) | **Entfernen** | Remove | Delete |
| Take the files of a feature from the disk | **Deinstallieren** | Uninstall | Remove |
| Button above a list | **Neue/r/s <Ding>** | New <thing> | Add, Create, "+" |
| Main button of a view that creates | **<Ding> anlegen** | Create <thing> | Save |
| Make a new entry and open the form of the next one | **Anlegen und neue/s <Ding>** | Create and add another | Save and new |
| Put a row into a draft | **<Ding> hinzufügen** | Add <thing> | New |
| Put a block at a place (page editor) | **<Ding> einfügen** | Insert <thing> | Add |
| Keep | **Speichern** | Save | Apply, OK, Done |
| Keep and show the next entry of the rows | **Speichern und weiter** | Save and continue | Next, Save and next |
| Bring what is saved to the website | **Auf Website anwenden** | Apply to website | Activate, Publish |
| A copy | **Duplizieren** | Duplicate | Copy (that is the clipboard) |
| Leave a dialog, do nothing | **Abbrechen** | Cancel | Close, No |
| Leave a dialog that is only read | **Schließen** | Close | OK |
| Throw away what is unsaved | **Verwerfen** | Discard | Reset |
| Set to the system's default | **Zurücksetzen** | Reset | Discard |
| Get an earlier state | **Wiederherstellen** | Restore | Reset, Load |
| On or off of a feature, an account; a theme made the working theme | **Aktivieren / Deaktivieren**; state "Aktiv / Inaktiv"; a theme only **Aktivieren** | Activate / Deactivate | Switch on |
| Switch | **An / Aus** | On / Off | ON / OFF in capitals |
| Back link | **Zurück zu <Name>** | Back to <name> | Back to the list, All <things> |
| States of the bar | **Geändert · Gespeichert · Wird gespeichert ...** | Changed · Saved · Saving ... | Unsaved changes (only in the shell's dialog), Saved at hh:mm. |
| Search | **<Dinge> suchen** | Search <things> | filter |
| Empty | **Noch keine <Dinge>.** / filtered: **Keine <Dinge> gefunden.** | No <things> yet. / No <things> found. | - |
| Error at a field | **<Name> fehlt.** · **<Name> ist ungültig: ...** | <Name> is missing. · <Name> is not valid: ... | This required field is empty |
| Address of a page | **Adresse** (the technical identifier is the "Element URI", explained once) | Address | Uri |
| Language | **Deutsch**, **English (US)** - as the project names it for its own picker; the code behind it only where two are named alike | Deutsch, English (US) | de_DE alone, "German (de_DE)" |
| Navigation | its name ("Hauptmenü"), the identifier quiet behind it (`main`) | - | the identifier alone |
| Date | **17.11.2026, 06:02** (de) · **2026-11-17, 06:02** (en) - a date the workbench draws itself, which `Nino.adminUi.dateText()` writes from a value of the files (`2026-11-17 06:02`, `2026-11-17`) or a `Date`, with no seconds. `\Nino\Format::datetime()` is the formatter of the site's pages, not of the workbench: it writes American English (`11/17/2026, 6:02 AM`) for a language that is not German, as visitors read it, and a language that wants another form says so in its `/template/common/format/datetime` | | seconds; ISO in a German interface; the formatter of the site in the workbench |

"Zurücksetzen" / "Reset" puts what a person has set back to the default of the system and is asked at the level `destructive`, as a delete is ([Dialogs](#dialogs)) - where it takes effect at once. The way back of one value in a draft is `resetButton()` ([Forms](#forms)): it asks nothing, since the draft is saved or discarded as a whole.

Form: the German address is "Du/Dein/Dir" with a capital. Buttons and titles are in sentence case, without a full stop and without "..." (German: the verb in the infinitive at the end - "Route löschen"; English: the verb first - "Delete route"). Sentences end with a full stop. The ellipsis of a loading sentence is a space and "...". Quotation marks are „...“ in German, “...” in English. No raw key, type name or code stands as the only word: first the word, then the identifier in `code`. Every word is a fill, in both languages.

The setup wizard and the recovery page are bilingual: German is the default, English is offered at the top right, and the choice holds for every step and over a reload (one entry of the browser's storage, a value of an allow-list of two). They have no fills of the project to ask, so each has one table of its sentences with the same keys in both languages, and a refusal of the server is a code that table words. They use the same list of words and the same blocks as the panels - the dialog of a question, the fields, the buttons, the bar of the wizard - and the login and the session dialog of the workbench do too.

## Narrow widths

The workbench is fully usable on a phone, with one exception: a **work surface** (a page editor, a theme editor) only has to work there - every action is reachable, nothing runs over the edge, targets are at least 24 px - and is not arranged for it. It is built and checked for a desktop and a tablet.

- The page never scrolls sideways. What is wider (a table, code) scrolls in a frame of its own. **The rows of a directory are cards** under 40 rem and wherever its table does not fit its frame, and do not scroll at all ([cards](#the-rows-as-cards)).
- A table that is no directory keeps its columns and scrolls in its frame; the column of its buttons sticks to the right edge of the frame only while the first column still has its room beside it (the box of the rows and that column, at the width they have) - where it has not, the column rolls with the rest, so that it never lies over what a person came to read.
- Tabs wrap into a second row; nothing disappears behind the edge without a visible sign. The "?" stays in the row of the title.
- Labels stand above the fields (a narrow column); fields take the full width. The (?) icon stays at the name of the field.
- The bar stays at the bottom: the line above, the badge at the left and the buttons at the right below it; buttons become small (30 px), the words stay. No bar has more than four buttons.
- The rail is a bar at the head of the page and sticks there; in the wizard its steps wrap in it. What the scroller keeps free is the measured height of the rail and of the highest bar at the foot, not a number written in the stylesheet and not a number of rows; a bar that grows in the very step in which a field takes the focus keeps its earlier height for that one move.
- `split()` shows one side and the switch; a grid of cards is one column; a dialog fills the width, its title and buttons stay in sight.
- Targets are at least 24 x 24 px (icon buttons 28 px), at least 4 px between two targets. The box of a tick may stay at 13 or 15 px: its target is the label or the cell around it (the cell of a row and of the head of a directory is 24 px, the label of a tick of a field and of a list of ticks is a row of the field's width), and a press anywhere on it ticks the box.

## Keyboard and focus

- Whatever the mouse can do, the keyboard can. The order is the reading order: head, context bar, content, bar.
- The focus ring is `outline: 2px solid var(--editor-blue)` (fields: `var(--editor-focus)`) and is never removed.
- After a change of view the focus is on its heading (`tabindex="-1"`, without a visible ring for the mouse); after a dialog on what opened it; after the deletion of a row on the next one, else the previous, else the empty state; after a refused save on the first wrong field.
- A composed block has one tab stop and the arrow keys (`steps()`, `tree()`, `accordion()`, tabs). The buttons that only show under the pointer show with the focus as well: on the row that has the stop while the focus is in the tree, so Tab goes to its buttons from any row.
- Enter in a one-line field is the main button of the form or dialog, with or without Shift. A held Enter - except in a record of a single one-line field, whose form the browser submits at every repeat -, an Enter that confirms a composition, an Enter with Ctrl, Cmd or Alt and an Enter that the field answers itself are not; a text of several lines, a select, a tick and a button keep the key. The repeats of an Enter that opened a dialog reach no button in it until the key is let go or a new press begins. Esc closes dialogs and nothing else. On a dialog that asks before it closes (a record with unsaved input, a form with changes), Esc in a composition ends the composition and nothing else, and a held Esc acts once: its repeats close nothing and answer no question.
- Shortcuts: Ctrl/Cmd+S saves (the shell) - the view, and the record of an entry while it is the one dialog that is open. Alt+Shift+Left and Alt+Shift+Right step through the entries of a record. Ctrl/Cmd+K opens the command palette, also from a field, and the same keys close it; `/` puts the focus in the first visible search field of the view (and selects its text) and is left to the page where the view has none; `?` lists the shortcuts. `/` and `?` are read from `event.key`, with or without Shift (Shift+7 and Shift+ß on a German keyboard), `/` and `?` act without Ctrl, Cmd and Alt, Ctrl+K without Alt and Shift, and none of the three acts on a held key, in a composition, while a dialog - the record too - or a sheet is open, and `/` and `?` also not while the focus is in a field, a select, an editable text or an open menu. A key pressed inside a preview frame does not reach the shell. Further shortcuts are assigned by the shell alone.
- **A button names its key:** `button( text, onClick, { keys : 'mod+s' } )` - or `Nino.adminUi.keys.mark( element, combo )` for an element that is no `button()` - sets `aria-keyshortcuts` and the tooltip "Save (Ctrl+S)" ("⌘S" on a Mac); the accessible name stays the word. `Nino.adminUi.keys( combo )` answers `{ label, aria }` for `mod`, `alt`, `shift`, a letter, `/`, `?`, `esc`, `left`, `right`, in the words of the interface. The shell marks the main button of the bar of every entry of `Nino.admin.dirty` with Ctrl+S - that is the button the key presses - and `saveBar()` marks its Save when it is handed to the registry (`entry()`); where the main button of the bar is not what Ctrl+S does, the entry names the button its `save()` presses - `keyed : function( bar ) { ... }` answers it, or null for none (a feature without settings) - or says `keyed : false` (a record that is only read). A panel marks no other button with Ctrl+S.
- **The command palette** (`Nino.admin.palette`) lists in groups the addresses visited in this session (`sessionStorage`, per account, emptied at logout), the actions of the view - the visible, enabled buttons of its bar, pressed by their click - and of the shell, and the areas: every panel of the rail and its tabs. A group is a source: `Nino.admin.palette.source( name, label, fn )`, `fn( query )` answers `[ { label, context, run } ]` in text; the palette filters by every word of the query, without regard to case and accents. A panel that offers an action from everywhere registers a source from its own script; `run()` takes the way a person takes - a click of a button or `Nino.admin.router.open( screen, parts )` - so that the question about unsaved input comes. The palette reads what the page holds; only the group "Contents" - the contents that match the query, first - asks the server (`admin/find`), which answers what the account may see.
- Changes of state are announced: the line of the bar is `role="status"`, an error is `role="alert"`, loading is `aria-busy`.

## Tokens

A rule of the workbench, of a panel or of a feature writes no number for type, weight, space, radius, shadow, height or colour - it names a step. The steps are custom properties of `:root` in `_admin/assets/style.css` (`nino.system`), and they are the same for the kernel's panels and for a feature's.

| Scale | Tokens | Values |
|---|---|---|
| Type | `--nino-admin-text-xs`, `-sm`, `-md`, `-lg`, `-xl`, `-2xl` | 12 px (never less, whatever the root size is) · 12.6 px · 13.5 px · 15 px (the base) · 21 px (the title of a record) · 27 px (the title of a panel) |
| Weight | `--nino-admin-weight-normal`, `-medium`, `-strong`, `-heavy` | 400 · 550 · 650 · 750 |
| Space | `--nino-admin-space-1` ... `-8`, `--nino-admin-space-legend` | .25 · .375 · .5 · .625 · .75 · 1 · 1.25 · 1.5 rem; 2.5 rem above the first field of a card with a legend |
| Radius | `--editor-radius-sm`, `--editor-radius`, `--nino-admin-radius-pill` | 7 px · 10 px · 999 px |
| Shadow | `--editor-shadow-sm`, `--editor-shadow` | |
| Height | `--nino-admin-control-height`, `--nino-admin-control-small`, `--nino-admin-control-icon`, `--nino-admin-control-icon-small`, `--nino-admin-row-height`, `--nino-admin-row-dense`, `--nino-admin-row-compact` | 38 px (44 px on a coarse pointer) · 30 px · 28 px · 24 px · 53 px (a row of a list with a second line) · 46 px (a dense row, a switch; 50 px on a coarse pointer) · 34 px (an entry of the rail, a tree row) |
| Tree | `--nino-admin-tree-indent`, `--nino-admin-tree-guide`, `--nino-admin-tree-lead` | 1.4 rem (the indent of one level) · 14 px (where a guide line runs, from the left edge of the entry's row) · 2.5 rem (where a hint and the tag of a loop begin, in line with the names) |
| Colour | `--editor-*` | text only in `--editor-text`, `--editor-text-secondary`, `--editor-blue`, `--editor-red-ink`, `--editor-green`, `--editor-orange-ink`; the word of a danger button in `--nino-admin-danger-ink` |

Space is for `padding`, `margin` and `gap`. A value is the nearest step (a tie goes up); the steps are the values the sheet used most, so that what is rounded is the exception and the look of the workbench stays. What lies below half of the smallest step (under .125 rem) is the width of a hairline and not a space, and stays as it is, as do `0`, `auto`, `em` (which follow the type), a percentage, and a pixel value of a border or an overlap. What a rule needs beyond a step is written once as an exception with a comment that says why and how it was measured; the exceptions of the design system are these:

- The root size, `15px`, which the steps count from.
- The size of a tile's value (`1.6rem`): a date of ten characters fills a tile of 155 px at this size and wraps at the step above, at 390 px wide.
- Sizes in `em` (code inside a text, a fieldset) and `inherit`: they follow the text around them.
- The widths of a label column (`7rem`, `11rem`), the top margin of the login card (`clamp( 2rem, 9vh, 6rem )`) and the room of the arrow of a select (`14px`), which are layout, not space.
- The heights `54px` (a choice with a name and a line under it) and the radius `12px` (the card of the login).

Each exception stands at its place in `style.css` with a comment, and the test names it by selector, property and value.

**Where the rule holds.** The rule is kept by `_admin/assets/style.css`, and the test holds it there. The stylesheets of the kernel's panels (`_admin/Nino/Modules/*/assets`) and those of the features still write sizes of their own: each is brought to the tokens by the change that brings its panel to this chapter, and from then on the same test holds it.

What is drawn on the website itself (the bar of a block in the page editor) MUST read the same tokens: the block hands them on as custom properties into its shadow DOM and keeps no colour, size or radius of its own.

## What a panel does not build itself

A panel (script, template, stylesheet - the kernel's or a feature's) MUST NOT:

1. create a button other than with `Nino.adminUi.button()` or `iconButton()`, or define a button, chip or link-button class;
2. open a dialog other than through `choiceDialog()` and the blocks on it, or use `window.confirm`, `alert` or `prompt`;
3. write a bar (`.nino-admin-actionbar`, `-savebar`, `-contextbar`) by hand, or show more than one bar per view;
4. rebuild list rows, cards, badges, tabs, switches, progress bars, error, success, empty and hint lines with classes of its own;
5. restyle a `nino-admin-*` class in its stylesheet (other than spacing and arrangement in its own root element), write a fixed colour, size, radius or shadow, or read a token that `style.css` does not declare;
6. write a rule without its own root element (`#theme-lab-list ...`) - a dialog gets its size from the size class of the kernel, not from an unscoped panel rule;
7. give a thing of the list of words a name of its own, or write a sentence in a script;
8. use the browser's checking (`required` without `novalidate`), a placeholder as a label, a help text under a field, or a language switch of its own for content;
9. write success as a `hint` into the content, or change the view after saving;
10. show a view without an address, without the back link of [Anatomy](#anatomy-of-a-view), or with a second back link;
11. write an address from strings (`'#' + ...`, `location.hash = ...`) or split a key at its slashes: the router writes it, and a key is one part ([Addresses](#addresses)); to move to another screen it calls `Nino.admin.router.open( screen, parts )`, which asks about unsaved input as Back does;
12. build the way back of a value itself - a word button "Reset", an icon button of its own for it: it is `resetButton()` ([Forms](#forms)).

A panel's stylesheet then holds only the arrangement of its own content (a grid, spaces from the scale) and what exists only there (the swatches of a palette, the preview tile of a block).

## Checklist

For every review of a view. A line marked **[T]** can be held as a structural test.

**Build**
- [ ] A list or form view: head with title and "?", tabs only in the head. A work surface: the head of its pane over it with the tools in the bar over the preview, or no head and the panel's name small in the context bar with the tools in it. An address for every level, in the form of [Addresses](#addresses) and written by the router; reloading keeps it. [T]
- [ ] Exactly one back link, "Back to <name>", in the context bar.
- [ ] At most one bar; exactly one main button, at the far right; "Delete <thing>" at the left. [T]

**Lists**
- [ ] A list, table or cards from the block; the row opens; actions small, the dangerous one last. The directory of a panel is `directory()`; what is a form opens in `record()`, with an address. [T]
- [ ] A directory that offers tiles gives each view a name (the label of its button) and keeps the table among them; without `views` it has none of them. [T]
- [ ] The empty state as a box; a load error in place of the list. [T]

**Forms**
- [ ] Every field has a `label`, at the left of the field (narrow: above), at most two lines; help only behind the (?); required with a star; the textfill icon only at the kinds of field named above.
- [ ] No language switch of its own; a view that depends on the language follows `Nino.admin.workLocale` and shows the badge of the working language (`localeBadge()`), languages named by `localeName()`. [T]
- [ ] `novalidate`; errors with `fieldError()` and the line; the focus on the first error. [T]
- [ ] The way back of a value to its default is `resetButton()` at the end of the row of the name, disabled where there is nothing to set back; it asks nothing and the focus goes to the field.
- [ ] Yes/no is a switch; one tick with a name is `checkField()`; several of a set are `checklist()`; one of a few is `steps()`; a colour is `color()`; a file is `fileField()` with its limits; code is `codeField()`; a moment is `dateTime()`; the languages are `localeRows()`.

**Saving**
- [ ] One model (A, B or C); no Save button in the content. [T]
- [ ] `Nino.admin.dirty` is registered; `save( done )` always ends; Ctrl+S saves. [T]
- [ ] After saving the view stays; the badge says "Saved", the toast says it, the line is empty. [T]

**Dialogs**
- [ ] A block; a title; the button is worded like the action; what goes back at the left, Cancel outermost, and the main answer at the far right; the level by the table; a dangerous one opens on Cancel. [T]
- [ ] No dialog for a form of more than four fields.

**Words**
- [ ] Words from the list; every word a fill in German and English; no raw identifier alone; "Du" with a capital; no "..." at a button. [T partly]

**Buttons and values**
- [ ] Every button from the block, with the class of its kind; an icon button with a name. [T]
- [ ] The stylesheet of the panel: scoped, only tokens, no restyling of a `nino-admin-*` class. [T]

**Measures**
- [ ] 390 px: no sideways scrolling, nothing hidden (a work surface only has to be reachable); targets at least 24 px; text at least 12 px; contrast at least 4.5 : 1, light and dark.
- [ ] Keyboard: everything reachable, the focus visible, the focus in the right place after a dialog, a deletion and an error.

## What the tests pin

`tests/admin-guide-smoke.php` reads the sources of the workbench and holds what can be held by structure, never by words: every `--nino-admin-*` token that a stylesheet or script of `_admin` reads is declared, every `nino-admin-*` class that a script of `_admin` uses has a rule in `style.css`, and `style.css` names type and space only through the tokens, apart from the exceptions above; the login, the wizard and the recovery page are held to the forms, the dialogs and the bar of the blocks, and the stylesheet of the wizard to the tokens. A rule of this chapter that can be held by structure is added to that suite in the change that brings the block it needs.

- [T] `tests/nino-ui-directory-js-smoke.js` holds the [views of a directory](#views-of-a-directory): a directory and a table without `views` draw the tree they drew before the option was and tell the same keys of their state; with `views` the buttons are a group of named, pressed-or-not buttons after the search, the tiles page by 24, 48 and 96, `state()` has `view` and the sessionStorage keeps it for each `id`, a tile is found by `update()`, `reveal()` and `focusRow()`, and every class has a rule.
- [T] `tests/nino-ui-dialog-js-smoke.js` holds the size `full` of `choiceDialog()`: it is the class `nino-admin-dialog--full`, a question of `confirm( ..., { nested : true } )` opens over it, and the stylesheet gives it its margin as a token, a height of its own and the whole screen on a phone. `tests/admin-guide-smoke.php` holds that the guide names the size and that its token and its rule are the ones the guide says.
- [T] `tests/nino-ui-savebar-js-smoke.js` holds the buttons at the left of the bar: `lead` of `saveBar()` puts them before the state, a press calls the caller, `hidden` takes one out of the picture and the Tab key, a bar without `lead` has none, and the stylesheet puts them in the order of the state; `tests/nino-ui-actionbar-js-smoke.js` holds that `actionBar()` refuses a destructive or a main button as `lead`.
- [T] `tests/admin-confirm-js-smoke.js` holds the `link` of `confirm()`: it is drawn for an address of the workbench only, as the last paragraph under the message, the note and the details, a click answers No once and closes the question, and a browser without `<dialog>` asks the message alone; `tests/admin-panel-js-smoke.js` holds `progress()`: the bar and the sentence follow `set()`, a screen reader is told three times in a run and once at the end, a count beyond the total is the total, and a run that has ended or stopped takes no more.
- [T] `tests/nino-ui-split-js-smoke.js` holds the work surface: `split( { fill : true, tools } )` keeps the bar over the preview and answers the place of the tools, a surface without `tools` has neither, and the stylesheet gives the bar its height, the settings column its room and no frame, and the head of a pane that holds a surface no bleed.
