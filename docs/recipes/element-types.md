# Recipe: Define Element types for repeated content

One of the five extension recipes of the [Nino agent guide](../../AGENTS.md). Its
rules - the working method, the core runtime model, the conventions and the
security review - apply to every step below.


Use Elements when a section has two or more records of the same schema, when
records must be reordered/filtered/reused, or when each record has an image or
several fields. Use native textfills for one section-specific record.

## Admin-manageable model fields

The current Admin model editor supports these types:

```text
string, integer, double, boolean, array, date, datetime, image, element
```

Common model properties:

| Property | Applies to | Meaning |
| --- | --- | --- |
| `type` | all | Required storage type |
| `locale` | all | Store value per locale instead of globally |
| `required` | non-image | Reject missing value on insert |
| `html` | string | Allow sanitized rich inline HTML (`strong`, `em`, `span`, `code`, `a`) |
| `blocks` | string with `html` | Also allow paragraphs and lists (`p`, `ul`, `ol`, `li`) and the `<br>` inside them. Dropped on save from a field without `html` |
| `breaks` | string without `html` | Keep the line breaks of the plain text on the page, as `<br>`, after escaping. Dropped on save from a field with `html` |
| `maxlength` | string | Editing limit/hint |
| `inputsize` | string | Rows the editing area opens with: the textarea's rows, or the rich-text area's minimum height in lines. A hint for the form, not a limit on the value |
| `label` | all | What the element form calls the field: a string, or a `locale => string` map of which the form takes the language of the workbench (`\Nino\Elements::readTypes()` the language of its option `locale`), else `en_US`, else the first entry. Without it the form shows the workbench's word for the key (`title`, `date`) or the key itself. A project overrides it with the text `/_admin/elements/field/<type>/<key>`. The Element Types tab has no control for it and keeps it on save |
| `hint` | all | The sentence the element form says behind the (?) at the field's name, in the same form as `label`: a string, or a `locale => string` map of which the form takes the language of the workbench (`\Nino\Elements::readTypes()` the language of its option `locale`), else `en_US`, else the first entry. It describes the control for a screen reader, also while the field shows an error. A field that is the alt text of a picture, or has one, says the sentence of the type first and then the one about the alt text, in the same (?). Say what the field is for or what leaving it empty does, in one short sentence. The Element Types tab has no control for it and keeps it on save and on a rename, and a copy of a type carries it |
| `suffix` | non-boolean, non-image, non-element | Fixed UI unit such as `€` or `%` |
| `options` | supported controls, never element | Fixed choices presented by the editing UI |
| `width`, `height` | image | Required generated image dimensions |
| `fit` | image | `true`: the upload is set into the box `width` x `height` instead of cut to it - the longest side takes the box, the proportions stay, nothing is cropped and a smaller picture is not scaled up (`\Nino\Images::fit()`; its file is `<base>.fit<W>x<H>.<ext>`, where the other is `<base>.<W>x<H>.<ext>`). Only a boolean `true` is kept, on an image. `[image]` in a stack writes the width and height of that file, not of the box - for a field with `fit` and for any file named `.fit<W>x<H>.`, so a picture stays undistorted after the key is taken away. A picture the field held before it was given `fit` stays as it is until the next upload |
| `alt` | image | Optional key of a sibling field that holds the image's alt text per language. The target MUST be a `string` field with `locale => true` and without `html`, and not the image itself; the Element Types tab drops any other link on save. The element form then says in both fields that the one is the other's alt text. `[element]` and `[elements]` render `[[<alt key>]]` as an empty string for an element, or a language, that has no value there, so `alt="[[imageAlt]]"` is `alt=""` (decorative) rather than the literal fill |
| `elementType` | element | Required uri of the element type this field may reference |
| `multiple` | element | Int: the field holds an ordered list of references, capped at this number (`0` = uncapped). Absent = a single reference |

An image MUST NOT be required: the element must exist before its deterministic
upload path can be created.

