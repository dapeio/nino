# Nino repository guide for AI coding agents

This file is the operational specification for AI agents that modify Nino.
Follow it before copying patterns from memory or from another framework. The
five extension recipes and the feature manual of section 7 are part of it.

Nino is a filesystem-based PHP website framework. It has no database, Composer
dependency, JavaScript build step, component framework, or plugin manager.
Prefer readable project files and the public Nino APIs over new abstractions.

## 1. Rule strength and source of truth

The words **MUST**, **MUST NOT**, **SHOULD**, and **MAY** are normative.

1. The current user request and repository instructions have priority.
2. This file defines repository-wide defaults.
3. Existing source code and tests define the current runtime contract.
4. The manuals in `docs/` explain intent and operation.
5. If documentation and source disagree, follow the current behavior and update
   the stale documentation in the same change when that is within scope.
6. A pattern in existing code that contradicts this guide is not authority for
   new code: check the current runtime and the tests before copying it.

Do not invent an API because its name seems plausible. Search for the actual
method, its signature, and at least one current call site.

## 2. The working method

A change is made by four roles, one patch at a time. A role is a role: whoever
fills it - a person or an agent - keeps to it.

No agent commits to this repository, to
[dapeio/nino-features](https://github.com/dapeio/nino-features) or to
dapeio/nino-webfonts, and none pushes to them: what an agent delivers is a
patch, and the owner applies it, commits it and pushes. A commit an agent makes
in a throwaway clone is a tool to cut that patch, not a commit on the
repository. The plans, the queue of delivered patches and the state of the work
are kept in dapeio/nino-agents.

1. **The plan.** A written plan per patch, the "Bauplan": numbered parts; every
   decision of the owner quoted and marked as binding; the tests that must stay
   green and the ones the patch adds; the constraints - what stays untouched, no
   version bump unless the owner said so, no fallback for projects that do not
   exist, no guard test against an old name.
2. **The build.** One agent implements the whole plan on a branch of its own,
   in a throwaway clone.
   - It reads the plan and this file in full first, works only in its clone and
     in throwaway copies, and runs every suite the plan names before it commits.
   - It commits once, in that clone. The title is `Added|Changed|Fixed|Removed(/scope): one sentence`,
     the scope being `/nino` for the kernel, `/feature` for the catalogue, a
     module or file name where the change is one thing. Only the title reaches
     the repository, as the first line of the patch; the what and why go into
     the report.
   - It reports the commit, a file-by-file summary, every test with its counts,
     and what is *open*: anything left out, deviating or uncertain, each with
     its reason.
   - It never pushes, never commits in the owner's checkout and never
     rewrites history.
3. **The review.** A second agent reads the whole diff against the plan.
   - It runs every suite in copies of its own, never in the work clone, with
     PHPStan, ESLint, `php -l`, `node --check` and `git diff --check`; it greps
     for what the plan says must be gone, and drives the real thing in a browser
     where the patch touches a screen.
   - It reports findings with `file:line` and the exact search that proved each,
     sorted into *blocking* (the build is wrong against the plan or breaks
     something) and *non-blocking* (a nit, a wording, a judgement call), a fix
     for each, and a verdict: ok or fix.
   - At most two fix rounds, each a commit of its own on the branch.
4. **The acceptance.** The planner reads build and review and takes or declines
   each non-blocking finding, in one commit. The patch is exported with
   `git diff --binary <base>..<tip>`, the commit title as its first line `# ...`,
   applied on a fresh clone of the owner's branch, and the tree hash compared.
   The suites run once more and the numbers are recorded. The owner applies the
   patch, commits it with that first line as the message and pushes: GitHub is
   version control, and nothing in the chain depends on it.

Coupled patches - a kernel change and the catalogue's half of it - are named as
a pair, with the push order that keeps CI green.

Whoever builds also keeps to these: read the complete function or class around
every line that changes, and find its nearest implementation, test and
documentation with `rg`; make the smallest coherent change in the local
formatting and naming; use public APIs - methods beginning with `_` are internal
unless the class itself is being maintained; keep PHP, JavaScript, CSS,
templates, tests and documentation synchronized; add no runtime dependency or
build step without explicit approval; and delete, rename or migrate no existing
project data silently.

## 3. Choose the correct extension type

Do not use “page”, “template”, “module”, and “admin module” interchangeably.

| Goal | Correct extension |
| --- | --- |
| Add a screen to the workbench `/_admin` | Panel - answered by a runtime module's `adminPanels()`, or a module directory under `_admin/Nino/Modules/`, see the [panel recipe](docs/recipes/admin-panel.md) |
| Add behavior to public requests or a new shortcode | Runtime module, see the [runtime module recipe](docs/recipes/runtime-module.md) |
| Add a shortcode that a tool can offer - a source for its value and typed attributes with defaults | Component - a schema and a template, with a renderer where it computes: in a feature's folders `components/<name>/`, which the kernel reads for a feature that is on, or registered with `\Nino\Components::addComponent()` from a module's `init()`, see the [component recipe](docs/recipes/component.md) |
| Make a kernel or project module selectable and copyable during the setup wizard | Installer module package, see the [installer package recipe](docs/recipes/installer-package.md) |
| Package an installable feature - a module with a manifest, settings and a version, switched on in the workbench after setup | Feature - `features/<Name>/` with `feature.php`, see the [feature manual](docs/features.md) |
| Compose a page template out of sections, columns and components in the workbench | The Builder - the feature `features/Builder` of the catalogue, panel Builder in the Features group, not here |
| Add a complete starting page to the installation library | Page library unit - the wizard creates the ones that claim a `preset` position as its starter pages, with the frames of `_admin/install/library/frame/`; the starter site is plain html with the stylesheet of `library/base/assets/style.css` and no feature switched on, see the [setup manual](docs/setup.md#the-starter-pages) and [The Look](docs/setup.md#the-look) |
| Add reusable HTML+ included by other templates | Reusable `.tpl` template |
| Map a public HTTP URL to output | Route |
| Store repeated structured content | Element type and Elements, see the [Element types recipe](docs/recipes/element-types.md) |
| Store a short editable value | Textfill |

These pieces cooperate but stay separate. A route does not create the page
template (`templates/page-*.tpl`) it renders; an installer module package is not
the runtime module it selects and copies; a feature - a runtime module with its
panel and install unit in one directory below `features/` - is never a wizard
unit. A panel is answered by a runtime module's `adminPanels()` or is a directory
below `_admin/Nino/Modules/`; a feature's panel sits in the rail's `features`
group, always, since the group a `nav()` names is read for the kernel's own and
`app/` panels only. A feature that spans types implements each layer explicitly.

## 4. Repository map

A directory with a leading underscore (`_nino`, `_admin`) belongs to Nino and is
replaced by a kernel update, as are `docs/`, `tests/` and `history/`; `app/`,
`features/`, `private/` and `public/` belong to the project, and an update
replaces none of them (see [Updates and Rollback](docs/deployment.md#updates-and-rollback)).

| Path | What it is |
| --- | --- |
| `_nino/` | The kernel: `Nino.php` (boot and autoloader), one class per file in `_nino/Nino/<Class>/`, the modules Nino ships in `_nino/Nino/Modules/<Name>/` - each with its own `Admin/`, `assets/`, `text/`, `templates/` and `install/` - and the public `Nino.css` and `Nino.js` |
| `_admin/` | The workbench: the shell (`Admin.php`, `recovery.php`, `assets/style.css`, `assets/Nino.admin.js`, which the workbench and the setup wizard load), its screens as modules in `_admin/Nino/Modules/<Name>/`, and the setup wizard with its library in `_admin/install/`, deletable after setup |
| `app/` | The project's own PHP classes and runtime modules, under namespaces of their own |
| `features/` | Installed features, one directory each with a `feature.php` manifest; the `nino` constraint it names is the kernel whose vocabulary the feature uses. A checkout ships none: they come from the catalogue [dapeio/nino-features](https://github.com/dapeio/nino-features) |
| `docs/` | The manuals, among them [`docs/features.md`](docs/features.md), the one manual of a feature; the five extension recipes in `docs/recipes/`; and the developer guide in `docs/guide/`, the way in for a newcomer, written in German |
| `tests/` | Standalone contract tests, one suite per module or panel (`*-smoke.php`, `*-js-smoke.js`), `harness.php` (`check()`, `ninoSandbox()`, `ninoSandboxDir()`, `ninoWarnings()`, `ninoErrors()`, `ninoCall()`, `ninoUser()`, `ninoVisit()`, `ninoRounds()`, `ninoDone()`), its JS counterpart `harness.js` for the JS suites, `run.sh`, which runs suites side by side, and `fixtures/` |
| `history/` | The frozen `CHANGELOG.md` up to 1.7.0; from there the history is the git log and the tags |
| `private/`, `public/` | One installation's own state, written by the wizard and tracked by nobody. `private/` is never served: `config.php`, `templates/`, `text/`, `elements/`, `assets/`, `data/`, `packages/` (the installed themes, see [Packages](docs/features.md#packages)), `.auth/`, `.logs/`, `.backups/`. `public/` is what a browser loads directly: `images/`, `fonts/`, `favicon/` and the generated `.cache/` |

Reach project state through `Filesystem::path()` and `Filesystem::url()` (or the
`[[/nino/public]]` fill), never a url built by hand from `[[/nino/dir]]`. Write
no project state into a tool folder (that breaks updates) or into `config.php`
(a Restore rolls it back); `\Nino\AppData::DEFAULTS` sit under that file, so it
holds only what the project decided. A fresh checkout has no `private/` or
`public/` - the wizard creates them, so add no placeholders - and a file under
`_admin/install/library/` is a source: editing it changes future installations.

## 5. Core runtime model that every extension must preserve

Every request follows:

```php
$appData = \Nino\init();
$request = \Nino\request( $appData, $_SERVER );
\Nino\output( $appData, $request );
```

`$appData` is application state, configuration, callbacks, caches, and runtime
state; `$request` is one normalized request and its response. Both are passed by
reference. Keys under `/...` are stable configuration/data space, keys under
`./...` request-lifecycle-only state: `config.php` gives a request no `./...` key and
`AppData::writeContentData()` writes none. A `/...` value is not persistent merely
because it is in `$appData`: a writer must explicitly save it.

### Text keys

A textfill key follows one grammar, `/<namespace>/<category>/<part>/<name>`:
exactly four segments, each `[a-z0-9]+(-[a-z0-9]+)*`, English, never a number as
a name, never a language or a form (global or per language) in it.

| Namespace | Holds | Category |
| --- | --- | --- |
| `template` | the words one template reads | the template's file name without `.tpl`, prefix and all: `page-home.tpl` is `/template/page-home/...`; words several templates read live in `/template/common` |
| `project` | the project's own facts and settings | `company`, `website`, `mail`, or a name of the project's own |
| `feature` | the words of a catalogue feature's function | the feature's manifest `key` |
| `module` | the words of a kernel module | the module's directory, lower case |

The system writes `/_nino/webpage<uri>/<name|title|description|uri>` (a page's
details, after its Element-URI) and `/_nino/locale/<code>/name` (a language's
name); the workbench's own words are `/_admin/...`; `/nino/...` names the
kernel's runtime fills and is no text key. A label in front of a fact is a word
of its own (`/template/common/label/phone`), the fact comes from
`/project/company/...` alone. `tests/keys-smoke.php` holds everything shipped to
this; the Text Keys tab creates and renames only keys that follow it. The rules
and the reasons are in [docs/development.md](docs/development.md#the-key-grammar).

A language that has no text for a key - none, or empty as `\Nino\Text::isEmpty()` says (whitespace, an empty paragraph, a break) - shows the text
of the native language, then of the other languages of the site in their order,
then of a language that only has a file (`\Nino\Html::getFills()`): so a unit
delivers the same keys in every language it serves (a language it has no words of
gets them empty), a new key starts in the working language alone, and a block
that shows a key writes `lang` where `\Nino\Html::fillOrigin()` names another
language. `/project/website/html/lang` never falls back; a template that writes
the tag of a page asks for `[[/nino/html/lang]]`.

### Response rules

Runtime handlers MUST NOT call `echo`, `header()`, `http_response_code()`, or
`exit`. They MUST modify `$request['/nino/http/response']` or use:

```php
\Nino\Http::ok( $request, [ 'items' => $items ] );
\Nino\Http::fail( $request, 400, 'invalid request' );
```

A response that answers a file names it under `file` - the absolute path of a
regular file the handler resolved itself, never one taken from the request -,
sets its own `Content-Type`, `Content-Disposition` and `Cache-Control`, and
leaves the length, the ranges and the streaming to the kernel
([Answering a File](docs/development.md#answering-a-file)); a handler still
never calls `readfile()`, `fpassthru()` or `echo`.

Do not expose stack traces, local paths, tokens, email-existence checks, or raw
exception messages in a public response.

### Route rules

Routes live under `/nino/http/routes` and are keyed
`METHOD://public-uri`:

```php
'GET://team' => [
	'uri'  => '/team',
	'body' => '[template /templates/page-team]',
],
```

The key is the public request; `uri` is the stable internal response identity.
Route-specific callbacks use the internal identity:

```text
/nino/http/response/GET://team
```

Technical endpoints owned by a module MAY be registered in its `init()`.
Normal visitor pages SHOULD be persisted as page routes instead. A page a
module serves in every language by itself (`\Nino\Modules\Legal`) is the
exception: it registers one route per language in `init()`, all with the same
`uri` - the Element-URI - and the language's `locale`.

A page of the project may have an address per language in the same shape - one
route per language with the page's `uri` and the language's `locale`, and a route
without `locale` for an address that serves every language - which the Routes
panel writes: the address of one language sets the visitor's language, and the
fill `/_nino/webpage<uri>/uri` is the address of the current language.
`\Nino\Http::findRouteUri()` asks for the method as well (`GET` by default),
because the endpoint of a form can share the `uri` of its page.

A route MAY carry `'maintenance' => false`: `Modules\Maintenance` then leaves it
reachable while the site is in maintenance. Only code or `config.php` sets it -
the legal pages and `Auth`'s login route do - never a request, and the Routes
panel keeps it when it saves a route. A module keeps paths reachable that it does not
route itself, or only for some requests, with `Modules\Maintenance::open()`
([Maintenance](docs/_admin.md#maintenance)).

A route MAY carry `'feature' => '<key>'`, or a list of keys `'feature' => [ '<a>', '<b>' ]`:
it answers only while that feature is on, or every one of the list. For a feature that is
off, removed or unknown, or a value that is no string and no non-empty list of strings, it
is no route - the request is answered as one to an address the project does not have, a
placeholder above it first, then `GET://404` (`\Nino\Http::requestRoute()`). A feature's
install unit sets it on the pages its components draw, and the Routes panel keeps it like
`maintenance`. A route of an older unit has no key until its pages are deleted in the Routes panel and the feature is switched off and on.

CSRF protection is active by default. A state-changing browser route MUST keep
it active and its form MUST render `[csrf]`. Use `'csrf' => false` only when a
documented alternative verifier, such as a cryptographic webhook signature, is
implemented and tested.
The `[csrf]` of a form also tells the module Form that the page has a form, and the
stylesheet and the script of forms are linked for such a page only
([Forms](docs/development.md#forms)).

### Persistence and concurrency rules

Never implement a read-modify-write cycle as separate read and write calls.
Two requests can read the same state and one will overwrite the other. Use:

```php
$written = \Nino\Filesystem::mutate(
	$appData,
	'/data/catalog.php',
	function( mixed $state, array &$appData ) use ( $entry ): array {
		$rows = is_array( $state ) ? $state : [];
		$rows[] = $entry;
		return $rows;
	},
	[]
);
```

Returning `null` from the callback aborts the mutation and releases its lock.
Check the boolean result where failure affects the response.

To persist selected top-level configuration keys already changed in
`$appData`, use:

```php
\Nino\AppData::writeContentData( $appData, [
	'/project/catalog',
	'/nino/http/routes',
] );
```

Do not serialize all of `$appData`. It contains runtime values and may overwrite
concurrent changes.

A restore of a backup takes the lock of every file it puts back that a writer of the
kernel reads, changes and writes back - the virtual path that `Filesystem::mutate()` locks -
and replaces each file by a copy made beside it and renamed over it, a database below
`data/` excepted, which is written over in place: a save that waited for the restore is
applied on top of the restored state, and a reader never sees half a file. A file that a
feature writes itself, without `Filesystem::mutate()`, has no lock to take; see
[Data, backup and restore](docs/features.md#data-backup-and-restore).

### Rendering and escaping rules

HTML+ is read once into a tree (`\Nino\Markup`) and drawn from it - textfills and shortcodes in the order they stand - and then the final render callbacks run once. What the reader takes for a mark is in [HTML+ - the notation](docs/development.md#html---the-notation); in short:

- A mark stands in one line: `[name]`, `[name /source attr="value" switch]`, a leaf `[name ... /]`, a container `[name]...[/name]`, a textfill `[[key]]`. A name is lower case words joined by hyphens, an attribute is lowerCamel, a source begins with `~`, `/` or `.` and stands first, a value is in double quotes (`\"` and `\\` inside). A mark that holds anything else - another word, a line break, a value never closed - is text, and a value without quotes falls away.
- `\[` writes a `[` that is no mark, and `<script>`, `<style>` and comments are read like the rest: `list[i]` in a script is the call `[i]`.
- A name nobody registered draws nothing, nor what it holds.

The forms a template writes:

- Absolute textfill: `[[/template/page-home/main-hero/title]]`
- Reusable template: `[template /templates/html-header]`
- Image slot: `[image /template/page-home/main-hero/image alt=""]` - the component `image` of the feature Basis of the catalogue (the components in the examples of this guide are those of Basis, which is not part of the kernel)
- Component: `[section-title /template/page-home/main-hero/title tag="h3"]` - a shortcode with a schema, its first argument the source of its value; `~title` is the key `/template/<template>/<id of the section>/title`
- Loop: `[elements /services sort="title"]...[/elements]` - what stands between the tags is drawn once for each element, and a component in it reads a field of the element as its source, `[section-title .title]`
- Element-local field: `[[title]]` only inside `[element]` or `[elements]`; `[[.id]]` is the number in the loop, `[[.uri]]` the element's uri `/<type>/<name>`, `[[.slug]]` the name alone - the last segment of the uri, what a link to a page of the element (`/blog/[[.slug]]`) needs; `[[.lang]]`, in `[elements]`, is the lang attribute of the language the text was taken from
- CSRF field: `[csrf]`
- Link to a page of the site: `[link /contact class="button"]Contact[/link]`, the start page `[link class="brand"]...[/link]` (a link with no target), or `[link /_nino/webpage/contact/uri]...[/link]` where the address is the text of a key in each language - an `<a>` that carries `aria-current="page"` on the page that is shown (the rule `[navigation]` uses); a target that is no path of the site draws no link
- Picture, else text: `[imagevalues /logo]<img src="[[src]]" alt="[[alt]]">[else][[/project/company/general/name]][/imagevalues]` - what stands after `[else]` is drawn where the slot has no picture

Escape at the output context:

- HTML text/attribute: `htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE,
  'UTF-8')`. `ENT_SUBSTITUTE` is not optional: spelling the flags out drops
  php's own default, and without it one byte that is not valid UTF-8 answers
  `''` and takes the whole value with it - silently, with no warning and no log
  line. The same holds for `ENT_NOQUOTES` on text content.
- Rich element text: declare `'html' => true` in its model (`'blocks' => true`
  as well for paragraphs and lists, `'breaks' => true` instead for the line
  breaks of plain text) and rely on `\Nino\Html::sanitizeHtml()` when accepting
  it and `\Nino\Html::fieldValue()` when drawing it.
- Browser DOM: insert untrusted text with `textContent`, not `innerHTML`.
- URL/path/class/ID: validate against a strict allowlist before escaping.
- JSON: return arrays through Nino; do not concatenate JSON by hand.

A page is read once into a tree (`\Nino\Markup`) and drawn from it; what a shortcode
answers is finished, and **nothing is ever read twice**: the output of a shortcode is
never read for calls or fills again, and the value of a fill, a text key, a field or an
argument is never read as a call. (A shortcode that fills values into a template and
then draws that template reads what it put in, so it writes every `[` of such a value
as `&#91;`, which is what keeps it text: `\Nino\Feature::classes()` does.) A fill value
stands in the page as it is - in `[html]` too, which
sanitizes its own markup and not the fills in it, since the Text panel sanitizes on save. A `[` in a value is no danger to the page for that
reason. A shortcode that has html+ of its own to draw - the file a template
includes, the content of a loop, the lines of a menu - draws it itself with
`\Nino\Html::renderSource( $appData, $source, \Nino\Html::context( $appData ) )`
and answers the result: `[template]`, `[elements]` and `[navigation]` do.
`context()` is the place the call stands in - the template whose words it reads,
the scope, the element and the tokens of a loop. A name nobody registered draws
nothing, nor what it holds, and is said once in the log.

A component is registered in the register of the kernel, `\Nino\Components`
([the register](docs/development.md#the-register-of-components)): its schema says where
it stands, where its value comes from, which attributes it takes and the markup it is
drawn as, and the kernel resolves the source, makes the attributes ready, writes the
classes and fills the template in one pass, escaping each value for its place and
leaving its `[` as it is, since nothing a value holds is read: a `[` in a text key, a
fixed `text="..."`, a field of the element in a loop or an address stays a `[`, and is no
call. A renderer answers finished markup, and has the template of its component filled by
`\Nino\Components::fill()` - the placeholders of the register and tokens of its own, in one
pass. It writes what it made itself and what `$args['value']` holds, and escapes the rest
with `\Nino\Components::escape()`. Two kinds of source differ in what the value is, and a
renderer treats them as such: for `image` it is the *reference* to the picture, escaped
like text - to look up through `\Nino\Images` by `$args['source']` (the uri of a slot) or
by the image field of the element, and never to write as it is; a text is a string the
register has read as the type of its format says. A formatter (`\Nino\Format`, which a
renderer calls by its name through `apply()`) answers plain text for the raw value and
never html: the renderer escapes it with the same rule. A second text of a call is an
attribute of the type `text`, a call that carries the `id` reads its own `~name` in it, and
a component whose `children` are `nodes` is handed what it holds and draws it round by round
with `\Nino\Components::render()`; `\Nino\Components::sources()` answers which keys and
picture slots a source reads, as the scans of the workbench ask. A feature brings its
components in folders - `components/<name>/component.php` with its `template.tpl`,
`groups/<group>/group.php`, the standard part `groups/<group>/part/part.css` and, optional, a
demo `groups/<group>/demo.tpl` - which the
kernel reads and checks for a feature that is on
([a feature's components](docs/development.md#a-features-components)). The kernel registers no
component of its own: the components a page is written in are the feature Basis of the
catalogue, a feature like any other. There are modules of the kernel (no `feature.php`) and
features below `features/`, nothing in between.
A shortcode says whether it has an end - `Html::addShortcode( ..., $container )`: `true` a
container, `false` a leaf, `null` a container exactly where its end stands in the
document - and a document that writes both forms of a name writes the leaf `[name ... /]`.

### Callback rules

Callbacks receive `$appData` and the argument by reference. A non-`null` return
value replaces the argument for following callbacks. Keep callback names and
argument shapes backward compatible. Use a project namespace for project
events; `/nino/*` is reserved for Nino.

## 6. Code and interface conventions

### PHP

- PHP is 8.4+ and new files MUST contain `declare(strict_types=1);`.
- Keep the namespace and one public class per autoloaded module file.
- Match nearby tabs, spaces, braces, docblocks, and explicit types.
- Validate array shape before reading nested user data.
- Catch failures only when the caller can recover safely; do not hide bugs.

### Markup belongs in a template

PHP decides **what** is shown; a template decides **what it looks like**. A page,
a panel screen, a preview, a mail body, a fragment a shortcode returns - the
markup lives in a `.tpl`, is read through `\Nino\Filesystem`, and is filled with
`str_replace()` over `[[token]]` placeholders (a template rendered as HTML+ by
the kernel uses the fill and shortcode engine instead). A project's templates are
`templates/*.tpl`; a module's or a feature's own are `templates/` beside its
class - `_nino/Nino/Modules/<Name>/templates/`, `features/<Name>/templates/`,
read as `/features/<Name>/templates/<name>.tpl`.

This is not a style preference. It is what lets somebody change how a thing looks
without reading the class that decides when it appears, and what keeps a diff
about behaviour separate from a diff about design.

Three shapes MAY carry markup in PHP, and nothing else:

1. **A one-line fragment with `[[tokens]]`, declared once as a named property**
   at the top of the class - never built inside a method. `\Nino\Modules\Navigation::$html`
   (`'<li><a href="[[uri]]"[[attributes]]>[[title]]</a></li>'`) and
   `Modules\Assets`'s `$_template` are the shape to copy; being a property is
   the point, because it is then one place to read and a project can replace it.
2. **An icon**, which is geometry rather than a view - and what the panel
   contract asks a panel class for as a string (`Admin::icon()`).
3. **A last-resort fallback** for the case where no template can be read at all -
   `Modules\Maintenance`'s built-in page is the one instance, and it says so
   where it stands.

A renderer of a component by schema is none of the three: the markup stays in the template of its
component. What it has to leave out or to add it makes as a token, escaped, and gives to
`\Nino\Components::fill()`, which fills the template - `[[open]]`, `[[close]]` and the like - in one pass.

Two things that look like exceptions and are not: a **document format** built
from data (`sitemap.xml`, `robots.txt`, an RSS feed) is a serialisation rather
than a view, and a **builder whose product is markup** (the Builder
feature composes `.tpl` source) is writing its output, not rendering itself.
Both MUST say so where the markup is.

A template is output: what is in it is sent to whoever asked for the page. Do not
explain the file inside it - put that in the class that fills it. A panel's own
template (`templates/panel.tpl`) is the exception, since only a logged-in
workbench user is ever sent it.

### JavaScript

- There is no module bundler or transpiler. Admin files use an IIFE and attach
  behavior below `window.Nino`.
- Use `const`/`let`, explicit event listeners, and existing HTTP helpers: a
  workbench panel never posts by hand but calls `Nino.adminUi.api.call()`.
- Do not add inline handlers or depend on globally leaked DOM IDs.
- Keep pure model functions separately testable where practical.
- Use `textContent` for all server- or user-derived strings.

### CSS and management UI

See "Designing an admin frontend" in the
[admin panel recipe](docs/recipes/admin-panel.md#designing-an-admin-frontend)
before writing markup or CSS for the workbench: the shell, a panel, the wizard
or the recovery page.

- [The workbench interface](docs/admin-ui.md) is the binding rule for every
  screen of the workbench - the kernel's panels, the panels of a feature, the
  wizard and the recovery page: the build of a view, lists, forms, saving,
  dialogs, feedback, buttons, words, narrow widths, the keyboard and the tokens
  for type, weight, space and height. A panel reads those tokens and writes no
  size of its own; a view is reviewed against its checklist.
- Maintain keyboard focus, labels, error text, small viewports, coarse pointers,
  and `prefers-reduced-motion`; do not encode meaning only by color or hover.
- The style bundle of the site has four layers, declared in its first rule:
  `@layer nino.reset, nino.components, nino.theme, project;`
  (`\Nino\Modules\Assets`, see [Assets](docs/features.md#assets)). A rule in a
  later layer overrules a rule in an earlier one whatever its specificity and
  wherever its file stands. `Nino.css` is the layer `nino.reset` and holds it
  itself (the tokens and the reset); the bundle puts the stylesheets
  of features and modules - the standard parts of a feature among them - in `nino.components`, the project's own `assets/theme.css`
  in `nino.theme` and its other files below `assets/` - `style.css` among them
  - in `project`. A file never writes a layer of the four, and a project never
  writes one at all: the bundle does, and it repairs a file whose braces do
  not balance as a browser would, inside its layer. A rule of the project overrules a rule of a feature or of
  `Nino.css` with no more than a plain selector. An `!important` turns the
  order of the layers round, so `Nino.css` keeps none in `nino.reset`; the
  workbench's bundles are no part of this.
- A design layer turns `_nino/Nino.css` through the custom properties its
  `:root` declares, and the comments there are the reference. A new default is
  declared in `Nino.css`. The standard parts of a feature read those
  tokens and nothing else of the page.

### Templates

- `.tpl` files contain HTML+, never PHP, and no inline event handlers.
- Use valid semantic HTML and accessible names: real `button` controls for
  actions, real `a` elements for navigation, a label on every form control and
  suitable alt text on every content image.
- Do not assume JavaScript is available for essential content.

## 7. Recipes and the feature manual

The five extension recipes linked from the table in section 3 and the feature
manual [`docs/features.md`](docs/features.md) are part of this specification:
every rule above applies inside them, and a change to a contract they describe
updates the recipe or the manual in the same patch.

## 8. Security review required for every extension

Security is not a separate cleanup pass. Apply the following questions while
designing the behavior and assert important boundaries in tests.

### 8.1 Trust, authentication and CSRF

Treat all of these as untrusted: `$_GET`, `$_POST`, headers, cookies, the request
body, uploaded bytes, and IP forwarding headers; Admin and Editor payloads, even
after login; values loaded from editable `config.php`, text, Elements, and
templates; filenames and IDs supplied by a browser; imported translation JSON;
external API, webhook, feed, and mail data; and HTML returned from a project
callback. Authentication proves who sent data, not that it is valid or safe for
HTML, a path, a header, or a class name. Validation in the browser is a
convenience: repeat it on the server.

- Every panel API method calls `Admin::guardPerm()` with the panel's own
  permission; `Admin::guard()` alone is for the one screen every account may use.
- Runtime management endpoints check a specific `Auth::checkPermission()`
  value; read and write permissions are distinct when their risk differs.
  A surface outside the workbench asks `\Nino\Auth::guard()` for session,
  token and permission at once and writes the refusal with `\Nino\Auth::deny()`.
  That guard starts no daily backup: a surface whose owner may never open the
  workbench calls `\Nino\Modules\Backups::maybeRun()` after the guard passed,
  behind `class_exists()` ([the daily backup](docs/features.md#a-surface-outside-the-workbench)).
- Do not accept a username in the request and check that user's permission as
  authorization for the current caller, expose workbench actions through a new
  public route, or implement parallel ad-hoc auth cookies: session fixation
  protection and the cookie policy stay in the kernel.
- Respect `./nino/csrf/blocked` before runtime write behavior; admin guards also
  respect an already failed response. Do not exempt JSON requests merely because
  their content type is JSON. A signed webhook exemption validates raw bytes,
  timestamp/replay window, algorithm, and secret using constant-time comparison.

### 8.2 Identifiers, paths, classes, URLs and output

- Define a full-match allowlist regex for IDs and slugs. Reject `..`, slashes
  where a flat segment is expected, null/control characters, and empty
  normalized values. Validate structure before resolving or escaping.
- Resolve project paths through `Filesystem` or a fixed owned base directory.
  Never concatenate onto `Filesystem::getPath()` for a private path - that is
  the public, webserver-facing root; `Filesystem::path( $appData, '/text' )`
  resolves `Filesystem::PRIVATE_DIRS` against the private root instead.
- Never pass a request-derived class string to autoloading or `method_exists()`,
  and never let a request choose an arbitrary callback method.
- Validate schemes for links: reject `javascript:` and unexpected data schemes
  where the value can enter an `href` or `src`.
- For outbound HTTP, allowlist destinations where possible and set time and size
  limits; a feature that needs the network goes through `\Nino\Fetch::get()`
  (https only, no redirects), and never on a page request. An address that
  nobody typed - one a signed list names - is asked `\Nino\Fetch::isPublic()`
  first.
- A token a renderer gives `\Nino\Components::fill()` is markup the renderer made, and it escapes every
  value in it with `\Nino\Components::escape()`; the arguments of the call arrive escaped. What a token
  or an argument holds is never read again.
- Escape at the output context (section 5); a CSS, JS, mail header or shell
  context needs handling of its own. Do not trust a rich-text editor's client
  filtering or concatenate request data into inline scripts or styles; keep CSP
  nonces and the security headers, and add no `unsafe-inline` or remote CSP
  source merely to make one widget work.

### 8.3 Files, uploads and privacy

- Use Nino's image processing API for uploads: enforce size, decoded format,
  width/height, and an owned destination, and store generated relative
  filenames, not a browser filename or absolute path.
- Do not delete a previous image until the new value was persisted (restore or
  clean up on veto, as current image flows do). Delete only files proven to be
  owned by the exact record or slot, and never recursively delete a path
  assembled from a request. Keep secrets and runtime records out of versioned
  templates and text.
- Public login, reset, newsletter, and account-like flows return generic
  responses that do not reveal whether a record exists. Rate-limit
  authentication, public mail, signup, and expensive endpoints, and bound log
  and submission retention.
- Do not log passwords, CSRF tokens, session IDs, authorization/cookie headers,
  backup keys, full request arrays, or unnecessary personal data. Export only the
  requested content scope.
- A translation import is merge-only and validated against schema and path;
  unknown keys and the technical, global and image fields stay untouched.
- A feature that processes personal data MUST bring its section of the privacy
  policy, as the [feature manual](docs/features.md#the-install-unit) writes it.

### 8.4 Failure behavior

- Use `400` for malformed input, `401` for missing authentication, `403` for
  insufficient permission, `404` for an intentionally public missing resource,
  `409` for conflicts, `429` for rate limits, and `500` for an internal write
  failure where the operation did not complete.
- Do not report success before persistence succeeds, do not turn a recoverable
  logging failure into loss of a successfully handled public request, and do not
  swallow programming errors under a broad `catch(Throwable)`.
- Code that cannot go on ends the request with `\Nino\Runtime::fail( $message )`, never with `trigger_error( ..., E_USER_ERROR )`: it throws
  `\Nino\Failure`, an `\Error`, which the handler logs and answers with a `500`. A `catch( \Throwable )` around code that may call it
  (a callback, a module's method, a write of `config.php`) catches `\Nino\Failure` first and throws it again.
- A failure a person can cause carries a code with text in both interface
  languages, and only a `401` for an ended session carries the code `session`;
  see `\Nino\Http::fail()` and the [panel recipe](docs/recipes/admin-panel.md#saying-what-happened).

## 9. Common incorrect approaches and their correction

| Incorrect | Correct |
| --- | --- |
| Bind an Elements image to a textfill or a fixed value | An Elements image binds to a `field` of the collection's model |
| Prefix reusable includes with `page-`, or add metadata below markup | Reserve `page-*` for full page templates; put the `nino:template-name` comment at byte zero |
| Return html+ from a shortcode - a `[csrf]`, a textfill, a `[template ...]` - and expect the page to draw it | What a shortcode answers is finished and shows as the text it is. Draw the source in the shortcode, with `\Nino\Html::renderSource()` |

## 10. Tests and validation

Every test is a standalone script that creates its own isolated temporary
project and does not rely on a previously installed working tree. The commands CI
runs - every `tests/*-smoke.php`, the JavaScript suites, PHPStan and ESLint - are one
block in [docs/deployment.md](docs/deployment.md#tests-before-go-live): run the
suite of the area you changed, and the whole block for a change to the shared
kernel, security, the filesystem, the installer or an interface two parts share.
`tests/run.sh` runs the suites it is given side by side, each a process with a
sandbox of its own: a suite MUST NOT rely on another one, on the order they run
in or on a file outside its sandbox. A loop that looks for a race takes its
rounds from `ninoRounds( $few, $many )`: the few in every run, the many where
`NINO_TEST_STRESS` is set, which CI does once a night. A test that needs
another process to hold a lock holds it until it is told to let go, never for a
length of time.
PHPStan and ESLint MUST report nothing new: a finding listed in
`phpstan-baseline.neon` may be fixed and its entry removed, a new finding is
never added to the baseline. Report a check whose interpreter, extension,
browser capability or fixture was unavailable as not run, with the reason.

A change to what a catalogue feature reads from the kernel - the page
`tests/fixtures/unit-without-category`, `Nino.css`,
the base unit's templates and keys, the feature contract - is also checked by
the catalogue itself, before the patch is delivered:
`NINO_ROOT=$PWD ../nino-features/bin/check.sh`, with
[dapeio/nino-features](https://github.com/dapeio/nino-features) cloned beside
it. A rename that spans both repositories is a coupled pair (section 2).

A useful smoke assertion tests what a caller can see: the exact status and a safe
response shape, the data persisted after a fresh read, two independent changes
that both survive, the denial of a missing permission or CSRF token, sanitized
rendered output, and a stable UI state after a request - on the failure branch as
well as the happy path. It does not assert only that a method exists, snapshot an
entire unstable page, check a CSS class with no behavioral reason, call a private
method instead of the public flow, or pass because errors were globally suppressed.

A test holds structure and function, never content. Content is what an author or
a designer changes without changing what the code does: the wording of a text
(`text/<locale>.php`, a mail, a label), a value or a declaration of a shipped
stylesheet, the markup of a shipped page or template beyond what a script or the
kernel reads, a sentence or a table row of a document, and the list of what a
folder delivers. A change to any of these MUST NOT need an edit of a test, so a
test MUST NOT hold a literal of shipped content: it compares with the value the
shipped file holds for the key, states a rule over everything a folder holds
instead of naming what it holds, draws fixtures of its own where it compares
bytes, and asks the behaviour through the public flow instead of reading shipped
source for a spelling. What a script, the kernel or a feature reads - an id, a
class a script toggles, a `data-` attribute, a route, a status, an error `code`,
a text key - is structure and is pinned. A change of content alone adds no test;
where it turns a suite red, the suite held content and is corrected, not
re-recorded.

A test of a component by schema draws it through `\Nino\Components::render()` or `\Nino\Html::renderSource()` and
pins what a value must not do: a value that spells a call (`[template /x]`), a fill (`[[/key]]`) and a placeholder
(`[[content]]`), a quote that ends an attribute and a null byte, in the call, in a text key and in a token of a
renderer's `fill()`, comes out as the text it is. A scan that reads sources asks `\Nino\Components::sources()` and
is pinned against what the drawing reads for the same source.

## 11. Definition of done

For every artifact: the syntax checks, PHPStan and ESLint pass with nothing new,
and the tests named in section 10 pass. In addition:

- [ ] The class is where the autoloader looks for it, and it answers what its kind asks for: a panel `actions()`, `nav()` and `perm()` (a runtime module's panel is returned by `adminPanels()`, a workbench one is `_admin/Nino/Modules/<Name>/Admin/Admin.php`); a runtime module `init()`, which registers behavior without output or incidental writes; a feature a `feature.php` that `\Nino\Features::manifest()` reads without a warning, with the class file beside it.
- [ ] Every panel action carries the panel's slug and guards itself with `Admin::guardPerm()` and the panel's permission; payload, IDs, enums, lengths and paths are validated; persistence is atomic and failures are returned.
- [ ] A technical route has one owner and the right callback identity; shortcode and response output is context-safe; a write enforces CSRF, auth, validation and a rate limit as applicable; shared files use atomic mutation and bounded retention.
- [ ] A panel - the kernel's or a feature's - keeps the [workbench interface](docs/admin-ui.md): the checklist at its end passes for every view it adds or changes, and its stylesheet names type, weight, space and height through the tokens of `_admin/assets/style.css`.
- [ ] A panel's `assets()` names project-relative `.js`/`.css` only (through `Panels::relative()` for a module), its JS namespace equals the nav uri, and its `template()` is a fragment with no head, link or script of its own. It uses the existing UI primitives and safe DOM construction, sends requests through `Nino.adminUi.api.call()`, gives a failure a person can cause a code with text in both languages, and reports unsaved input to `Nino.admin.dirty` (feature-detected), with a save that ends in `done( ok )` on every way it can end.
- [ ] A component's schema validates - every attribute has a `default`, every `choice` its `options` with the default among them (or the name of a static method of the feature's own class that answers them, see the [component recipe](docs/recipes/component.md)) - and its renderer, `component<Name>()` of the feature's class or the callable given to `addComponent()`, has the signature `( array &$appData, array $args, string $content, array $context ): string` and keeps the rendering rules of section 5: it returns what it made itself and `$args['value']`, and escapes everything else through `\Nino\Components::escape()`. A source that resolves to nothing renders nothing, and a call with an unknown attribute renders all the same. A component by schema passes `\Nino\Components::validate()`, has an `in` where it is to be offered, and its renderer, if it has one, answers finished markup that it had `\Nino\Components::fill()` make from the template of its component; one with `'children' => 'nodes'` has a renderer, which draws the nodes, and a renderer that draws html+ of its own draws it with `\Nino\Html::renderSource()` inside its own markup. What a renderer returns is finished: nobody reads it again. A component is registered one way, in a feature's folders or by `addComponent()` in a module's `init()`. A scan for the keys and slots of a template asks `\Nino\Components::sources()`. A component a feature brings in folders names its `group` and has the folder `groups/<group>/` with a `group.php`; the standard part of that group reads only the tokens of the brand, of the page and of its own components and meets only classes of its own components (`\Nino\Components::partProblems()`), and the feature's own suite asks it of every part it ships.
- [ ] A shortcode that has html+ of its own to draw - a template, the content between its tags - draws it with `\Nino\Html::renderSource()` and `\Nino\Html::context()`, and a value it puts into that text has every `[` written as `&#91;` (`\Nino\Feature::classes()` does): what is put in before the drawing is read with it. Its answer is finished.
- [ ] An installer unit is the module's own `install/` directory with a unique slug as its key; the manifest uses recognized keys and installer slugs for requirements; templates, files, types and text land in exact paths; config defaults preserve existing custom values; a reapply is idempotent and a deselect deletes no copied file. `elements` only adds (a deleted section stays deleted where the module keeps a tombstone) and `navs` creates a menu only in the wizard's apply step and only while the project has none; `menus`, a feature's unit only, puts pages a feature routes at run time at the end of menus the project has, once, and makes no menu.
- [ ] A feature's `key` is a unique slug, `version` is `major.minor.patch`, `nino` names the constraint it was written against - its floor is the kernel whose vocabulary the feature uses - `requires` lists feature keys and `data` the `/data/` files it owns. Every setting has a known type and a validating default (no default on a `secret`) and is read through `\Nino\Features::setting()` with a default. The unit is add-only safe: nothing relies on overwriting, no uninstall is promised, runtime routes live in `init()`; `upgrade()` migrates only the feature's own data and is idempotent, and an owner of `data/` registers `/nino/admin/restore`, and one of a database that is written in place registers `/nino/admin/backup` and hands over a copy that is whole.
- [ ] A page unit keeps route and template separate, with one owner each; its `page-*.tpl` filename and display metadata are valid; sections have unique semantic IDs and stable fill paths; includes omit `.tpl` and resolve to shipped or copied files; required text, modules, image slots and Element types are supplied. Every key it delivers follows the grammar: `/template/<file name without .tpl>/<part>/<name>`, `/template/common/...` only in the base unit, no `/project` or `/_nino` key, the same keys in every language, and a template whose name has a dot or an upper-case letter carries no key of its own. A page's name, title and description are proposed by the manifest's `suggest`, never by a `/_nino` key in a text file. A page template the Builder reads is written back byte for byte.
- [ ] Activation, API, shortcode, failure, denial and - for a module panel - its absence while the module is off are covered by a test; a feature's own test, `features/<Name>/tests/<key>-smoke.php`, loads `tests/harness.php` (three levels up or `NINO_ROOT`).
- [ ] The documentation says what the code now does: the manual or recipe that states a changed contract changes in the same patch, a link into it still lands on a heading, and `README.de.md` follows `README.md` - English is canonical, the German mirrors it with the same commands and paths, so a change to one is made in both. Every other document is English only, except the developer guide in `docs/guide/`, which is German only.