A number field (`integer`, `double`) left empty in the element form is saved
without a value: the form sends `null`, and `\Nino\Elements::updateElement()` and
`insertElement()` take a stored number away on `null`. The element then reads as one
that never had the field, and `sort` puts it last; a field with a model default
takes the default instead, and the form shows it once the save is answered. `0` is
a number and stays `0`; a `required` number given `null` is refused as a missing
field, and any other text for a number field as the wrong type. A number control
that holds something that is no number (`validity.badInput`) holds the save back
at the field, so a stored number is never taken away by a mistyped one.

An `element` field references another element. Its value is that element's full
uri (`/<type>/<slug>`) — exactly what `\Nino\Elements::getElement()` takes, so a
template never re-joins it with the model. The element form renders it as a
select of the referenced type's elements, and the kernel rejects a value that
points outside `elementType`. `elementType` is mandatory: `insertElementType()`
drops a field without one, and the Element Types tab refuses to save a reference to a
type that does not exist. A target deleted later is tolerated — the stored value
survives and the element form marks it as missing. Element references never enter a
Translations export: a uri is a choice, not translatable text.

Adding `multiple` makes that reference a list. Presence of an **int** is the
switch, the same shape `autoincrement` uses on a type: `0` is uncapped, a
positive number is the ceiling, and an absent key is the single reference every
model written before this still means. `Elements::isMultiElement()` is the one
place that rule lives; `Nino.adminUi.isMultiElement()` is its client-side twin.

The value is then a php list of those same uris, so `_expectedGettype()` answers
`array` for the field and the kernel checks every entry against `elementType`,
rejects a duplicate, enforces the cap, and stores the result through
`array_values()` — a template iterating the value sees the order, never the keys
a partial removal left behind. The cap is enforced in the kernel rather than in
the form that drew the list: an api caller never went near that control.

The element form swaps the select for `Nino.adminUi.elementList()`, the shared
multi-reference control (chosen entries with move/remove, plus a search field
over the options the form already loaded). It owns no strings — its callers,
the element form and the Roles tab's permission picker, pass
`Nino.content.getText()` lookups. Pass `ordered: false` for a value that is a
set rather than a list: the move buttons go away, because offering them says
the order carries meaning. The Roles tab's permission picker is that mode. Do
not restate it in a panel; the [panel recipe](admin-panel.md#three-traps) has the trap
about restating a shared component in a panel.

## Named or numbered element uris

An element is addressed as `/<type>/<slug>`. By default the slug is supplied by
whoever adds the element, which is right when the entry has a name worth putting
in a url (`/team/ada`). A type whose entries have no such name - a gallery image,
a price row - carries one extra top-level key next to its `title`:

```php
'autoincrement' => 1,   // the next number to hand out
```

Presence of an **int** is the switch; anything else means the type names its own
elements. `/_admin`'s type editor sets it, and the element form then stops asking
for a uri: inserting with an empty slug (`insertElement( $appData, '/gallery/',
… )`) allocates the next number, zero-padded to `Elements::AUTOINCREMENT_PAD`.

- Allocation happens inside `_writeElementData()`'s existing `mutate()`, so the
  counter is read and written under the same lock as the element - two
  simultaneous inserts cannot be handed the same number.
- The counter is **stored, not derived**. Deleting the newest entry does not free
  its number: a uri is a public address, and repointing an old one at a different
  element is worse than a gap.
- `autoincrementSeed()` is re-checked on every allocation as a floor, so a
  hand-written or imported `/gallery/00042` is never overwritten by the counter
  catching up.
- An explicit slug still works on a numbered type. Numbering is what the tools
  offer, not a restriction on the kernel - an import or migration can still name
  an entry.
- `Elements::getAutoincrement()` / `readAutoincrement()` answer whether a type
  numbers its elements and what is next; `autoincrementUri()` formats one number.

A type file's top level therefore holds plain values as well as data buckets.
Anything walking it must skip non-arrays (`is_array( $bucketData )`), the way
`rawBuckets()`, `_writeElementData()` and `_cacheElement()` do.

The lower-level Elements API also understands advanced metadata such as
defaults, callbacks, whitelist, and blacklist. The current Admin schema editor
does not preserve every advanced key when it rewrites a model. Use only the
Admin-manageable shape for types intended to be edited there, or extend the
Admin editor and tests together.

`options` and `maxlength` primarily constrain the management interface; do not
treat client controls as a security boundary. When an enum or length is a
runtime invariant, validate it in the owning server-side operation too.

Code that saves or deletes an element for a person, from a surface outside the
workbench, calls `\Nino\Elements::save()` and `remove()`: they make every check
of the Elements panel - the uri, the language, the rights of the account per
type and field, the html, the image rule, the values - and answer an array with
a code at every refusal ([Elements from a feature](../features.md#elements-from-a-feature)).
A caller that read the element first sends the values it read as the option
`was`, and a save is refused with `elements_changed` where another window wrote the
field meanwhile ([Two windows](../features.md#elements-two-windows)).
A surface that lists the types or the elements of one calls `\Nino\Elements::readTypes()`
and `readList()` after its own guard, as the panel's `elements/types` and
`elements/list` do for the workbench, and names the language of the titles and
the labels with the option `locale` ([The types and the list](../features.md#elements-types-and-list)).
`insertElement()`, `updateElement()` and `deleteElement()` check none of that and
are for code that needs no such checks. They and `save()` and `remove()` do refuse an
address that cannot be an element, before anything is locked or written. `insertElement()` -
and a callback that moves an element - take a new name that is not empty, not `*` (the row every
element inherits its defaults from), not `.` or `..`, holds no `/`, no control character such as NUL,
no U+0085 or U+202E and only valid UTF-8. `updateElement()` and `deleteElement()` refuse an empty
name and `*` and take every other name: an element that is stored under any other name,
a slug or not, stays readable, updatable and deletable. The older writers answer `false` with a
notice, `save()` and `remove()` `elements_uri_invalid` (their uri is one segment: no `/`, not empty, not `*`).

The `title` of a type file is a string. The workbench shows the text `/_admin/elements/type/<type>/title` of the project in the language of the workbench in its place where there is one (`\Nino\Elements::typeTitle()`, which takes a language as its third argument where the caller speaks another), the way it shows the text `/_admin/elements/type/<type>/hint` as the hint of the type; a language without that text takes the text of another language, and without any text the `title` of the file is shown, else the name of the type. A `title` that is no string counts as none.

## Complete type file

An installable `services.php` can contain:

```php
<?php
declare(strict_types=1);

return [
	'title' => 'Services',
	'model' => [
		'title' => [
			'type' => 'string',
			'locale' => true,
			'required' => true,
			'maxlength' => 180,
		],
		'description' => [
			'type' => 'string',
			'locale' => true,
			'html' => true,
			'maxlength' => 2000,
			'inputsize' => 8,
		],
		'linkLabel' => [
			'type' => 'string',
			'locale' => true,
			'maxlength' => 120,
		],
		'link' => [
			'type' => 'string',
			'maxlength' => 500,
		],
		'image' => [
			'type' => 'image',
			'width' => 1200,
			'height' => 800,
			'alt' => 'imageAlt',
		],
		'imageAlt' => [
			'type' => 'string',
			'locale' => true,
			'maxlength' => 250,
		],
		'featured' => [
			'type' => 'boolean',
		],
	],
	'*' => [
		'*' => [],
		'strategy' => [
			'link' => '/services/strategy',
			'featured' => true,
		],
	],
	'en_US' => [
		'strategy' => [
			'title' => 'Strategy',
			'description' => 'A clear foundation for informed decisions.',
			'linkLabel' => 'Explore strategy',
			'imageAlt' => 'Two people sketching a plan on a whiteboard',
		],
	],
	'de_DE' => [
		'strategy' => [
			'title' => 'Strategie',
			'description' => 'Eine klare Basis für fundierte Entscheidungen.',
			'linkLabel' => 'Strategie entdecken',
		],
	],
];
```

Data layout:

- `title` describes the type itself.
- `model` defines all fields.
- `'*']['*']` holds global defaults.
- `'*'][<id>]` holds global fields for a record.
- `<locale>[<id>]` holds localized fields for that same record.

An Element exists if it has global or localized data. It does not need a
duplicate full record in every bucket.

New type slugs SHOULD match `^[a-z][a-z0-9_-]*$`, and the Element Types tab
makes no other. A type file that exists under another name (`2024.php`, written
by hand or placed by a unit) is listed by the tab, and the tab opens, saves and
deletes it; a name that is neither a slug nor the name of a type of the project
is refused. New record IDs accepted by
Admin match `^[A-Za-z0-9][A-Za-z0-9_-]*$` and contain no slash. Prefer
lowercase hyphenated IDs.

## Render Elements

```html
[elements /services limit="6" query="featured=1"]
<article id="service-[[.id]]" class="service"[[.lang]]>
	<img
		class="service-img"
		src="[[/nino/public]]/images/[[image]]"
		alt="[[imageAlt]]"
	>
	<div class="service-content">
		<h2>[[title]]</h2>
		<div class="nino-richtext">[[description]]</div>
		[button .linkLabel href=".link"]
	</div>
</article>
[/elements]
```

- `[[.id]]` is the internal record ID.
- A component of the register reads a field of the element as its source, `.title`, and an attribute of the type `link` reads one as its address, `href=".link"` (the component `button` is one of [the feature Basis](../features.md#the-feature-basis)); the field is written as its type writes it.
- `[[.uri]]` is the uri of the element, `/<type>/<name>`, and `[[.slug]]` is the name alone - the last segment of the uri, nothing where the element has no uri: the token of a link to a page of the element, `href="/blog/[[.slug]]"`; the type is in `[[.uri]]`.
- In `[elements]`, `[[.lang]]` is ` lang="<tag>"` - the attribute with its space in front - where the block shows text of another language than the page's, and nothing where the page's language had it all: put it on the element that holds the text. A per-language field that the page's language has no value for - no version of the element at all, or an empty field - takes its value from the native language, then the other languages of the site in their order, then the other languages the type file holds (`\Nino\Elements::getElementWithFallback()`); the element is listed in every language the query lists it for.
- `empty="<name>"` on `[elements]` is the template of the project, `private/templates/<name>.tpl`, that stands in the page where the loop finds no element: `[elements /services empty="services-none"]`. Without it a list with no element is nothing.
- `[[field]]` is local to the current Elements block. A field of the model that no language has a value for is empty: the placeholder never stays standing.
- normal field output is HTML-escaped;
- `html: true` fields are sanitized by the Elements renderer, to the inline tags, or - with `blocks: true` - to paragraphs and lists as well; a `breaks: true` field is escaped and its newlines become `<br>`. The rule is `\Nino\Html::fieldValue( $value, $field )`, which `[element]` and `[elements]` call and a feature that draws a field itself calls instead of a copy. `[elementvalues]` lists values and always escapes them;
- wrap the output of a `blocks` field in an element with the class `nino-richtext`: the reset at the top of `Nino.css` takes every paragraph gap and list marker away, and the class restores them;
- a `breaks` or `blocks` value has `<br>` in it, and the text of every `html: true` field keeps a raw `"`, so none of them belongs in an attribute or in a `[json ...]` shortcode that expects plain text;
- `limit` bounds output;
- `query` matches model values and supports the existing percent wildcard
  forms.

Do not use absolute `[[/template/*]]` fills for per-record data. Do not use local
`[[title]]` outside an Element block.

## Drawing a loop in a component

A component that is a loop - `through`, with `'children' => 'nodes'`, as the loops of a feature are - draws the elements of
a type with the service of `\Nino\Modules\Elements`, the one `[elements]` shares its fills with:

```php
static function( array &$appData, array $args, string $content, array $context ): string {

	$html = '';

	foreach( \Nino\Modules\Elements::loop( $appData, '', $args, (array) $context['children'], $context ) as $round )
		$html .= '<li'. ( $round['lang'] === '' ? '' : ' lang="'. \Nino\Components::escape( $round['lang'] ). '"' ). '>'. $round['html']. '</li>';

	return $html;
}
```

- `loop( &$appData, $uri, $args, $nodes, $context )` reads the call: `$args['source']` is the type written as `/services`
  (the type of example elements, `/_placeholder`, is one too; `$uri` is the type for a call whose `source` is missing or empty),
  `$args['query']` is `key=value` pairs joined by `&` with a field as every key and no control character, `$args['sort']` is
  fields with a comma and a minus in front of a descending one, `offset` and `limit` cut. A type, a query or a sort that
  breaks its rule is a note in the log, `Elements: ...`, once for each place and at most 20 in a request; a type or a
  query that cannot be read is a loop with nothing in it, a sort that cannot be read is no sort. The elements are those of
  `queryLoop()` with the fallback of the languages, as `[elements]` has them.
- `rounds( &$appData, $uri, $elements, $model, $nodes, $context )` draws `$nodes` once for each element, for a component
  that asked for its elements itself (`$model` is `null` to take the model of the type). Each round has the element
  `[ uri, id, element, model ]` in its context - `.field` sources read it - the fills of `fills()` over those of the
  context, one more level of depth, and the place, scope and template of the context as they are. It answers a list of
  `[ 'html' => the round, 'element' => the element, 'mark' => ..., 'lang' => 'de-DE' or '' ]`; `lang` is the plain tag
  of the one language all the text of the element is of, where that is not the page's - unescaped: the component writes
  the attribute in its own markup and escapes the tag there.
- `rounds()` takes two more arguments. `?\Closure $shape`, `fn( $element, int $index ): [ $uri, $element, $model ]`, gives
  each round its own type, element and model - a loop of elements of more than one type, or of elements made ready for the
  round: the context, the fills and `lang` of the round are those of what the shape answers, `id` is the index of the
  element in `$elements`, and `'element'` in the answer is the element of the shape. With a shape the model is never taken
  from `$uri` (`''` is fine there, and `$model` is not read); the shape is asked for the rounds that are drawn, in order,
  none beyond the budget. `bool $through` passes the mark of the context on: the rounds are not marked (`mark` is `null`),
  put nothing into the list of `drawMarked()`, and the token `MARK` stays in the fills of each round, so that a loop inside
  a round is a loop of the mark. A component that draws rounds of its own under a filter sets both.
- The components in the nodes lose their attributes of the type `id` in every round: the same id would stand in the page
  once for each round. The ids outside the loop stay.
- Budget: the loops inside each other draw `\Nino\Modules\Elements::ROUNDS` (20000) rounds in all. The rounds are counted
  before they are drawn; those that would be more are not drawn, and the log says so once (a warning). A loop that stands
  beside another one has a budget of its own. A loop that finds the budget spent does not ask for its elements.
  `[elements]` does not count, so a loop inside `[elements]` has a budget of its own for each of its rounds. The rounds of
  `rounds()` count with a shape as they do without one.
- Mark: a component that groups loops by a field (a filter) calls `markContext( $context, $field )` for the context of its
  children - the field is the token `\Nino\Modules\Elements::MARK` in the fills, `''` for none - and `drawMarked( &$appData,
  $nodes, $context )` to draw them. `drawMarked()` answers `[ 'html' => ..., 'seen' => [ the values ] ]`: the values the
  loops below marked, in the order of their rounds. In a round the `mark` is the value of that field of the element,
  escaped for an attribute and with every `[` an entity, at most 120 characters; `''` where the element has no value and
  `null` where no field is marked. The token reaches the loop below the mark and nobody inside its rounds, so a loop inside a
  round has no mark, and a mark inside a mark has a list of its own.

## Render one field's distinct values

`[elements]` loops records. Nothing loops the *values* a field takes across a
type's elements - which a client-side category filter's button row needs
(one button per distinct `category`, not per record). `[elementvalues]`
answers that, built on `\Nino\Elements::queryElementValues()`:

```html
[elementvalues /services key="category" sort="value"]
<button type="button" class="nino-filter-btn" data-filter-value="[[.value]]">
	[[.value]] <span class="nino-filter-count">([[.count]])</span>
</button>
[/elementvalues]
```

- `key` (required) is the model field to enumerate; a missing field or type
  renders nothing.
- The value set is a hybrid: a field with declared `options` (see "Admin-manageable
  model fields" above) returns
  them in model order, each with how many current elements carry it,
  including a count of `0`; a field without `options` falls back to the
  values actually observed, still with counts. Either way `query` and
  `locale` scope the counted collection exactly like `[elements]`.
- A `count: 0` value is hidden by default - a filter button that matches
  nothing is not a useful default. Pass `includeEmpty="1"` to show it anyway.
- `sort` is `value` (alphabetical, the default), `count` (most-used first),
  or `declared` (the order `queryElementValues()` itself returns: declared
  options, then any other observed value).
- `limit` and `callback` behave like `[elements]`.
- `[[.value]]` and `[[.count]]` are the only local fills, plus `[[.id]]` as
  the 0-based iteration index. `[[.value]]` is escaped the same way a normal
  Element field is.

`[elementvalues]` and the `[elements]` loop it filters MUST read the same
collection, or the buttons match nothing: both name the same slug.

## Element changes and translations

When saving a record with global and localized fields:

- write global fields to locale `*`;
- write each locale's fields to its own locale bucket;
- do not copy the last edited locale over all others;
- preserve omitted fields during partial update;
- sanitize rich fields server-side;
- and use the public `Elements` methods so callbacks, type checks, locks, and
  cache invalidation run.

Changing an existing field between global and localized is a data migration.
Admin preserves values using the native locale/fallback rules. A model patch
must test the migration in both directions and must not leave stale locale
values that override the new shape.

Renaming a field is a data migration too, and the Element Types tab makes it:
`types/save` takes `renames` (`{ old key: new key }`) beside the model and moves
every stored value - the `*` bucket, every locale bucket whether or not the locale
is still available, the defaults entry `*` of each - under the lock of the type
file, reading all renames against the type as it was (a swap and a chain work).
It answers 409 for a target that two renames share, that an unrenamed field has,
that still holds the values of a removed field, or that is an image field's name
swapped with another's (an upload's file name is made of the field key - which is
also why a new image field must not take the name an image field had before it
was renamed: its uploads would overwrite the old file); an image's alt link
follows the rename (`_renamedAlts()`); it does not rewrite what lives outside the type file - templates that fill `[[old]]`,
role grants `/_admin/elements/<type>/update/<old>`, label fills - and lists them
in the answer (`references`) instead. Duplicating a type has no action of its
own: the form posts its model, title and numbering under the new uri through
`types/create`, so the copy has what `cleanModel()` keeps of any model - no
hand-written default or callback, no `*` defaults, no elements. A patch that
changes the rename tests the buckets, the refusals and the answer.

Saving a type writes its file again as a whole, even for one change: the title and the model are rebuilt from what the form posts by `cleanModel()`, so the keys of a field stand in the order it writes them and not in the order the file had, and the elements in it stay as they are. The tab refuses a new field whose key starts with a dot (`types_invalid_key`) - `.uri`, `.lang` and the other keys with a dot are what the kernel adds to an element - and a field a hand-written file has under such a key can still be saved. It refuses a new key that is a whole number as well (`5`, `0`, `-1`; `types_numeric_key`; `007`, `1.5` and `5a` are keys): PHP makes an integer of it and the form lists the keys `0` to `4294967294` first, so the field would move to the front of the type - and a field a type has under such a key already stays where it is.

An `array` field whose value is a list of strings is edited as rows
(`Nino.adminUi.stringList()`); a list of anything else keeps the JSON field.

## Refusing a write, and saying which field

A callback of `/nino/elements/<type>/insert` or `/update` runs under the lock of the
type file, after the values are placed in it, and refuses the write by returning
`false`. It is handed the type file and nothing else, and a refusal that is only
`false` answers the Elements panel with the kernel's own sentence. Two public
calls give it the rest:

```php
\Nino\Elements::writing( array &$appData ): ?array
\Nino\Elements::refuse( array &$appData, string $field, string $sentence, string $code = '' ): false
```

`writing()` is the write the callback is called for, readable while it runs and
`null` before and after: `operation` (`insert` or `update`), `type` (`/<type>`),
`uri` (`/<type>/<slug>`, the number a numbered type assigned included),
`previousUri` (where a field callback renamed the element, else `null`), `locale`
(the language written, or `*`), `fields` (the keys of the type's model the caller
wrote - an update names the keys it changes only; `.uri` and `.locale` are not among
them), `old` (the element as `getElement()` answers it before the write, `null` for
an insert) and `new` (the element as the write stands when `writing()` is asked: the
values placed in the type file and whatever the callbacks before it changed in it,
defaults and `.uri` and `.locale` among its keys). A callback that normalizes a
value in the type file is therefore seen by the callbacks after it. A callback
compares `old` and `new` to judge what changed, and reads `locale` to word its
sentence for the language that is written. Its arguments are the two they always
were: a callback written for the type file alone is called as it is. A callback
that writes another element has that write's `writing()` while it runs, and is told
its own when it is over; a callback that throws ends its write all the same. A write
nobody listens to builds none of this.

An element a callback of the type reads with `getElement()` while it runs is read
from the type file before the write, and the request keeps that reading: the
`/nino/elements/committed` hooks of the write and the element that
`insertElement()` or `updateElement()` answers show it as it was before the write.
A callback that needs the values being written reads `new` of `writing()`.

`refuse()` records a field and a sentence and answers `false`, so the veto is one
line: `return \Nino\Elements::refuse( $appData, 'until', $sentence );`. The
field is the key of the model as the model spells it, or `.uri` for the element's
name; one the model does not have is a sentence without a field. The sentence is
the callback's own, in the language of the person who saves (for the workbench,
`\Nino\Admin\Admin::sessionLocale()`); the code is optional, lower-case words
joined by underscores or hyphens, and is only for a sentence the workbench has in its own
words (`/_admin/error/<code>`). A callback that refuses several fields calls it
once for each, in the order it wants them read. Nothing is recorded outside such
a callback.

Who sees which refusals: a refusal belongs to the write whose callback made it.
`\Nino\Elements::refusals( $appData )` answers, while a callback runs, what that
write has refused so far, and after a write what the last write refused that the
caller made - a write a callback made in between is none of them, and a write
that went through, or failed before its callbacks were asked, has none. When a
write is vetoed, what any of its callbacks refused is what it answers, a
callback that refused and let the write through included.

The Elements panel answers a refused write - saving, uploading an image and
removing one - with `400` and: `fields`, every refusal whose field the type has, as
`[ 'field' => , 'error' => , 'code' => ]` in the order they were named; `field`, the
first of those, which the shell marks; and `error`, the sentences that name no field
of the type, all of them in their order, or the first sentence where every sentence
has its field. So every sentence reaches the person, at its field or in the status
line, and `code` is the code of the sentence `error` is when it is one. The panel
puts each sentence next to its field, with `aria-invalid` on the control and
`aria-describedby` naming the sentence, and moves the focus to the first; typing
into a field lets its sentence go. The sentences stand at the fields on a phone,
where the status line is not shown, and a sentence that cannot be broken is broken
at the edge of the field. The status line says `error` - it is the one summary, as
it is for the problems the form finds itself. This holds for every write the panel
makes: a new element, a change, a copy and the version in another language.

## Element tests

Use `tests/elements-smoke.php` for model/runtime behavior,
`tests/elements-loop-smoke.php` for the loop service of components,
`tests/admin-elements-smoke.php` for type CRUD and migrations, and the
relevant JS tests for forms/uploads. Test:

- valid and invalid field types;
- required zero/false values;
- required string/array rejection;
- image dimensions and post-create upload;
- rich-text sanitization;
- global/localized merge in at least two locales;
- partial updates preserving other locale fields;
- global-to-locale and locale-to-global migration;
- query with multiple keys and wildcard forms;
- concurrent writes;
- image replacement/cleanup without deleting unrelated files;
- and rendering/escaping of local placeholders.

## Field names of the example type

The example type of the kernel, `/_placeholder`, has the fields `title`, `text`, `image`, `link`, `date` and `price`, and
these are the names to give the fields of a type of your own that holds the same kinds of things. A page that draws a
loop with `.title`, `.text`, `.image`, `.link`, `.date` and `.price` then changes only the source of the loop to move from
the example to the real content: `/_placeholder` becomes `/your-type`. The `image` field of the example holds the
placeholder picture of the kernel, `/nino/placeholder/landscape`; the field of your own type holds the name of a file
below `/images/`, as every image field does, and a value that starts with a slash draws no picture there.
