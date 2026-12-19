# Nino — Developer Manual

This manual describes the technical work with Nino — from the entry point through routing and rendering to custom modules, persistent data, and security. Where the code states a list itself — the callbacks the kernel fires, the classes, the modules, the methods of a panel — the manual names the place instead of copying the list. Setting up a project is the [Setup Wizard](setup.md) manual; one kind of change at a time is walked through in the [recipes](recipes/README.md). The way in before all of them is the [developer guide](guide/README.md), written in German: an overview in plain language and tutorials that build one feature from its first file to its test.

**Developer Profile:** For simple websites, solid knowledge of HTML, CSS, and JavaScript as well as PHP basics is sufficient. Templates consist of HTML+, i.e., HTML with textfills and shortcodes. Only custom application logic, external interfaces, or new modules require deeper PHP knowledge. A finished project can then be largely maintained in the workbench, `/_admin`.

---

## The Pillars

A website is a few clearly separated parts. `config.php` holds the technical structure - routes, modules, languages, accounts; `text/` and `elements/` the multilingual editorial data; `templates/` the HTML, as `.tpl` files; `data/` what the running system writes; PHP modules extend the process through callbacks. Everything a web server must never deliver lives in `private/`, everything a browser loads directly in `public/`; the short forms used throughout - `/text`, `/data`, `/images` - are virtual paths that Nino resolves into one of the two.

| Pillar | Consequence |
| --- | --- |
| **No dependencies** | No external runtime packages, no Composer bootstrap, no database: kernel and included modules are part of the project, and only PHP and the documented extensions are needed |
| **File-based project** | Configuration, texts, elements and templates are readable files, so the project can be transferred together, versioned with Git and checked without database tools. Large relational data or transactions belong in a database behind a module of the project |
| **Central state** | `$appData` is one array: `init()` creates it once, the kernel and the callbacks receive it by reference and change their own part. The request and its response stay apart in `$request` |
| **Logic and presentation apart** | `.tpl` files hold HTML, textfills and shortcodes, never PHP; modules and callbacks do the logic, and shortcodes are the controlled link between the two |

Every request runs the same three calls:

```php
$appData = \Nino\init();
$request = \Nino\request( $appData, $_SERVER );
\Nino\output( $appData, $request );
```

A key of `$appData` under `/...` belongs to the stable configuration and data space (`/nino/http/routes`), a key under `./...` to the current request alone (`./nino/locales/current`). The notation decides nothing about persistence: a `/...` value is saved only when a writer is asked to, see [Persistent Data](#persistent-data-and-concurrent-write-access). No stored file gives a request a `./...` key: one found in `config.php` is not read and is named in the log, once an hour, and a unit's `config` is not read for one either. `\Nino\AppData::writeContentData()` writes none, naming it in a warning. One somebody wrote into `config.php` by hand stays in the file, unread, until the next write of a key of its own through `writeContentData()` takes it out.

### Where does a change belong?

| Task | Location |
| --- | --- |
| Change a page title | a textfill in `text/`, or the Text panel |
| Add a team member | an element, in the Elements panel |
| Compose a page from sections, columns and components | the Builder, a feature from the catalogue |
| Change lower-level HTML | the HTML+ editor, or the `.tpl` file in `templates/` |
| Create a public URL | a route in `config.php`, or the Routes panel |
| Output a dynamic list | an element query, or a shortcode with a callback |
| Add technical function | a module of the project |
| Add a packaged function - a newsletter, a search | a feature from the catalogue, copied into `features/` and switched on in the Features panel |
| Change the look | the tokens `--brand-...` and `--page-...` in `assets/style.css`; where the catalogue features are on, the brand and the sizes in Design, the working theme in the Theme lab (its tokens, looks and blocks) and another theme with *Activate* in the Theme catalogue |

## Entry Point and Runtime Model

The three calls are the entire runtime, and the next section takes them one by one. There is no teardown phase: whatever has to outlive the request must be written to the file system explicitly.

### `$appData` and `$request`

Nino separates the state of the application from the state of a single HTTP operation:

- `$appData` contains configuration, registered callbacks, caches, the current user, and other runtime data.
- `$request` contains the normalized input and the resulting response.

Both arrays are passed by reference. This keeps it visible which method reads or modifies data; a hidden container or global service locator is not necessary.

The relevant part of `$request` looks simplified like this:

```php
[
    '/nino/http/request' => [
        'method' => 'GET',
        'uri'    => '/contact',
        'query'  => [],
        'header' => [],
        'body'   => '',
        'ip'     => '127.0.0.1',
    ],
    '/nino/http/response' => [
        'uri'        => '/contact',
        'locale'     => 'de_DE',
        'header'     => [],
        'body'       => '',
        'statusCode' => 200,
    ],
]
```

### Configuration Outside the Document Root

`NINO_PRIVATE_DIR` moves the complete private tree out of the webroot, `NINO_CONFIG_DIR` only `config.php`, `NINO_APP_DIR` the root of the project's own PHP classes (`app/`) and `NINO_FEATURES_DIR` the root of the installed features (`features/`). Each is defined before the kernel is loaded - in every entry point, with the same value - and replaces its directory as a whole; none of them moves the kernel's own `Nino\` classes. The examples and the pitfalls are in [Deployment](deployment.md#configuration-and-application-source-outside-the-webroot).

---

## Request/Response Lifecycle in Detail

### 1. `\Nino\init()`

`init()` executes the core components in a fixed order:

```php
AppData::prepare( $appData );
AppData::prepareSession( $appData );
Runtime::init( $appData );
Filesystem::init( $appData );
AppData::init( $appData );
Locales::init( $appData );
Csrf::init( $appData );
Html::init( $appData );
Auth::init( $appData );
Modules::callModules( $appData, 'init' );
```

The order is part of the runtime contract:

- `AppData::prepare()` sets up the internal runtime areas of `$appData`.
- `AppData::prepareSession()` provides the session configuration - and the two `/nino/error/` switches, so a failure in this window can still be logged - before PHP starts the session.
- `Runtime::init()` sets up PHP error handling and starts or takes over the session.
- `Filesystem::init()` determines the project and configuration path and initializes the file cache.
- `AppData::init()` loads `config.php` into `$appData`.
- `Locales`, `Csrf`, and `Auth` determine language, CSRF state, and current user; `Html::init()` between them registers the three shortcodes the kernel owns itself, `[json]`, which the base templates use in their schema.org block, `[imagevalues]`, which the head of a page and the mail use for the address of the logo, and `[link]`, an anchor to a page of the site that knows whether it is the page that is shown, whatever modules a project has.
- Only then does `Modules::callModules()` initialize the modules registered under `/nino/modules`.

Thus, a module can rely on the core functions and the loaded configuration. Conversely, the basic initialization must not depend on an optional module.

### 2. `\Nino\request()`

Processing a request consists of these steps:

```php
Http::request( $appData, $request );
Html::addFills( $appData, [ /* values that depend on $appData alone */ ], '*' );
Http::response( $appData, $request );
Locales::response( $appData, $request );
Html::addFills( $appData, [ /* values that depend on the request */ ], '*' );
Html::response( $appData, $request );
```

`Http::request()` does not read directly into arbitrary project variables but normalizes method, URI, query, header, body, basic auth data, and client IP under `/nino/http/request`. The query is read as PHP reads one, within PHP's own limits: the first `max_input_vars` pairs, and no key nested deeper than `max_input_nesting_level`. A query with more is cut to that, not refused - PHP's warning for it is fatal here, and one request with a long enough query would otherwise be a `500` on every address. Simultaneously, a response is created with an empty body, status `200`, and the preset security headers.

The runtime textfills are added in two passes, and the split matters. `/nino/dir`, `/nino/public`, `/nino/date/year`, `/nino/favicon/stamp` and `/nino/favicon/svg` answer to `$appData` alone, so they are registered **before** `Http::response()`: a response callback that renders a template is a real caller — `Modules\Form` and `Modules\Newsletter` build their HTML mails in exactly that window, and a fill registered after it would reach them as the literal `[[/nino/public]]`.

`Http::response()` searches for a matching route under `/nino/http/routes`, takes over its values into the prepared response, and then executes the global and route-specific response callbacks. `Locales::response()` takes over the language resolved by the route. Only after that does Nino add the textfills that need the resolved request: request URI, response URI, locale, and current user.

`Html::response()` renders the body only if it is a string. Arrays and other structured values remain unchanged and are later output as JSON.

### 3. `\Nino\output()`

`Http::output()` finalizes the response:

- Non-string bodies are JSON-encoded and receive a suitable `Content-Type`.
- Project and standard headers are merged.
- Status code and headers are sent.
- Where the response carries work asked for with `afterResponse()` and no server ends the connection by itself (no `fastcgi_finish_request()`, no LiteSpeed), the kernel tells the length of the body and says `Connection: close`, unless the response names a `Connection` of its own: the browser's next request then is not served on the connection that waits for the work. A file, the range of one and the answer to `HEAD` for one keep the length they have - that of the file or of the range - and get the `Connection: close` alone; so does a download, whose own length counts as the kernel's while it is still the length of the body; a `Content-Length` somebody set, whatever it says, drops the work. `download()` leaves its length on the request under `./nino/http/download` for that.
- A response that names a `file` has the file sent in place of its body, after the headers and in pieces: whole, or as the one byte range the request asked for. Every output buffer is ended first and PHP's own output compression is switched off for the request, so that the bytes leave as they are, and the visitor's session is closed, so that a long download does not keep their other requests waiting (see [Answering a File](#answering-a-file)).
- For `HEAD`, the body is not output - and no byte of a file.
- Then the script ends with `exit`.

> **No direct output during runtime:** `echo`, `header()`, and `http_response_code()` break Nino's fundamental concept and must not be used in the regular request/response lifecycle. They bypass the common response path and can corrupt headers, JSON responses, and tests. Instead, modify `/nino/http/response`.

---

## Routing and Responses

Routes are located under `/nino/http/routes` in `config.php`. The public key consists of method, colon, and URI:

```php
'/nino/http/routes' => [
    'GET://' => [
        'uri'  => '/home',
        'body' => '[template /templates/page-home]',
    ],
    'GET://contact' => [
        'uri'    => '/contact',
        'locale' => 'de_DE',
        'body'   => '[template /templates/contact]',
    ],
    'POST://api/example' => [
        'uri'  => '/api/example',
        'csrf' => true,
    ],
]
```

The array key describes the route requested from outside. The `uri` field is its internal identity. This separation is useful when multiple public URLs should show the same behavior or a localized route should remain internally stable.

A page in several languages has one route per language: the routes share the page's `uri` and each carries the `locale` of its language, so `GET://contact` (`en_US`) and `GET://kontakt` (`de_DE`) are one page, each reached at the address of its language. A route without `locale` serves every language. The address that is requested sets the visitor's language when its route has a `locale` (`Locales::response()`) and leaves it as it is when it has none; the language switch sends the visitor to the page's `GET` route for the language chosen (`\Nino\Http::findRouteUri()`, which asks for the method as well, since the endpoint of a form can share the `uri` of the page it stands on). The Routes panel writes this the way `\Nino\Modules\Legal` does: an address of one language is a route with that `locale`, the address the other languages share is one route without - a page has at most one -, and a page whose languages share one address keeps the one route. The fill `/_nino/webpage<uri>/uri` is the address of the current language: every language's `text/<locale>.php` holds its own, `global.php` the one that serves every language, else the native language's.

A route carries `uri`, `body`, `statusCode`, `header`, `locale`, `feature`, `csrf` and `maintenance`, among others. `\Nino\Http` reads the first six where it resolves the route and builds the response; `csrf` is read by `\Nino\Csrf` and `maintenance` by `Modules\Maintenance`, and each is documented where it is read.

A route with `'feature' => '<key>'`, or a list `'feature' => [ '<a>', '<b>' ]`, answers only while that feature is on (the `active` of `\Nino\Features::all()`), or every one of the list. For a feature that is off, removed or unknown, or a value that is no string and no non-empty list of strings, `\Nino\Http::requestRoute()` takes the route for no route: the walk goes on to the wildcard route above it, then to `GET://404`, then to the minimal 404. So the request is answered as one to an address the project does not have, and every caller of `requestRoute()` - the CSRF guard, the cache, a feature that asks whether a path has a page - sees the same. `\Nino\Features::all()` is read only for a route that names a feature. The sitemap lists the stored routes and does not ask for the feature. The install unit of a feature sets the key on the pages its components draw ([the install unit](features.md#the-install-unit)).

If Nino cannot resolve a route, `GET://404` is used. If this route is also missing, a minimal `404` response is created.

Wildcard routes end with `/*`. For a request to `/blog/entry`, Nino also looks for a missing exact route step by step in parent paths, e.g., `GET://blog/*`. The internal `uri` of the found route remains the fixed anchor for callbacks and rendering.

### Example: Modify a Response with a Callback

```php
\Nino\Callbacks::registerCallback(
    $appData,
    '/nino/http/response/GET://api/example',
    static function( array &$appData, array &$request ): void {
        \Nino\Http::ok( $request, [
            'version' => \Nino\VERSION,
            'status'  => 'ready',
        ] );
    }
);
```

`Http::ok()` sets the body of a successful response. `Http::fail()` sets the status code and a uniform `error` field - the English message for a developer or a log - and, optionally, a stable `code`, its `params` and the `field` the value was refused for, which the workbench turns into a sentence in the interface language. Both modify the passed `$request` directly and are more readable than manually setting all fields, especially for JSON routes.

Route-specific callbacks use the **internal response URI**:

```text
/nino/http/response/<METHOD>:/<response-uri>
```

For `GET` and the internal URI `/contact`, the name is therefore `/nino/http/response/GET://contact`. It is only executed after the general callback `/nino/http/response`.

### Answering a File

A response that is a file - a download, a document, an audio or video file - names it instead of holding it. The module sets `file` on `$request['/nino/http/response']` to the absolute path of a regular, readable file, sets the headers it knows (`Content-Type`, `Content-Disposition`, `Cache-Control`) and writes no body:

```php
// in init(): the endpoint belongs to the module
$appData['/nino/http/routes']['GET://download/report'] = [ 'uri' => '/download/report' ];

\Nino\Callbacks::registerCallback(
    $appData,
    '/nino/http/response/GET://download/report',
    static function( array &$appData, array &$request ): void {
        $request['/nino/http/response']['file'] = \Nino\Filesystem::path( $appData, '/data/reports/report.pdf' );
        $request['/nino/http/response']['header']['Content-Type'] = 'application/pdf';
        $request['/nino/http/response']['header']['Content-Disposition'] = 'attachment; filename="report.pdf"';
        $request['/nino/http/response']['header']['Cache-Control'] = 'private, max-age=3600';
    }
);
```

The path is the module's own: resolved through `\Nino\Filesystem::path()` or from a directory the module owns, never built from what the request says. An identifier in the address is checked against a list of the module's before it picks a file, a file behind a permission is named only after `\Nino\Auth::checkPermission()` has said yes, and the name in `Content-Disposition` is a header value like any other: one that comes from data is built from an allowlist of characters, never from what a request or an editor typed. The module does not read the file, does not call `readfile()` or `fpassthru()` and does not echo it: the kernel sends it, after the headers and in pieces of at most 1 MiB with a flush after each, so that a file of any size costs no more memory than one piece, and stops when the client has gone. (`\Nino\Http::sendFile()` is the one place besides the body where the response path writes to the output.)

Work asked for with `\Nino\Http::afterResponse()` runs after the last byte of a file, and also where the client leaves the download: the kernel then stops sending at the first byte the client refuses and runs the work. Where no server lets the client go itself, the length of the file or of the range tells the client where the response ends. A response made of a file that does not stream - the `416`, the `404` - is a body like any other for it. A file with an encoding somebody else set, or behind an output buffer that stays when output() has ended what it can - one started without the flag to be removed, and every buffer below it - and that has a handler of its own or holds bytes, is sent as it is where no server lets the client go itself, and the work does not run.

What the kernel makes of a response with the status `200` that names a file:

- `body` is ignored and emptied, whatever type it has. `Content-Length` is the size of the file, `Accept-Ranges: bytes` is added, `Content-Type` stays what the module set and is `application/octet-stream` where it set none, and `Last-Modified` is the time of the file as an HTTP date unless the module set one. The headers every response starts with are merged as for every response.
- For `GET` and `HEAD`, a request for one range - `Range: bytes=0-499`, `bytes=500-` or `bytes=-500` - is answered `206 Partial Content` with `Content-Range: bytes 0-499/1234` and the length of the part as `Content-Length`; an end beyond the file is its last byte. A range that no byte satisfies - a start at or past the size, a suffix of `0`, any range of an empty file - is a `416` with `Content-Range: bytes */1234` and no body. A `Range` that is not of this shape, or asks for more than one range, is ignored and the whole file is answered, as is any `Range` sent with another method. `\Nino\Http::byteRange()` is that arithmetic, public and pure.
- A `HEAD` request gets the headers of the `GET` and not a byte.
- A `file` that is no regular, readable file when the response is sent - gone, renamed, a directory, no string - is a `404` with the body `Not Found` as plain text, without the `Content-Disposition` and the `Cache-Control` the module set for the file, and the kernel records a warning that names no path: a path is never written into a response.

What is to be sent is left on the request under `./nino/http/stream` - `[ 'path' => ..., 'start' => ..., 'length' => ... ]` - by `_finalizeResponse()` alone - `output()` sends it for every method but `HEAD`, which gets the headers alone - and the key is absent where there is nothing to stream (no `file`, a status other than `200`, a `404`, a `416`). A response whose status is not `200` does not answer a file: its `file` is not read and the response is sent as it is, a `Range` on it or not. `If-Range` and ranges in several parts are not implemented - `If-Range` is not read, so a range is answered whether or not the file changed since the client saw it, and a request for several ranges is answered with the whole file. The Cache module never stores a response that names a file.

---

## Callbacks: The Common Extension Mechanism

Kernel, modules, and project code communicate via named callbacks:

```php
\Nino\Callbacks::registerCallback(
    array &$appData,
    string $name,
    mixed $callback,
    int $prio = 5
): void;

\Nino\Callbacks::doCallbacks(
    array &$appData,
    string $name,
    mixed &$args = null,
    mixed ...$more
): mixed;
```

Priorities range from `0` to `9`; lower values run first. Invalid values are set to `5`. Each handler receives `$appData` and `$args` by reference:

```php
static function( array &$appData, mixed &$args ): mixed {
    // read, modify, or return a new value
    return $args;
}
```

What follows `$args` in the call of `doCallbacks()` (`...$more`) is handed on, in that order, to every handler as its third argument and the ones after it. A handler that declares fewer parameters is called with the arguments it declares: PHP drops the arguments a userland function or closure does not declare. A hook says in its description what it hands on; `/nino/shortcodes/assets/output/css` and `/js` hand on the bundle the link is written for, as `/.cache/style.css`.

A return value not equal to `null` replaces `$args` for the next handler. `null` leaves the value already modified by reference unchanged.

The exact semantics are important: The callback chain does not have a general abort value. Even after `false`, further handlers run. `false` only acts as a veto where the calling code explicitly checks this result, e.g., before certain element write operations. Security logic such as CSRF protection therefore sets a clear state in `$request` instead of relying on an apparent abort of the chain.

Callback paths under `/nino/*` are reserved for the kernel and the included modules. For project-specific events, use your own namespace:

```php
\Nino\Callbacks::doCallbacks( $appData, '/project/catalog/import', $rows );
```

This keeps it clear which events belong to the kernel and which are part of the project.

---

## Persistent Data and Concurrent Write Access

Nino stores all content in the file system. This is easy to secure and transfer but makes a clear structure and controlled write operations particularly important.

### Save Configuration Targetedly

Which content belongs in `config.php`, `text/`, `elements/`, `templates/`, and `data/` is named in [The Pillars](#the-pillars). For development, it is especially important that loaded values are not automatically written back.

`config.php` is loaded into `$appData` at startup. Selected top-level keys can be saved targetedly:

```php
$written = \Nino\AppData::writeContentData( $appData, [
    '/nino/http/routes',
    '/nino/locales',
] );
```

The method reads the file as it stands at that moment, only takes over the specified keys, and then writes atomically. It answers `true`; where `config.php` cannot be locked or written it ends the request with `\Nino\Runtime::fail()`, a 500. Auth sessions are additionally merged via a three-way comparison so that parallel logins or logouts do not unnoticedly overwrite each other's state: a session that another request ended stays ended, and a login that began before the password was changed or the account switched off opens no session.

### `Filesystem`

`Filesystem` encapsulates path resolution, serialization, cache, locks, and atomic write operations:

- `.php` files are saved as `<?php return ...;` and read via `include`.
- `.json` files are JSON-encoded and decoded; one that does not decode answers the default, like a file that is not there.
- Read accesses are cached based on modification time and file size.
- Write operations first create a temporary file in the target directory and then replace the target via `rename()`.
- Locks are sidecar files under `/data/.locks`; their name is derived from the target path.
- Paths with `..` or a nul byte are rejected as an additional protective layer - by every door of `Filesystem`, not only by the two that read and write content: `path()` and `url()` answer `''`, `fileExists()`, `lockFile()`, `putFileContent()` and `mutate()` answer `false`, `getFileContent()` answers its default, and `forceDir()` creates nothing. `path()`, `url()` and `forceDir()` say so in the log, so a call site that forgot to validate its own input is findable; the reads, the writes, the existence check and the lock refuse as quietly as they would a missing file. The nul byte is the half that is not merely a second layer: PHP's own `mkdir()`, `fopen()`, `rename()` and `glob()` throw a `ValueError` for one, which the `@` in front of them does not suppress, so without this rule a nul byte where a `..` would have answered `false` was an uncaught 500.

For a simple, complete replacement, `\Nino\Filesystem::putFileContent( $appData, '/data/example.php', $content )` is sufficient. A fifth argument, `$mode` (`putFileContent( $appData, $path, $content, false, 0600 )`), gives the file that mode whatever it had: the temporary file is made exclusively and gets the mode before the first byte is written to it - for a mode that shuts the group and the others out in `.private-tmp/` beside the file, a folder of the mode `0700` of the owner of the process, made with `mkdir()` and checked where it is there (no link, the owner, the mode), a failed write where it is not - the umask of the process is not touched, and a mode that cannot be set is a failed write (a system that has no modes does not refuse). Without it the file keeps the mode it has.

For a read-modify-write operation, `mutate()` should always be used:

```php
\Nino\Filesystem::mutate(
    $appData,
    '/data/counter.php',
    static function( array $current ): array {
        $current['value'] = (int) ( $current['value'] ?? 0 ) + 1;
        return $current;
    },
    [ 'value' => 0 ]
);
```

`mutate()` locks the file, discards a possibly outdated cache entry, reads the current state, executes the callback, and writes back atomically. If the callback returns `null`, the write operation is discarded. A file that is there and cannot be read (a mode that shuts PHP out) is not written, except a `.php` file, which the read ends the request on: the callback does not run, the answer is `false` and the lock is free. A file that is not there is given the default.

The manual pattern "read, modify, write" is unsafe with parallel requests: Two processes can read the same initial state, and the last writer loses the other's change.

`\Nino\Filesystem::isLocked( $appData, $path )` says whether this request holds the lock of a path, taken by `lockFile()` or `mutate()` and not let go yet. `\Nino\Filesystem::lockKey( $appData, $path )` answers the name a path is locked under, whatever spelling the caller used (`text//de_DE.php`, `/private/text/de_DE.php` and `/text/de_DE.php` are one file); both ask it.

### `Journal`

A step that writes several `.php` files and has to be all or nothing keeps a journal: a plain array that `\Nino\Journal::edit()` and `remove()` fill and `undo()` reads. It is keyed by the canonical virtual path, whatever spelling the caller used.

`edit( $appData, $journal, $path, $change, $dropEmpty, $keep )` changes one file - `$change( array $state ): ?array` answers the new content, `null` where there is nothing to change and nothing is journaled - and notes what is needed to give the file back: its bytes and mode before and after and, of a list or a map, what the change took out, what it put in, which keys it set to another value and the order the keys stood in. The request ends with `\Nino\Runtime::fail()` where the path is in the journal already (a writer composes one change of a file, and a first edit that had nothing to change is none), where `$keep` is true and the request does not hold the lock of the path, and where the change of `config.php` touches a key besides `/nino/http/routes`, `/nino/html/images` and `/nino/html/navroutes`, which are all `undo()` gives back of it. `remove( $appData, $journal, $path )` takes a file away whole, to be given back from its bytes; a link that leads nowhere is taken away as well and cannot be given back. `paths( $journal )` lists what was written, in order.

`undo( $appData, $journal )` gives back the last write first and answers the paths it could not give back. A file that holds the bytes the step wrote gets the bytes it had (a file the step made is removed). A file that another writer changed since gets only the step's own changes back: what the step took out returns where it stood, what it put in is taken out and what it set returns to its old value - each of the last two only while the key still holds what the step wrote - and what the other writer did stays. A file the step made that holds nothing else after that, or that the other writer took away, is none, and the step is given back. An entry is not given back, and the path is listed, where the lock cannot be had, where the file does not parse, holds no array or an array of another kind than the step wrote (a map where the step wrote a list) and where the write fails: the file stays as the other writer left it and the entries before it are given back all the same. A kept path whose lock the request does not hold any more - a helper wrote the path in between, or the caller unlocked before it undid - is given back by the same rules: `undo()` takes the lock for it and lets it go with the entry, and it never lets go a lock the request holds. Only a file that does not parse is caught; an error of the journal's own code comes out of `undo()`, and so does a `\Nino\Failure`.

`unwind( $appData, $journal )` gives back the same way but stops at the first entry that cannot be given back, and answers that path and every path written before it, in the order they were written: those files stay as the step wrote them, and what a step leaves behind is always a prefix of its writes. A step whose writes are ordered so that no prefix of them loses anything - the text files of a key are - loses nothing with `unwind()`, where `undo()`, which goes on with the earlier entries after a failed one, leaves any selection of them: a disk that is nearly full lets some writes through and not others.

Two ways to write, by `$keep`. With `$keep` false, `mutate()` takes the lock of the file - or reuses the one the request holds - and the write lets it go; a step that writes one file after the other, each under its own lock, is this. With `$keep` true the caller holds the lock and keeps it through the write and through `undo()`: the file is read from the disk, written beside and renamed over, and a merge of `undo()` keeps the mode the file has by then. `\Nino\Pages::remove()` writes `config.php` with `$keep` true, under the lock it holds from its first check, and everything else with `$keep` false. A step that has to decide on what several files hold and write them before anybody else can does this:

```php
$taken = \Nino\Journal::lock( $appData, $paths );   // all or none: the paths this call took, or the first path whose lock could not be had

if( is_string( $taken ) === true )
    return false;

$journal = [];
$lost = [];

try {
    $state = \Nino\Journal::read( $appData, '/text/de_DE.php' );   // what the disk holds
    // ... decide on what every file holds ...
    foreach( $changes as $path => $change )
        if( \Nino\Journal::edit( $appData, $journal, $path, $change, false, true ) === false ) {
            $lost = \Nino\Journal::undo( $appData, $journal );   // the paths that could not be given back
            break;
        }
} catch( \Throwable $e ) {
    \Nino\Journal::undo( $appData, $journal );
    throw $e;
} finally {
    \Nino\Journal::unlock( $appData, $taken );
}
```

**The lock order of the kernel** is `\Nino\Journal::order()`: `config.php` first, then every other file by its path - the text files of the languages and `global.php` - then the blacklist, then `meta.php`, each by the name it is locked under, so that two spellings of one file are one place in the order. Everything that holds more than one lock at a time takes them in this order, and `lock()` does: a request that holds one file of two waits for the other only where the request that holds that one waits for none that comes before it. `lock()` does not take a lock the request holds already and does not list it, so `unlock()` never lets go a lock its caller held before. It drops what the request had read of the files, of the fills and of the languages' texts, and `read()` drops the slot of the file before it reads, and the compiled copy of OPcache: the cache knows a file by its modification time in seconds and its size, so a file that was rewritten with as many bytes within the second is otherwise answered as it was, and OPcache looks at a file once in `opcache.revalidate_freq` seconds, so a hand edit in between is not seen.

What the journal does not do: `remove()` takes no lock, `lock()` waits for a lock as long as `lockFile()` does, a merge of a file that another writer changed keeps neither the order of its keys nor a value of a list that stands in it twice, and a changed value whose content the other writer wrote once more in another key order counts as the other writer's and stays.

**The text files** are written this way by the Text Keys tab and by `Text::put()`. A writer of the tab - `keys/create`, `keys/rename`, `keys/delete`, `keys/save` and, row by row, `keys/scanapply` - locks `global.php`, the file of every language that has one, the blacklist and `meta.php` before it decides anything (a scan, which never writes `meta.php`, does not lock it; a save that only hides a key does, and fails where that lock cannot be had), decides on what the files hold with those locks held (that a key is there, that a name is free, the shape a key has), composes one change for each file that is to change and writes the files with the locks kept, in the order the decision names. The first file that cannot be written ends the step and what was written is given back; `config.php` is never locked. A step that fails answers 500 with `keys_incomplete` where every file is as it was - the code's parameter is the path that could not be locked or written - and `keys_unrestored` where a file could not be given back: the parameter names the files, an `E_USER_WARNING` says the same and the activity log gets the line of the action with `(incomplete: <files>)`. The body of both carries `written`, the virtual paths that hold part of the step, and `unwritten`, the ones it was to write and did not; a scan also carries `created`, `ignored` and `skipped` of the rows that stand. A request that works answers what it always answered and writes the same bytes - a language file that does not hold the key is not rewritten, so a file in a form of its own stays as it is. The step gives back with `unwind()`: what a failed give-back leaves is a prefix of the writes, and the files of a key are written so that no prefix loses a text. `\Nino\Text::saveBatch()` locks `global.php` and every language file before it reads what they hold and decides each item on that: a key its entry had in a file that the file lacks is `changed`, with a stamp or without one and forced or not, and so is a key that `global.php` holds under the locks; the first text of a language is written where another language file holds the key and is `unknown key` where none does; one lock that cannot be had fails every item that was to be written. `Text::put()` that only sets texts keeps one lock at a time - a request that holds another file's lock is waited for, none is held while the next is asked for - and gives back what it wrote where a file, `meta.php` included, cannot be written: it answers `null`, and a file it cannot give back is named in a warning.

---

## Rendering: From HTML+ to HTML

The central method is:

```php
$html = \Nino\Html::renderHtml( $appData, $html );
```

The text is read once into a tree (`\Nino\Markup::parse()`, the notation of [HTML+ - the notation](#html---the-notation): text, textfills and calls, with their source and attributes) and drawn from it (`\Nino\Components::render()`), and then the callbacks under `/nino/html/render` are called, once for the page:

1. Text goes into the page as it is.
2. A textfill is looked up in the fills of the language and goes into the page as it is; a fill inside it is resolved, at most ten passes.
3. A call is drawn by the component or shortcode that has its name.
4. The callbacks under `/nino/html/render` are given the finished page.

Nothing is read twice: what a shortcode answers is finished, and a value is never read as a call. [Drawing a page](#drawing-a-page) has the two rules and the functions a shortcode draws html+ of its own with.

### HTML+ - the notation

HTML+ is HTML with three marks in it: a textfill `[[key]]`, a call `[name ...]` and the end of a call `[/name]`. `\Nino\Markup::parse()` reads a document into a tree in one pass; it knows no `$appData` and no file, keeps no state between two calls, and never throws - what the notation cannot say is text, or a note. `\Nino\Markup::write()` writes a tree back as a document. The rules below are what the reader does; `tests/fixtures/markup/cases/` holds one case for each, and most of the examples here are taken from there.

A node of the tree is one of

```php
[ 't' => 'text' ]
[ 'f' => '/project/company/general/name' ]
[ 'n' => 'button', 's' => '/template/page-home/hero/button', 'a' => [ 'size' => 's', 'wide' => true ], 'c' => null, 'o' => 0 ]
```

`f` is a textfill without its brackets, `s` the source of a call (`''` for none), `a` its attributes, `c` its children - `null` for a leaf, a list (`[]` if there is nothing in it) for a container - and `o` the byte offset of its opening mark. Text that follows text is one node, and a node of empty text does not exist.

**Text.** Whatever is no mark is text and goes into the page as it is. That holds for a comment, a `<script>` and a `<style>` too: the marks inside them are read like any other, so `.c[href]{}` in a stylesheet and `list[i]` in a script hold the calls `[href]` and `[i]`: write `\[` where a bracket is meant as a bracket. A document with no `[` is one text node.

**Textfill.** `[[`, a key and `]]`: `[[/project/company/general/name]]`, `[[.id]]`, `[[title]]`, `[[imageAlt]]`, `[[content:header-logo]]`. The characters of a key are the letters, the digits and `_ . / : -`; anything else between double brackets (`[[a|b]]`, `[[ x ]]`, `[[]]`) is text. One textfill may stand inside the key, as it is written: `[[/_nino/webpage[[/nino/http/response/uri]]/title]]` is one node. Its value is looked up when the node is drawn (see [Textfills](#textfills)); the parser only says where it stands.

**Call.** `[name word word ...]`. The name is lower case letters, digits and hyphens, starting with a letter: `[button]`, `[section-col]`; `[1a]`, `[A]`, `[a_b]` and `[a.b]` are text. Words are separated by blanks - a space or a tab - and a word is one of three things:

- **The source**, the first word that is kept, if it begins with `~`, `/` or `.`: `~title`, `/template/page-home/hero/title`, `/templates/html-header`, `.field`. Behind the first character stand letters, digits and `_ . / : ~ -`, the characters of a query and an anchor `? # & = % +`, and textfills, which a mark takes whole - `[template /templates/page-x.[[/nino/http/response/locale]]]` is one call, the `]]` of the fill is not the end of the mark. A source has at least two characters, so a `/` that stands by itself is none - `[name /]` is a leaf and `[name / word]` is text, for every name - and the parser counts no segments: what a source means is the business of whoever draws the call, and a call that has nothing of that name draws nothing.
- **An attribute**, `name="value"`.
- **A switch**, an attribute name by itself: `[button wide]` has the attribute `wide`, and its value is `true`. What `wide="no"` or `wide="0"` mean is for the component that reads them.

A word that looks like a source and stands behind a word that is kept is a switch of that name, in its place: `[a x="1" ~t .f /g y]` has the attribute `x` and the switches `~t`, `.f`, `/g` and `y`. So the source stands first: in `[title text="x" /template/page-home/hero/title]` there is none.

**A word of a call** - the name of an attribute, or a switch - is `[A-Za-z][A-Za-z0-9_-]*`, the form of the name of a field: `bC="x"`, `d9`, `e-f="y"` and `g_h` are words, `9x` and `2026-12-24` are none, and a mark that holds a word that is none is text - `[example 2026-12-24 time="19:30"]` is text on the page, whatever `example` is. A bare word - the field of an element as the first word of a call in a cell, `[text summary]`, `[text long_name]` - is a switch, and a shortcode is handed it as the entry `0` of its arguments, as it is handed a source. The register takes fewer names for the attributes of a schema, see [The Register of Components](#the-register-of-components).

**Value.** Between double quotes, in one line. It ends at the next `"` that no `\` masks: `\"` is `"` and `\\` is `\`, any other `\` stays what it is, and so do `[`, `]`, `'`, a tab and a textfill - `[a v="x\"y\\z\qw [k] ]] '1' [[/x/y]]"` is one call and one value. An empty value is a value (`alt=""`). A value that is never closed makes the mark text, and the mark behind it is read: `[a v="x] [b]` is text and then the call `[b]`.

A value with no quotes - `size=50`, `size='50'`, `w=` - is dropped: the call stays and the attribute is not there, with the note `attribute`. An attribute named twice counts as the last one, in the place of the first, with the same note, and a value with no quotes never replaces one with quotes.

**Leaf and container.** `[name /]` is a leaf: a `/` behind a blank and nothing but blanks after it. The `/` has to follow a blank, so `[a/]` and `[a x/]` are text, and a `/` that ends a word is part of it (`[a /x/]x[/a]` has the source `/x/`). A container has an end, `[/name]` - the name and nothing else, a blank before the `]` allowed; `[/a x]` is text. Which names are containers, which leaves is told by whoever registered them (`true` or `false`, see [Drawing a page](#drawing-a-page)); where nobody said, a name is a container exactly if its end stands somewhere in the same document - an end that a `\` masks does not count - and a leaf otherwise. `[name ... /]` is a leaf whatever the name is, which is how a document that writes both forms of a name writes the leaf: `[image ... /]` beside `[image]...[/image]`.

An end closes the next open call of its name, and the open calls between them are closed with it, each with the note `unclosed`; calls of one name nest, so `[box]a[box]b[/box]c[/box]` is two boxes, one in the other. An end that has no open call of its name - or whose name is a leaf - is skipped with the note `stray-end`, and what is still open when the document ends is closed, `unclosed`. At most 16 containers are open at once (`\Nino\Markup::MAX_DEPTH`): the 17th stays a leaf, what it would have held stands behind it, its end is skipped, and the note is `depth`.

**`\[`.** A `\` in front of a mark makes the mark text, whole, and the `\` is gone: `\[name]`, `\[[/a/b]]`, `\[/end]` and `\[button x="[y]"]` are the text `[name]`, `[[/a/b]]`, `[/end]` and `[button x="[y]"]`. In front of anything else a `\` stays, and there is no `\` for a `\`: `a\\[b]` is `a\` and the text `[b]`.

**A mark stands in one line.** A line break is no blank: a mark that has one, between its words or in a value, is text whatever stands in it, and so is what it would have held. A `\` in front of a line break masks nothing.

**What stays text.** A mark with a name that is none, a word that is none, a value that is never closed, a line break inside it, an end with a word in it, and brackets that make no mark: `1 [ 2 ] [] [x [[ ]] [/ ] [/1] [a=b]`. A call with more than 64 words (`\Nino\Markup::MAX_WORDS`; the source, the attributes and the switches together) is text too, and has no note.

**Notes.** `parse()` answers the tree and, beside it, what it noticed, in the order of the offsets: `[ 'code' => 'unclosed', 'name' => 'button', 'offset' => 123 ]`. The codes are `unclosed`, `stray-end`, `depth` and `attribute` for what is said above, and `pattern` and `limit` for a document that was not read. A document is drawn whole whatever the notes say; they are for a tool that tells an author what is wrong. The log hears only of the last two, once in a request.

**The four limits.** A read costs time in the size of the document and memory in the number of its marks, so a document that would cost too much is not read at all:

| Limit | Constant | A document that goes over it |
| --- | --- | --- |
| 50 000 `[` | `MAX_MARKS` | is one text node, with the note `limit` at the offset `0` |
| 200 000 words in its calls together | `MAX_WORDS_READ` | the same |
| 64 words in one call | `MAX_WORDS` | that mark is text, no note |
| 1000 notes | `MAX_NOTES` | the first 1000 are kept; the last note is `limit`, at the offset of the first that was not kept |

A document that PCRE gives up on is one text node with the note `pattern`. Where a document is not read, `\Nino\Html` says so once in a request - a source of so many bytes "is not read for its calls" - as an `E_USER_WARNING`, and the page shows the document as the text it is.

`\Nino\Markup::write( $nodes, $containers )` is the other way: a tree as a document in the one form the notation has - `[name source attr="value" switch]content[/name]`, the source first, a `\` and a `"` in a value masked, no blank that no text holds, `o` not written - and a `\` in front of each place in a text that would be read as a mark. It leaves out what the notation cannot say (a name that is none, an attribute that is none, a value with a line break) and throws nothing. For a tree that `parse()` gave, reading what is written gives the tree again, save `o`, except for two forms that the class docblock names. A leaf is written `[name ... /]` where the same name is a container anywhere in the tree or in `$containers`.

`\Nino\Markup::layout( $nodes, $depth )` sets out a tree that is new - a block a tool made - as a person writes a template: each call on a line of its own, a tab for each level, the end of a container at the level of its start; `$depth` is how many tabs the first level stands behind. The blank texts between the calls of a level are replaced by a line break and the tabs, and the first call of `$nodes` has no line break before it, as what stands before it in the document is the document's. A level that holds anything but calls and blank text - words, a textfill, html - stays as it is, with what it holds. `write()` of the result is the template as written by hand, and `parse()` of that is the tree again but for the blank texts. A tree that was read from a file is not given to it: what is not given stays byte for byte as it was.

```php
$block = \Nino\Markup::layout( \Nino\Markup::parse( '[section-wrap][section-row][section-col][/section-col][/section-row][/section-wrap]', $containers, $notes ), 0 );
// write( $block ) is "[section-wrap]\n\t[section-row]\n\t\t[section-col][/section-col]\n\t[/section-row]\n[/section-wrap]"
```

### Textfills

Textfills are placeholders with double square brackets:

```html
<title>[[/_nino/webpage[[/nino/http/response/uri]]/title]]</title>
<p>[[/template/page-contact/hero/subtitle]]</p>
```

A key that nobody has a text for - an empty text is none - stays written as `[[key]]`, and what a key holds goes into the page as it is and is never read for calls. A key with no slash in front is a token of the loop the textfill stands in or a field of its element (see [Elements in Templates](#elements-in-templates)), and stays written where there is none.

Nino combines:

1. global values from `/text/global.php`,
2. values of the current locale from `/text/<locale>.php` - and, for every key the language has no text for, the text of another language (below),
3. runtime values added with `Html::addFills()`.

**A language that has no text.** A key whose value in the current language is missing or empty - empty is what `\Nino\Text::isEmpty()` says, the rule of the Text panel: no text, white space, an empty paragraph, a break or an entity of white space; a shortcode, a fill, a zero and a zero-width space are text, and an empty text of another language is never taken - takes the value of the first language of a chain that has a non-empty one: the native locale (where the site serves it), then the other available locales in the order `config.php` lists them, then the other languages that have a text file (`\Nino\Locales::getTextLocales()`: a file on disk of a language that is switched off, so that a site whose only language has no texts of a feature yet still shows the ones another file has). The language's own non-empty text always wins, `global.php` is as it was, the runtime values win over everything - a fill added with `Html::addFills()` for the language or for `'*'` is never replaced by another language's text - and `'*'` has no chain. One key never falls back, `/project/website/html/lang`: a French page with the German tag is worse than none.

`\Nino\Html::fillOrigin( $appData, $key )` answers which language a key's text was taken from - `'de_DE'` - and `null` where it is the current language's own, where a runtime value stands for it and where no language has one. It is what a block that shows a text reads to say in which language it is: the components write a `lang` attribute (below). The file layer - global, the chain, the language's own file - is made once per request and language and kept in `./nino/html/filecache`; a write under `/text/` through `\Nino\Filesystem` drops it, and with it the list `getTextLocales()` keeps in `./nino/locales/text`, so a text saved in a request is the next fill of that request. A write that goes to disk behind the filesystem - the restore of a backup - drops both itself.

`\Nino\Html::getFills( $appData, $locale )` answers the whole table of a language - the file layer, the fills added at runtime for the language, and last those added for `*` - and the table is made once for a request and a language and kept in `./nino/html/filecache`, beside the file layer: a loop that reads a key of the site in every round asks for the table in every round, and building it takes as long as it is long (about 20 µs for 300 fills, 75 µs for 5 000 and 360 µs for 20 000, in every round). `addFills()` drops the table of the language it adds to, or of every language where it adds to `*`; `removeFill()` does the same; a write under `/text/` through `\Nino\Filesystem` and the restore of a backup drop the whole cache. The current language is only the key of the table that is asked for, so a switch of it needs nothing dropped. A fill that is put into `$appData['./nino/html/fills']` by hand, behind `addFills()`, is not seen by a table that was kept: use `addFills()` and `removeFill()`.

`\Nino\Locales` has three helpers for this: `getTextLocales( $appData )`, every language that has a file `/text/<locale>.php` - the available ones first, in `config.php`'s order, then the others by their code; `getVisitorLocale( $appData )`, the language the site shows the visitor of this browser (the one they picked where it is available, else the project's default), which in a workbench request is not `getCurrentLocale()` - that one is the interface language there; and `languageTag( $locale )`, the BCP 47 tag of a locale id, `de_DE` is `de-DE`, the value of a `lang` attribute.

**The favicon set.** Two runtime fills read the set the Favicon tab of the Images panel writes (see [The Favicon Set](_admin.md#the-favicon-set-a-tab-of-images)). `[[/nino/favicon/stamp]]` is the newest modification time, in seconds, of `favicon.ico`, `apple-touch-icon.png`, `site.webmanifest` and `favicon.svg` below `public/favicon/` - `0` for a site without them - and is meant to be appended to an icon's address as a query (`[[/nino/public]]/favicon/favicon.ico?v=[[/nino/favicon/stamp]]`), so that a browser fetches the icon again once the set was written. `[[/nino/favicon/svg]]` is the `<link rel="icon" type="image/svg+xml">` of `favicon.svg`, its address stamped, while that file exists and the empty string while it does not, so that a template writes it right behind another link (`...sizes="any">[[/nino/favicon/svg]]`) and a site without a vector icon draws no link and no empty line. The fragment, which starts with its own line break, is the property `\Nino\Images::$faviconSvgHtml`, a project replaces it as it replaces `\Nino\Modules\Navigation::$html`. The base unit's `html-header.tpl` uses both; a template of a project that was installed earlier is its own and adds them by hand. The two are answered by `\Nino\Images::faviconStamp()` and `faviconSvgLink()`; `\Nino\Images::square()` (with `transparent()`, the empty canvas it and the tab draw on) is the decoder the tab makes its pictures with - the picture upright and set whole on a transparent square - and the kernel's only public way to a picture that is neither cut nor stored.

**The tag of a page.** `[[/nino/html/lang]]` is a runtime fill worked out for the language a page is rendered in: the value of `/project/website/html/lang` where the language has one of its own, else the language's tag. The templates the kernel ships - the base unit's `html-header.tpl`, the Form module's `mail-header.tpl` - write it into `<html lang>`; a project's own templates keep the key they have, which a language added in the Language panel presets with its language subtag (`fr` for `fr_FR`). The workbench's shell has a tag of its own, `[[/_admin/lang]]`: the language its words are in, which is English where the workbench has no words of the interface language.

Fills can contain other fills. Nino therefore repeats the replacement until the entire string no longer changes, but at most ten passes. This allows controlled nesting without a cyclic fill blocking the runtime indefinitely.

Runtime values can be specifically added:

```php
\Nino\Html::addFills( $appData, [
    '/project/catalog/list/count' => 42,
], '*' );
```

The third parameter denotes the language scope. `'*'` stands for language-independent values.

#### The key grammar

Every text key a project or a unit carries has four segments, `/<namespace>/<category>/<part>/<name>`, each of them lower-case words joined by hyphens - `[a-z0-9]+(-[a-z0-9]+)*`. The words are English and spelled out. A key never says which language it is in, or whether it is global or per language, and a name is never a number: a list puts its index in the part (`item-1`).

The first segment is the namespace: `template` for the words of a template (`/template/page-team/item-1/title`, or `/template/common/form/submit` for words several templates read), `project` for the project's own facts, settings and content (`/project/company/contact/email`), `feature` for the function of a catalogue feature (`/feature/lightbox/controls/close`) and `module` for that of a kernel module (`/module/form/info/required`). What each holds and which category it takes is the table in [AGENTS.md](../AGENTS.md#text-keys); `\Nino\Text::isGrammarKey()` is the rule.

Who a word belongs to is decided in this order, and the first yes wins:

1. A fact, a setting or content of the project that belongs to no template - the company, the website, the mailbox, the look of the mails, the texts of the project's own modules: `/project/<category>/...`.
2. A word several templates read and no function ties down - field labels, button words, the label in front of a phone number: `/template/common/<part>/<name>`. That includes a word that code puts into any template that has fitting markup, such as the contact form's field labels, which `\Nino\Form::DEFAULT_FORM` brings into every template showing the form.
3. A word that belongs to a function of a module or a feature - its code outputs it, sets it at runtime, selects it from a fixed set, or the function ships it for markup any project template writes: `/module/<directory>/...` or `/feature/<key>/...`. A project template reading it as well, or a project replacing the template, changes nothing about that.
4. Otherwise the word belongs to the one template that reads it, in the category of its file name: `/template/<file name without .tpl>/...`. That holds for the templates a unit ships as well.

The rule applies when a key is created. Nothing moves a key later: if a second template reads a word of another category, the word stays where it is. The scan in the Text Keys tab names such a case; whoever wants the word shared creates it under `common` and changes the places that read it.

The part is the block a word stands in: `intro`, `hero`, `item-<n>`, `form`, `navigation`, `action`, `summary`, `outro`, `label` - or a word naming the block (`welcome`, `pager`, `banner`). The name is the thing itself, preferably `title`, `text`, `button` or `label`. A list with one word per entry puts the identifier in the name (`/feature/modeswitch/mode/dark`), one with several words per entry puts it in the part (`item-1`, `category-necessary`).

A label in front of a fact and the fact are two things. `/template/common/label/phone` is the word "Phone"; the number is `/project/company/contact/phone`, which every template reads from there and from nowhere else.

The category of a template is its file name without `.tpl`: `page-home.tpl` carries `/template/page-home/...`, `html-footer.tpl` carries `/template/html-footer/...`, nothing is cut off or derived. A name that is not a word of a key - a dot, an upper-case letter, an underscore, a slash - gives the template no category: it carries no keys of its own, and may read every other one (`page-home.de_DE.tpl`, `.specimen.tpl`). Only files directly below `templates/` have one. `\Nino\Modules\Template::category()` answers it for a file name or for a template as a shortcode or a route body names it (`/templates/page-home`), and is the one place the rule is written.

A key may be put together at runtime in exactly these shapes, and no other: `[[/_nino/webpage[[/nino/http/response/uri]]/<name>]]` and `[[/_nino/locale/[[locale]]/name]]` in a template, and a four-segment key in which one placeholder is a whole name or the identifier of a list's part (`/feature/posts/navigation/` + `prev`, `/feature/consent/category-` + `necessary` + `/name`). Nothing scans the words that can come out of it, so whoever composes a key checks the rendered words in their own smoke test.

Three things are no text key. The kernel's runtime fills live under `/nino/` and are never in a text file (`[[/nino/dir]]`, `[[/nino/public]]`, `[[/nino/date/year]]`, `[[/nino/favicon/stamp]]`, `[[/nino/http/response/uri]]`, ...; `\Nino\Html::runtimeFillKeys()` names them). A local placeholder has no leading slash (`[[name]]` in an element loop or a mail template, `[[.rel]]`). Configuration such as `/nino/jstext/keys` or `/project/catalog` in `config.php` is another store, even where it looks the same.

Two forms are the system's, not the project's: `/_nino/webpage<uri>/<name|title|description|uri>`, the details of a page after its Element-URI (which may hold slashes and dots), and `/_nino/locale/<code>/name`, the name of a language. The setup wizard and the Routes panel write the first - for the pages that features route at runtime, in the Routes panel's section "Routes of features and modules" - and the setup wizard and the Language panel write the second: each gives a language it adds to the project its name in its own tongue (`\Nino\Locales::ENDONYMS`: `Deutsch`, `English (US)`, `Français`), or the code where that table has none, and leaves a name that is there. No unit delivers it, since the text of a unit reaches every project whether it has the language or not. `/_admin/...` are the workbench's own words and stay as they are.

The server holds people to the grammar where they make keys: the Text Keys tab creates and renames only keys that follow it (`\Nino\Text::isGrammarKey()`), and refuses to rename a key under `/_nino/` or `/_admin/`. Keys a project already has are left alone and stay editable. `tests/keys-smoke.php` holds everything Nino ships to it and checks that every key a shipped template reads exists.

### Shortcodes

Shortcodes integrate behavior and structured content into templates:

```html
[template /templates/header]

[element /team/ada]
    <article>
        <h2>[[name]]</h2>
        <p>[[description]]</p>
    </article>
[/element]
```

A shortcode can have positional and named arguments as well as enclosed content:

```text
[example first limit="3"]Content[/example]
```

The handler receives `first` as `$args[0]`, `3` as `$args['limit']`, and the content as `$args['content']`. It is registered with:

```php
\Nino\Html::addShortcode( $appData, 'example', 'Project\\Example::shortcode' );
```

What the handler answers is finished: nobody reads it again, so a `[` in it is a `[`. A shortcode that has html+ of its own to draw - a template it includes, the content between its tags - draws it with `\Nino\Html::renderSource( $appData, $content, \Nino\Html::context( $appData ) )`; what the handler is handed, what the context says and the rest of the drawing are in [Drawing a page](#drawing-a-page). A name nobody registered draws nothing, and nor does what stands between its tags; the log says so once.

The fourth argument of `addShortcode()` says whether the name has an end: `true` for a container, which needs its `[/name]`, `false` for a leaf, which never has one, and `null` - the default - for a name that is both, a container exactly in the documents where its end stands (`[image]` is a leaf in a page and a container in the head of it). A document that writes both forms of a name writes the leaf `[name ... /]`; `Feature::shortcode()` takes the argument too. A value of an attribute stands between double quotes, and a `"` or a `\` in it is written `\"` and `\\`; a `[` that is no call is written `\[`.

A name is a component or a shortcode. Where the register has a component of the name, the register draws it and the shortcode is never asked: a shortcode that is registered under such a name is a warning in the log, which names the name, the owner of the component and the class of the shortcode. The other order says the same - a component that is registered under the name of a shortcode (`\Nino\Components::addComponent()`, or the folders of a feature) is one warning with both registrants, once for the name in a request - and the component is what is drawn from then on. The kernel itself has no name that is both.

What a template calls can be read without running it: `\Nino\Html::shortcodeCalls( $appData, $html )` answers the calls of the registered shortcodes in a piece of html+, in the order they stand - `[ 'name' => 'example', 'args' => [ 'first', 'limit' => '3', 'content' => 'Content' ] ]` for `[example first limit="3"]Content[/example]` - found by reading it the way a page is read, so that a scan sees what the page will run. The calls between the tags of a call follow the one that holds them, and a name nobody registered is no call. `shortcodeParts()` cuts a piece of html+ into its top-level calls and the text between them; the text of a part is `\Nino\Markup::write()` of its nodes, which is the source where that is in the form the notation writes. A third argument, a list of names (`[]` by default), names calls whose content is not looked into: the call itself is found and what stands between its tags is not, which is how `Components::sources()` passes the stacks of the cell `none`.

A shortcode whose output depends on the clock tells the page cache how long the page it is on stays true, with `\Nino\Modules\Cache::limit()` (see [the page cache and the clock](#the-page-cache-and-the-clock)).

A shortcode that says what it takes - a source for its value, attributes with a type and a default, the markup it is drawn as - is a **component**, so that a tool can offer it and a template can still be written by hand. It is registered in the register of the kernel and not with `addShortcode()`: see [The Register of Components](#the-register-of-components). A name that is a component is drawn by the register and a shortcode of the same name is never asked; `addShortcode()` says so in the log where the component is there first.

### Drawing a page

A page is read once and drawn from the tree, and two rules hold wherever something is drawn:

1. **What a shortcode answers is finished.** Nobody reads it for calls or fills: a `[` in it is a `[`, and a `[csrf]` in it is the text `[csrf]`.
2. **A value is never read as a call.** The text of a fill, the text of a key, the value of a field of an element and the value of an attribute go into the page as they are - or, where a component writes them, escaped - and none is looked at for calls afterwards. A fill's text may hold markup, because the fills are the site's own words and the project's to write html into, and a fill inside a fill is resolved, at most ten passes; that is all it is.

So a `[` in a value is no danger to the page, and the components keep writing every `[` of a value they resolve as `&#91;` all the same. A shortcode that fills values into a template and then draws that template reads what it put in, so it writes every `[` of such a value as `&#91;`, which is what keeps it text (`\Nino\Feature::classes()` does; `\Nino\Components::escape()` escapes for html and leaves a `[` as it is, since what a renderer of the register returns is finished and nobody reads it).

**`renderSource()`.** A shortcode that has html+ of its own to draw - the file a template includes, the content of a loop, the lines of a menu - draws it itself and answers the result:

```php
public static function doShortcode( array &$appData, array $args ): string {

	// The template of the shortcode is html+, read once and drawn where the call stands
	$source = \Nino\Feature::template( $appData, self::TEMPLATES, 'banner' );

	return \Nino\Html::renderSource( $appData, $source, \Nino\Html::context( $appData ) );
}
```

With `features/Meetups/templates/banner.tpl` holding `<div class="banner">[[/project/company/general/name]] [csrf]</div>`, `[banner]` answers `<div class="banner">ACME <input type="hidden" name="_csrf" value="..."></div>`: the fill and the `[csrf]` of the template are drawn, because the shortcode drew the template, and a `[csrf]` that the answer would carry from a value is not.

`\Nino\Html::renderSource( $appData, $source, $context = [], $keep = true )` reads `$source` into a tree - once for a request and a text, kept under its sha1; at most 256 trees (`\Nino\Html::MAX_TREES`) - and draws it with `$context`. `$keep = false` is for a text that is made for one drawing and read by nobody twice, the cell of one element of a loop: its tree is not kept, so that a loop of a thousand elements does not keep a thousand trees. An empty source is `''`. Sources that stand inside one another - a template that includes the next - may be 20 deep, the page itself being the first; the next draws nothing and says so once in a request (`E_USER_WARNING`), which is what stops a template that includes itself. `renderHtml()` is `renderSource()` and then the callbacks under `/nino/html/render`, once for the page, whatever it holds.

**`context()`.** `\Nino\Html::context( $appData )` is the place the call that is being drawn stands in, and what a shortcode hands to `renderSource()` so that what it draws is drawn in the same place. Outside a call it is the default. It is an array of the keys `\Nino\Components::render()` takes - the seven below, and `trace` and `path` for [a preview](#a-draft-for-a-preview):

| Key | Holds |
| --- | --- |
| `template` | the name of the template whose words `~name` reads - `/template/<template>/<scope>/<name>`. `[template]` sets it to the category of the file it draws (`page-home` for `/templates/page-home`, `''` for a file that has none, see `\Nino\Modules\Template::category()`); a page that stands in no template has `''`, and `~name` then draws nothing and says so once |
| `scope` | the value of the nearest attribute of the type `id` above the call (`id="hero"`), `''` where there is none |
| `place` | `page` at the top of a document, else the name of the component the call stands in |
| `root` | the name of the outermost component the call stands in - `footer-wrap` for a menu in a column of a row of the foot, where the `place` is `section-col` - and `''` for a call on the page itself. The children of a call get the `root` of its context, or the name of the call where that is `''`; a context a caller hands in without a `root` has `''`. The kernel reads it nowhere: it is for a renderer that draws itself by the part of the page it is in |
| `element` | the element of a loop, `[ 'uri' => ..., 'id' => ..., 'element' => ..., 'model' => ... ]` - what a `.field` source reads - or `null`. `[element]` and each round of `[elements]` set it - the type and the number of the round, or the uri of the element and `0` - beside the fields as `fills`, so that `[section-title .title]` reads the title of the element; `[elementvalues]` sets none |
| `fills` | `[ '[[token]]' => text ]` for the tokens of the loops the call stands in, the innermost winning: a textfill with no slash reads them first, and the call of a shortcode has them put into its arguments |
| `depth` | how deep the nodes stand; a tree deeper than `\Nino\Markup::MAX_DEPTH` draws nothing |

**`tree()` and `putFills()`.** `\Nino\Html::tree( $appData, $source, $keep = true )` answers the nodes of a source as `renderSource()` reads them - with the same names, kept in the same place - for a shortcode that has to look at them before it draws, and draws the nodes with `\Nino\Components::render( $appData, $nodes, \Nino\Html::context( $appData ) )`. The content a call was just handed is answered from the nodes it was made of, so a callback that asks for the tree of its `content` does not read it again. `\Nino\Html::putFills( $appData, $text, $context )` puts the textfills of a text in the way the arguments of a call have them put in: `[[/key]]` is the text of the key in the language of the page, resolved, `[[token]]` is a token of `$context['fills']`, one fill inside the key is put in first, and a key nobody has a text for stays written. What is put in is read by nobody.

**A picture, and a menu, as data.** A shortcode or a component that draws a picture or a menu in a markup of its own asks for the values and writes them, and needs no module for it:

- `\Nino\Images::picture( array &$appData, string $reference, ?array $element ): ?array` finds a picture. `$reference` is the uri of an image slot or, in a loop, the name of an image field of the element (`$element` is the `element` of the context, `null` outside a loop; a name that is a field of the element is the field, anything else is a slot). It answers `[ 'url', 'width', 'height', 'alt' ]` - the file as `getUrl()` writes it, the size of the slot or of the box of the field (the size of the file for a field that fits), the alt text stored with the picture for the language of the page, `''` where there is none - or `null` where the slot has no file, the field holds none or the name is nothing. A reference that is one of `\Nino\Images::PLACEHOLDERS` (`/nino/placeholder/landscape`, `/nino/placeholder/mark`) is a picture of the kernel and no slot: the `url` is a `data:` address of a vector picture, with its size and no alt text, whatever slots the project has. The values are raw and the caller escapes what it writes. A stored file name that is empty, absolute or climbs out of the directory with `..` names no picture, and a slot is looked up by its name, never as a path.
- `\Nino\Images::cleanSvg( string $svg ): ?string` rebuilds a vector picture from its shapes and answers the new svg, or `null` for bytes that are no plain vector picture. The svg is parsed and only what the lists of the class name is copied: shapes (`path`, `circle`, `ellipse`, `rect`, `line`, `polyline`, `polygon`), groups, definitions, gradients with their stops and clip paths, each with the plain attributes of a drawing, a value only where it holds nothing but the characters of a number, a colour, a path or a transform, and `url()` only to an id of the same picture. A script, a style, a foreign object, an embedded picture, a link, an event attribute and every prefixed attribute are never part of the copy. A document type, an entity declaration, a root that is no svg of the svg namespace, bytes that are no UTF-8, more than `\Nino\Images::MAX_SVG_BYTES` (256 KiB), more than 2000 elements, nesting deeper than 24 and a picture without a shape are refused. The text of a `<text>` is no shape and falls away. What is stored is always the rebuilt picture, never the upload: the Favicon tab of the Images panel is its first caller.
- `[imagevalues /logo]...[/imagevalues]` draws what stands between its tags with the values of that picture as the tokens of the context - `[[url]]` (the absolute address of the file, the one a meta tag or a mail asks for, with the directory the project is served from once), `[[src]]` (the path, with the directory in front of it), `[[width]]`, `[[height]]` and `[[alt]]` - and nothing where there is no picture, so that no empty tag is left behind. Each value is escaped for text and for an attribute, and none is read as a call, a fill or the end of an attribute; `[imagevalues]` inside `[imagevalues]` is drawn with the tokens of the inner picture winning. It is a container, and it is what `html-header.tpl` and `mail-header.tpl` write for the address of the logo. A call that has a mark on the top level of its content is two calls in one: `[imagevalues /logo]<img src="[[src]]" alt="[[alt]]" width="[[width]]" height="[[height]]">[else][[/project/company/general/name]][/imagevalues]` draws the picture where there is one, and the name of the company where there is none. What stands before `[else]` is drawn for a picture, what stands after it for none - as html+ of the page, with the context of the call and without the tokens of a picture, so `[[src]]` there stays written. The mark is no part of html: it divides the text of the content, so it is written between the elements and not inside one - `<p>A[else]B</p>` draws `<p>A` for a picture and `B</p>` for none. The mark is the first call named `else` on the top level of the content that has no source, no attribute and no end of its own; it divides this call and no other (an inner `[imagevalues]` has its own), and what stands in a value - the alt text of a picture, a fill, an attribute of a call - is never a mark. A page that writes `[/else]` anywhere reads each of its `[else]` as a container, which is no mark. Outside `[imagevalues]` `[else]` is a name nobody registered and draws nothing, as any such name does. A light logo, a dark one and else the name is one line, the second picture written once for each way it can be the only one: `[imagevalues /logo]<img class="light" src="[[src]]">[imagevalues /logo/dark]<img class="dark" src="[[src]]">[/imagevalues][else][imagevalues /logo/dark]<img class="dark" src="[[src]]">[else][[/project/company/general/name]][/imagevalues][/imagevalues]` - both pictures, the light one, the dark one, or the name.
- `[link /contact class="button"]Contact[/link]` is an anchor to a page of the site: `<a href="/contact" aria-current="page" class="button">Contact</a>`, with `aria-current="page"` where the address is the page of the request and on no other link. The source is a path of the site, a slash and the characters an address has (`A-Z a-z 0-9 . _ ~ ! $ & ' ( ) * + , ; = : @ % / ? #`, and not `..` as a segment; a source of a call holds the letters, digits and `. _ ~ : / ? # & = % + -`, a text more), and the directory the project is served from is put in front of it - nothing else is. The start page is `[link]...[/link]`, a link with no target, which may have attributes (`[link class="brand"]`); a bare first word (`[link contact]`, a path without its slash) is a target that is none and never the start page - the words stand without a link and the log says so; `[link /]` is a leaf of the notation, as `[br /]` is, so it draws nothing and the log says so. A `?query` and a `#anchor` stand behind the path (`[link /contact#form]`, `[link /search?q=x]`) and are written behind the address, escaped; such a link is never the page that is shown, so the numbers of a pager (`/list?page=2`) are not all current, as the lines of `[navigation]` with those addresses are not. The source that is the key of a text is that text: `[link /_nino/webpage/contact/uri]` is `/kontakt` in German and `/contact` in English where the two texts say so; `[[...]]` cannot start a source (`[link [[/key]]]` is no call, `[link /[[/key]]]` writes a second slash). A key nobody has a text for is the path it is written as. The page that is shown is decided by `\Nino\Http::isShown( $appData, $path )` - the rule `[navigation]` marks its entry by, so a trailing slash, a capital or a query makes the address another page for both - and it is the page itself and never a page above or below it. A target that is no path of the site - what `\Nino\Http::isSitePath()` refuses (a second slash or a backslash at the start, a colon before the next slash, a blank, a control character), and a character that needs more than `&` and `'` escaped, a segment of one or two dots, more than `\Nino\Html::MAX_LINK_BYTES` bytes - draws no link: the words stand where the link would be, as html+, and the log says so once for a request; a link with no words draws nothing and says so. An address beyond the site is a `<a>` the template writes by hand. The attributes are `class`, `id`, `title`, `rel`, `target` (`_blank`, `_self`, `_parent` or `_top`), `aria-label` and `hreflang`, in that order and each escaped as every value is; `target="_blank"` puts `noopener` in `rel` where `rel` does not name it, and any other word - `href`, an event, `style`, `aria-current`, `download` - is not read. The words between the tags are html+ drawn as the content of `[imagevalues]` is, a `[link]` inside a `[link]` draws its words and no second anchor (another call that writes an `<a>` inside one, a `[navigation]`, is not stopped: write no menu inside a link), and a link round a picture that is not there draws nothing. The call is the template author's, as `[template]` is: a text of the site, the field of an element and a block are no place for it (a bracket in a saved text is an entity, a text and a field are put into a page and read by nobody, and the register finds a `[link]` in a block as a call it has no schema for), and where html is cleaned - a field that keeps tags, the call of `html` - an anchor keeps its `href` and nothing else.
- `\Nino\Modules\Navigation::entries( array &$appData, string $nav ): array` is the menu `[navigation nav="..."]` draws, as a list of `[ 'href', 'title', 'current' ]` in menu order: the address as a link takes it, with the directory the project is served from in front of a path, the title as the editor typed it, and whether it is the page that is shown. A line a callback of `/nino/navigation/lines` left with no address is an entry with `href` `''`. The values are raw, not escaped - the caller escapes them - and `[navigation]` draws its generated entries from this list. The lines written between the tags are the template's own and are no part of it.
- `\Nino\Modules\Localepicker::entries( array &$appData ): array` is the same for the languages `[localepicker]` offers, in the order the site lists them: `[ 'locale' => 'de_DE', 'lang' => 'de-DE', 'name' => 'Deutsch', 'href' => '?/_nino/localepicker/current=de_DE', 'current' => false ]`. The name is the text of `/_nino/locale/<locale>/name`, decoded and not escaped (the code where the site has none); the switch itself is the module's, which answers the query of `href`.

**What a callback is handed.** The callbacks under `/nino/html/shortcode/<name>` are `( array &$appData, array $args ): string`; a second registration under a name is handed the answer of the first as its arguments. They are called with the arguments of the call made ready:

- the source is `$args[0]` and each switch is the next entry, in the order they stand, so `[example first limit="3"]` has `$args[0]` as `first`; a call with no source starts its switches at `0`;
- `name="value"` is `$args['name']`; the last of a name counts;
- the fills in the source and in a value are put in first, as the page had them before the calls: `[[/key]]` as the text of the key, `[[token]]` as the token of the loop the call stands in, a key nobody has a text for as it was written. What is put in is a part of the argument and nobody reads it;
- `$args['content']` is, for a container with something in it, `\Nino\Markup::write()` of its children: the text they were written in where that was in the one form the notation has (double quotes, single spaces, the source first), and that form where it was not. Its textfills are still there as `[[key]]`, for whoever draws the content; a container with nothing in it has no `content`. An **attribute** named `content` is a value like any other and is not the content - it is not passed at all, and `[html content="..."]` draws nothing;
- what comes back is the answer: a string, and `''` for anything else. It is not read.

A name nobody registered - no component, no shortcode - draws nothing, nor what stands between its tags, and the log says so once an hour for the name (`E_USER_NOTICE`, kept by a counter of its own in `data/component-notices.php`, and at most twenty things a request), not at every request of every page. That is what a shortcode of a feature that is switched off does.

**`addShortcode( $appData, $name, $callback, ?bool $container = null )`** tells the reader whether the name has an end: `true` a container, `false` a leaf, and `null` - the default - a container exactly where its end stands in the document, which is what a name that is written both ways needs (see [Shortcodes](#shortcodes)). Registering a name drops the trees the request has kept, since which names are leaves and which containers is part of how a text is read.

**Trees kept between requests.** The tree of a template file is kept in a php file of its own, `private/data/cache/trees/<sha1 of the path>.php`. `\Nino\Html::fileTree( $appData, '/templates/page-home.tpl' )` answers it and `renderFile()` draws it, with the depth and the context `renderSource()` has; `[template]` draws the file it includes that way. A file that the request finds as it was - its size and modification time are the ones the tree was read with, and so is the stand of the registered names (a component or a shortcode that came or went, an update of the kernel) - is not opened. Where only the time or the size differ the file is read and its sha256 compared, so that a touched file is not made into a tree again. A text of the same size written within the second of the one before it, by a tool that does not set the time, is not seen until the file changes again or the folder is emptied: that is the limit of the comparison, and every cache of the kernel has it.

What is kept is nothing the request needs. A folder that cannot be written, a disk that is full, a file in it that is not the shape of a tree: none is more than a tree that is made again, and none is said on the page. The folder is emptied with the page cache (`\Nino\Html::dropTrees()`, which empties the [cache of a feature's schemas](#a-features-components) as well) and where a feature is switched on, updated or off, it is no part of a backup, and a request looks at a file at most once. `'/nino/markup/cache' => false` in `config.php` turns it off: the file is read as often as it is asked for and nothing is written; the default is `true`. The file is php so that opcache can keep it as it keeps code. **Where opcache is off**, php parses the file as source at every request, which costs more than reading the template again - an installation without opcache sets the switch to `false`. Text that comes from no file - the body of a route, the content of a call - is read once in a request, kept in its memory and in no file.

### A draft for a preview

A panel that shows a change before it is saved - the Builder, the Theme - hands the draft to the kernel and shows the page with a token. `\Nino\Preview` is the token and the folder; what the page does with the draft is the caller's.

```php
// In the action of the panel: the draft is whatever the panel needs to draw it, json-encodable and at most 2 MB
$token = \Nino\Preview::issue( $appData, 'builder', '/_admin/builder/manage', [ 'source' => $source ], $asked );
\Nino\Http::ok( $request, [ 'token' => $token, 'query' => \Nino\Preview::QUERY. '='. $token, 'ttl' => \Nino\Preview::TTL ] );

// In a callback of '/nino/http/request' - the request of the page that carries the query
$held = \Nino\Preview::held( $appData, $request, 'builder', '/_admin/builder/manage' );

if( $held !== null )
	\Nino\Modules\Template::swap( $appData, '/templates/page-home', $held['data']['source'] );
```

`issue( $appData, $kind, $perm, $data, $renew = '', $most = Preview::MAX )` writes the draft to `private/data/.preview/<kind>/<token>/` (the folder of a dot, which a backup does not carry) and holds the token for the session; it answers `''` where there is none to give - no account, an account without the right, a kind that is no word (`[a-z][a-z0-9-]*`), a draft that is too large or not written. The token is 128 bits from `random_bytes()`, valid for `Preview::TTL` (900) seconds, and `$renew` is the token the caller holds: it is kept, with the new draft, while it holds. A session holds at most `$most` tokens of a kind - 24 by default, never more than `Preview::LIMIT` (200); a panel that draws a tile for each of 120 themes asks for 120 - the newest, and the folders of the others go, as do all folders whose time is out whenever one is issued.

`held( $appData, $request, $kind, $perm )` answers `[ 'token', 'expires', 'data' ]` only for the session that was given the token, the account that asked for it, while that account holds `$perm` and the time is not out; else `null`, and the page is the visitors' - nothing says why. A request that holds a draft is a *preview request*: `Preview::active( $appData )` is true for the rest of it, and its response carries `Cache-Control: no-store`, `Referrer-Policy: no-referrer` and `X-Robots-Tag: noindex` (it is never in the page cache: a query and an account keep it out of it as well). The token is never logged.

`\Nino\Modules\Template::swap( $appData, $file, $source )` makes `[template <file>]` draw `$source` - as `renderSource()` draws it, with the context of the call and the words of the file's own category - for this request, in place of the file. The file and its kept tree are not touched. It does nothing unless the request holds a draft, takes only a file directly in `templates/` (`/templates/page-home`, with or without `.tpl`), and refuses a source of more than `Template::MAX_BYTES`.

**The frame of a page.** The document a page is drawn in is two templates, the scaffold: `html-header.tpl` and `html-footer.tpl`. Their own text carries `[[header]]` and `[[footer]]` where the header and the footer of the site go. The page calls the frame, in the place where it called the scaffold: `[frame /templates/frame-header-landing]` draws `html-header` with the file `frame-header-landing.tpl` in its `[[header]]`, and `[frame /templates/frame-footer-none]` draws `html-footer` with nothing in its `[[footer]]` (`\Nino\Modules\Template::doFrame()`). The side is what the name says, and the call is a leaf: `/templates/frame-header` and `/templates/frame-footer` are the standard frames, `-<word>` a word of lower-case letters and digits joined by hyphens, at most 40 characters (`\Nino\Modules\Template::FRAME_LENGTH`), `none` is no frame and a file of that name is never read, `default` is the standard and no file either.

A page that calls the scaffold as it always has, `[template /templates/html-header]`, has the standard frame in it: `[template]` fills `[[header]]` and `[[footer]]` of exactly these two templates - and only of their own text, not of a template they include, and in no other template - with the standard frame, drawn only where the scaffold has the place for it. So no page has to change, and a `[[header]]` that nobody filled does not stand on a page. The fill is drawn markup and is read by nobody: not for fills, not for calls, so a text of the site that says `[[header]]` or `[frame ...]` is a text. A scaffold that is older - it draws its frame by `[template /templates/frame-header]` and has no `[[header]]` - is drawn as it was, byte for byte, and a `[frame]` on it draws that scaffold: the choice has no effect there. A page chooses the frame of the footer by its own call, so a header and a footer are two choices. A scaffold carries EITHER the fixed call of a frame (`[template /templates/frame-header]`) OR `[[header]]`, never both: with both, the frame that was chosen goes into the token and the fixed call draws the standard one as well, which is two headers. On a scaffold that has no `[[header]]` a `[frame]` does not draw the frame it names at all.

The argument is read as it is written (`\Nino\Html::LITERAL`: a fill in it is no fill) and takes exactly the form `/templates/frame-(header|footer)[-<word>]`. Anything else - another template, another folder, `..`, a capital, a blank, a longer word, a second argument, none - draws nothing, the scaffold not either, and is said in the log (`E_USER_WARNING`). A word whose file is not there (a file is a frame when the directory lists it with exactly that name, is a file and no link: `frames()` and the call read the same list) draws the scaffold with the standard frame and is said. A `[frame]` in a frame, in a scaffold or in another `[frame]` draws nothing and is said, so nothing calls itself. What is said is said once in a request and once an hour whoever asks (`\Nino\Feature::count()`, the counter `template-frame-notices`), for the first twenty things of a request: a page that names a frame wrong does not write at every visit. The words of a frame are those of its file (`/template/frame-header-landing/...`, see `\Nino\Modules\Template::category()`). A page is cached as a whole under its address (`\Nino\Modules\Cache`), so pages that choose other frames are other entries, each as it was drawn.

`\Nino\Modules\Template::frames( $appData )` answers the frames the site has: `[ 'header' => [ 'default', 'landing', ... ], 'footer' => [ 'default' ] ]` - `default` where the standard's file is there, then the words of the files `frame-<side>-<word>.tpl`, sorted -, and `\Nino\Modules\Template::framed( $appData )` answers `[ 'header' => bool, 'footer' => bool ]`: whether `html-header.tpl` and `html-footer.tpl` carry `[[header]]` and `[[footer]]` in their own text, read as the notation reads it (an escaped `\[[header]]` and one in a comment of html are none). A site made before has `[template /templates/frame-header]` in the first and `[template /templates/frame-footer]` in the second; it is turned by putting `[[header]]` and `[[footer]]` in their place.

**The look of a page.** A theme may bring looks of the page itself (`parts/page/looks/page.<look>.css`, [Packages](features.md#packages)); the kernel writes the one a page has as a class of the document. `\Nino\Components::pageLooks( $appData )` answers which there are - `standard`, `looks`, `grounds`, `hidden` - from the callbacks of `/nino/components/looks` asked for the name `page` (`[ 'name' => 'page', 'looks' => [], 'standard' => 'regular' ]`; the answer is `looks` as a list of words, `standard`, `labels`, `grounds` as look => word of the grounds but `none`, and `hidden` as a list of looks). An answer that is not that shape - a word that is no word, `regular` among the looks, a standard that is none of them - is a notice and the page has no looks, as has a site that nobody answers for.

A page chooses its look by `[page look="narrow"]`, on a line of its own behind `[frame /templates/frame-header]`. The call is a leaf that draws nothing: it says its word to the register of the request (`\Nino\Components::pageChoose()`, the key `\Nino\Components::PAGE_REGISTER`), and where it stands in the page is of no matter. Its argument is read as it is written (`\Nino\Html::LITERAL`) and is exactly `look` with a word of lower-case letters, digits and hyphens that starts with a letter, at most 40 characters; anything else - another attribute, a source, a second attribute, a fill, a call - chooses nothing and is said in the log (`E_USER_WARNING`, once for a call in a request and once an hour whoever asks, as a `[frame]` is). A page that calls it twice has the first. The look is a word the theme has or it is none: a page that names a look the theme has not - one it had, or one that never was - has the standard look of the page, and a page that names `regular` has none.

`\Nino\Html::response()` writes the look into the document, before anything keeps the page, so that a page of the cache has the class: `page--look-<look>` on the `<html>` and, where the look stands on a ground, `page--ground-<word>` on the `<body>` (on the `<html>` the rule of `:root` in `Nino.css` is stronger than the grounds, and the page would stay light). A class attribute the tag has gets the word added, in its quotes; a tag that has none gets one right behind its name. Only a page of the site has it: one that drew the scaffold (`html-header`, by `[template]` or by `[frame]`) or called `[page]`. The workbench, the portal, a mail, a PDF and the page of maintenance draw their own document and have no class. The words in the class are the ones `pageLooks()` knows, nothing a template or a request wrote. `\Nino\Components::pageClasses( $appData, $forced = '' )` works it out: the look the preview forces, else the page's own, if known, else the standard; `regular` has no class.

A request that holds a draft may ask for a look by the query word `nino-preview-look=<look>` (`\Nino\Preview::LOOK`, read by `\Nino\Preview::look()` as the mark `nino-preview-mark` is): it is stronger than the look the page chooses, `regular` asks for none, and a word that is no look of the site asks for nothing. A request that holds no draft has no use of the word.

**The trace.** A preview request that asks for it - `\Nino\Preview::trace( $appData )`, called after `held()`, does nothing for a request that holds no draft - draws the page with a comment around what each node drew, so that a screen can tell which node made which element: `<!--nino:n 0.1.0-->...<!--/nino:n-->` around the output of every call - the position is the index of the node in each level, joined by dots, with the template before it where the call stands in a template that `[template]` drew (`page-home:0.1.0`) - and `<!--nino:s ~title-->...<!--/nino:s-->` around the value of a source of text (`text` for a fixed `text="..."`). A comment holds a position, a word and the source as a key and nothing that could end a comment; a source that is none of these is not traced. Only a call of a component with a schema is traced, and only where the comment is a comment: none stands inside `<script>`, `<style>`, `<title>` or `<textarea>`, none in a tag (a quoted value of an attribute may hold a `>`), and the value of a source is marked only where the template of its component writes `[[value]]` as the content of an element - for a component with a renderer by `fill()`, which puts the mark in, so that the value a renderer is handed never carries one. A shortcode (`[json]`, `[template]`, a loop, a menu) is not traced and what it draws of its own text is drawn without positions, so the JSON-LD of a page stays JSON. The context key `trace` is true for a request that asked for the trace and false for any other, whatever a caller puts in it: `'trace' => false` turns it off for a render. A page that is not a preview request is the page it was, byte for byte.

**Writing the words and the picture slots of a page in one step.** `\Nino\Text::put( $appData, $set, $drop = [], $formats = [], &$gone = [], $order = [] )` writes `$set` - `key => language => text` - and removes `$drop`, one write of each language file however many keys it takes, each under its own lock and noted in a [journal](#journal). A key is written to every language of the site if it is new (an empty text where none is named), only to the languages named if it is there; `$gone` is set to `[]`; a key a file does not hold stands at the end of the file, or - where the caller gives `$order`, the keys in the order they are to stand in - right behind the nearest key before it in `$order` that the file holds, else right in front of the nearest one after it, and a key the file holds keeps its place; each text goes through `sanitizeValue()` by the format `meta.php` sets for the key - which a caller never overrules -, else the one `$formats` names for it (`plain`, `inline`, `lines`, `blocks`), else the one the key's values or, for a new key, its texts hold. A key without a format in `meta.php` is cleaned by the format of the caller, so a key that a template writes into an attribute (`alt="[[key]]"`) needs `plain` in `meta.php`: that is the lock, and the one the Text panel keeps too. The answer is `key => language => what stood there` (`null` for nothing; `'*'` for a key of `global.php`), and `null` where nothing was done - a key that is none of the form `/<namespace>/<category>/<part>/<name>` ([the key grammar](#the-key-grammar)), a language with no text file, a text that is none, a key that is both set and removed, a global key to set - or where a file, `meta.php` where keys are removed among them, could not be written: what the call wrote is then given back, and a file that cannot be given back is named in a warning. The whole call is checked before the first file is touched. `\Nino\Text::values( $appData, '/template/page-home' )` answers every key below a namespace with its texts in every language. `\Nino\Images::putSlot( $appData, $uri, [ 'label', 'width', 'height', 'filename'? ] )` creates a slot or sets its label and size - a slot that is there keeps its file and its alt texts - in one mutation of `config.php`, and `dropSlot( $appData, $uri )` removes it; both answer the slot as it was (`[]` for none, `false` where nothing was written) and touch no file below `/images/`.

### The Register of Components

`\Nino\Components` is the register of the components a template is written in, and it draws the tree `\Nino\Markup` read. A component is **described**, not programmed: its schema says where it may stand, what it offers to the content it holds, where its value comes from, which attributes it takes, which looks it has and the markup it is drawn as. Code is for the component that computes, and that is a renderer. `\Nino\Components::validate()` says what a schema may hold, `addComponent()` registers one and `render()` draws nodes.

**What is registered.** The kernel registers no component of its own. A name is a component where the `init()` of a module registers it with `addComponent()`, or where a feature that is on brings it in folders ([A feature's components](#a-features-components)); [the feature Basis](features.md#the-feature-basis) of the catalogue, for one, brings the components a page is written in. A name that is registered nowhere - the component of a feature that is off, a word that is none - draws nothing, nor what stands between its tags, and the log says so once.

```php
\Nino\Components::addComponent( $appData, 'callout', [
	'label'      => [ 'en_US' => 'Callout', 'de_DE' => 'Hinweis' ],
	'in'         => [ 'page', 'flow' ],
	'offers'     => [ 'flow' ],
	'source'     => 'text',
	'format'     => 'inline',
	'looks'   => [ 'quiet' ],
	'attributes' => [
		'tone'   => [ 'type' => 'choice', 'options' => [ 'info', 'warn' ], 'default' => 'info' ],
		'size'   => [ 'type' => 'choice', 'options' => [ '100', '50', '33' ], 'default' => '100', 'responsive' => true ],
		'sticky' => [ 'type' => 'bool', 'default' => false ],
		'more'   => [ 'type' => 'link', 'default' => '', 'class' => false ],
		'anchor' => [ 'type' => 'id', 'default' => '' ],
	],
	'template'   => '<aside[[id]] class="[[class]]"[[lang]]><b>[[value]]</b> <a href="[[more]]">[[/project/company/general/name]]</a>[[content]]</aside>',
] );

\Nino\Components::addComponent( $appData, 'tag', [
	'label'    => 'Tag',
	'in'       => [ 'callout' ],
	'source'   => 'text',
	'template' => '<i>[[value]]</i>',
] );
```

`[callout /template/page-home/hero/title tone="warn" size="100 m:50 l:33" sticky anchor="top" more="page:/contact#form"][tag text="one"][/callout]` is drawn, for a title `Hi` and a contact page at `/kontakt`, as

```html
<aside id="top" class="callout callout--tone-warn callout--m-size-50 callout--l-size-33 callout--sticky"><b>Hi</b> <a href="/kontakt#form">ACME</a><i>one</i></aside>
```

A component is registered in the `init()` of a module or a feature, where the shortcodes are: the register is in the memory of the request, so it is registered in every request. A feature can also bring its components in folders, which the kernel reads and registers before any `init()` runs ([A feature's components](#a-features-components)). A component that is registered under a name again takes the place of the first and keeps its position in the list, and nothing is said - nothing, that is, but a name that is a shortcode as well, which is said once (see [Shortcodes](#shortcodes)).

**The schema.** Every key is optional but `label`; a key that is none of these is refused, not left out.

| Key | Holds |
| --- | --- |
| `label` | A text, or a `locale => text` map. No control character but a line break and a tab |
| `group` | A slug a tool offers the component under. A component a feature brings in its folders names one, and the feature has the folder of that group (see [A feature's components](#a-features-components)) |
| `in` | The places it may stand in, a list of distinct slugs. `page`, `flow` and `loop` are the kernel's. Without it the component is offered nowhere |
| `offers` | The places it offers to what it holds. Its presence, even as `[]`, makes it a container; its own name is always one of them |
| `once` | `true`: once in a container. The register stores it, and whoever lets a person place components enforces it |
| `through` | `true`: a container that draws no element round what it holds - a loop - so that what may stand in it is what the container it stands in allows. It needs `offers` and `'children' => 'nodes'`. Where that container offers `loop` and the loop names `loop` in its `in`, it holds all the container holds ([Rules of a place](#rules-of-a-place)) |
| `deep` | A list of places, for a container (it needs `offers`): the places it offers to every container of the flow below it, however deep - a column of a row, a card in it -, except below a container of the flow that names it in its own `in`: that is a part of its own (`header-actions` in a `header-wrap`), which keeps what it offers, and what stands in it keeps it too. `page`, `flow` and `loop` are the kernel's and no places for it. `'deep' => [ 'header' ]` on `header-wrap` and `'in' => [ 'header-wrap', 'header' ]` on `header-logo` let the logo stand in every container of the flow below the header that is no part of it, and in no column of a page. `allowed()` without a path does not know it; `offer()` and `check()` do, and name the components in the order they were registered |
| `children` | `'nodes'`: the register does not draw what the component holds. Its renderer is handed the nodes and draws them itself, as often as it likes - the component of a loop. It is the only value there is, and a component that has it needs a renderer (see **The renderer** below) |
| `block` | `page`, `header` or `footer`: the component is the root of a block, of that side of a page ([Blocks](#blocks)). It is for a container that stands in the page - it needs `offers` and an `in` that names `page`, and it is neither `markup` nor `through` - and `\Nino\Blocks::wraps()` lists the roots by this key, so that the kernel names none |
| `markup` | `true`: a container whose content is the markup of the page itself, no components (it needs `offers`). The register does not decide who may write it: `offer()` names it with `CODE_HTML` and `check()` reports its call with the same code, and the caller - a tool that knows what the account may write - decides |
| `logo` | `true`: the component draws the logo of the project; its `source` has to be `image`. A block whose root is of the side `header` or `footer` may name the logo of the site as the first word of its call (`/logo`, `/logo/dark`) |
| `menu` | The component draws a menu of the site: `[ 'attribute' => 'menu' ]` names the attribute that gives the menu of a call - a `choice` or a `string` whose default is the menu where the call names none - and `[ 'name' => 'legal' ]` the one menu a component draws whatever the call says. A menu is a key of the Navigation panel: lower case letters, digits, hyphens and underscores, beginning with a letter. `\Nino\Components::menus( $appData, $source )` answers the menus the calls of a source draw, in the order they stand, as `sources()` answers the keys, and the legal check reads the menus a template outputs there |
| `source` | What its first word is: `text`, `image`, `link` or `none` (the default). A component whose source draws nothing draws nothing, and what it holds is not drawn either |
| `optional` | `true`: a container whose `source` is `text` draws what it holds where its text is empty, with the value `''` - a table whose rows come from a text or from a loop. Where it holds nothing as well, it draws nothing |
| `format` | For a `text`: `plain` (the default), `inline`, `lines` or `blocks`. A component that has an attribute named `format` says it for each call, and the default of that attribute is the format of the schema (see below) |
| `attributes` | `name => schema` of the attributes, below |
| `looks` | The words of its one open axis, a list. `regular` is always there, first |
| `labels` | A map of look => label for a tool that shows a look, as the answer of a callback carries it (below) |
| `template` | The markup, a string of at most 65 536 bytes. A string that is no more than the name of a `.tpl` file is a file name, which `validate()` reads in the directory of a feature where it is given one and `addComponent()` is not: there it is refused |
| `icon`, `preview` | For a tool, and nothing the drawing reads: an icon, the name of one of `\Nino\Components::ICONS` (the table of `Nino.adminUi.icon()`, which the tree of the workbench draws before the component; the neutral square, `\Nino\Components::NEUTRAL_ICON`, where there is none and for a name the table has not, which the log says once), and one of the pictures `title`, `text`, `image`, `button`, `block` (the default), `cells`, `table` |

A name is a slug of at most 40 characters - lower case letters, digits and hyphens, the first a letter, a hyphen only between two of the others - and is neither `page`, `flow` nor `loop`; those three are the places of the kernel.

**An attribute** is `name => schema`. The name is lowerCamel, `[a-z][a-zA-Z0-9]*`, at most 40 characters, and none of `value`, `source`, `content`, `class`, `text`, `look`, `lang`, `block` and `variant`: the drawing writes the first seven itself, and the last two are the marks of a block ([Blocks](#blocks)).

| Key | Holds |
| --- | --- |
| `type` | `choice`, `bool`, `int`, `string`, `text`, `image`, `link` or `id` |
| `default` | Required: a value of the type. A choice's is one of its options, an int's lies within its bounds, a bool's is `true` or `false`, and an id's is empty or a word |
| `options` | For a choice: a list of strings or integers without a repeat - or `'\Namespace\Class::method'`, a public static method that answers `value => label` and is asked once for each component and attribute in a request |
| `labels` | For a choice whose `options` are a list: a map of option => label, a text or a locale => text map, for a tool that shows the options and wants more than the word: `'labels' => [ 'start' => [ 'en_US' => 'Left', 'de_DE' => 'Links' ] ]`. A label is taken for an option the list holds, when it is at most 200 bytes and holds nothing empty and no control character but the line break and the tab; one that is not is left out and its option stays, and a choice without a valid label has no `labels` key. A tool reads `\Nino\Features::localized( $attribute['labels'][$option] ?? '', $locale )` from the schema `components()` answers - it is the same for a responsive choice, whose steps are its options - and an option with no label is shown as its word. A choice whose options are a method answers its labels with the list |
| `min`, `max` | For an int, integers, `min` not above `max` |
| `responsive` | For a choice that is a class: the value may be a width for every viewport |
| `class` | Whether the value is written as a class. `true` for a choice and a bool, `false` for the others, and only those two may say `true`. A `false` value is the token `[[attribute]]` of the template instead |
| `label`, `hint`, `input` | For a tool: text or a locale map, and how it draws the attribute - a choice `select`, `segment` or `icons` (for an alignment), a bool `switch` or `checkbox` |

**The name `format` is the text format.** An attribute named `format` is not a free name: on a component whose `source` is a text, it is the attribute that says for each call which format the text may hold - the drawing reads it in place of the `format` of the schema - and it must be a `choice` whose options are listed and are among `plain`, `inline`, `lines` and `blocks`, with the `format` of the schema as its default where the schema names one. An attribute of that name that is anything else - a `string` or an `int`, a choice with other options or options that are a method, or on a component whose source is no text - is refused by `validate()` with the reason, and the component is not registered; it is neither overwritten nor read as something else. A component that wants a format of its own - how a number or a date is written - takes another name, as `as` is the name of the attribute for a formatter of `\Nino\Format`.

How a call's value becomes what the renderer is handed - always a string:

- **choice**: the value if it is among the options, else the default. As a class where `class` is true and the value is not the default and not empty: `callout--tone-warn`. The options of a class are words (lower case letters, digits and hyphens) or empty.
- **bool**: a bare word, or one of `1 true yes on` - in any case - is on, `0 false no off` is off, any other word is the default. The renderer gets `'1'` or `'0'`; on, it is the class `callout--sticky`.
- **int**: `-?` and up to nine digits, kept within `min` and `max`, else the default.
- **string**: the value, escaped, with the fills of the site in it put in (the tokens of a loop too, below); the default where the call says none.
- **text**: a second text of a call, a caption or an alternative text. What is written is a reference - `~name`, a key with a slash in front, `.field`, read as the first word of a call is, in the section of the call and with the format `plain` - or the text itself, with the fills of the site in it put in, escaped once. It is a reference where it is one word: a `~` or a `/` with a space in it, a `.` that is no field name and a bracket in it make a text, so that `~ about 5` and `.NET rocks` are what they say. A key nobody has a text for is nothing. The default is written the same way, so `'default' => '~alt'` is the key `alt` of the section. What it holds is never read: a call, a fill or a placeholder in the text of a key or in the value is the text it is.
- **image**: the reference as it is written, escaped. The renderer looks the picture up and never writes it as a file name.
- **link**: an address, below.
- **id**: a slug of at most 64 characters (`[a-z][a-z0-9-]*`), else nothing. It is the `[[id]]` of the template, written ` id="top"`, and the **scope** of its children: the `scope` of their context, which `~name` reads. It is the scope of the call's own words as well: `[section-wrap id="hero" image="~background"]` reads `/template/<template>/hero/background`, and `[section-title ~title id="hero"]` the title of the hero, whatever the section round the call is - an id that is none leaves the one round it. The id of the default counts where the call says none. A component has one attribute of this type at most, and an attribute named `id` has to be of it.

**The tokens of a loop in a value.** A component that stands in a loop - the children of a `[collection]`, the content of an `[elements]` - has the fields of the round in its context (`context.fills`: `[[title]]`, `[[.slug]]`, `[[.id]]` and the other tokens `\Nino\Modules\Elements::fills()` makes). The value of an attribute of the type `string`, `text` or `link`, and a fixed `text="..."`, takes them in, in the same pass as the fills of the site: `[button href="/leistungen/[[.slug]]" text="More on [[title]]"]`. What a token holds is the text of the field, and that is all it is:

- It is read as the text it is. A tag of a rich-text field is no part of an attribute and is dropped, an entity is the character it stands for, a line break stays; the text is then escaped for its place once. A field that spells a call (`[template /templates/x]`), a key of the site (`[[/project/company/general/name]]`), a token (`[[.slug]]`) or a quote stays that text: nothing in it is looked up and no second round puts a token into a token.
- Only the tokens of the loop are put in, those the loop has a field for. A token it has no field for stays written, and so does `[[.lang]]`, which is markup (` lang="de-DE"`) and no field. The keys of the site, `[[/key]]`, are what they are everywhere: the text of the key in the language of the page, nothing where nobody has one - in a loop and outside of one.
- A link is looked at after the tokens are in, as a link that is written is: an address that is a script (`javascript:`, in any case, with a blank or a control character in it), a data address, another host by a second slash or a backslash, or a scheme that is none of `http`, `https`, `mailto`, `tel` is no link. An address that holds a token of the loop is an address even where it starts with a slash - a field never makes a key of it. A field in the path of the address is a part of the path: it is written percent-encoded (`/s/[[title]]` for `A/B?c` is `/s/A%2FB%3Fc`), so that it cannot make a path, a query or an address of its own; after `mailto:` and `tel:` the `@` and the `+` stay, and after `page:` the field is the path of a page, which is checked as a path is. A field at the start of the value - `href="[[url]]"` - is the address, and is checked as one.
- An attribute of the type `choice`, `bool`, `int`, `id` or `image` takes no token: the value is read as it was. A picture of an element of a loop is the name of its image field: `[image .photo]`, `[footer-logo .photo]` and `[section-wrap image=".photo"]` draw the file the field holds, and the alt text of the field the model of the field names (`'alt' => 'photoAlt'`) where the call says none. A file name that is empty, absolute, climbs out with `..` or holds a control character is no picture.

Where no token is in the context, nothing changes: a token is the text it is written as. The context holds tokens in more places than a loop of elements: the content of `[imagevalues]` (`[[src]]`, `[[alt]]`, `[[width]]`, `[[height]]`), of `[element]` and of `[elementvalues]` (`[[.value]]`, `[[.count]]`) is drawn with them, and a call in it is filled like one in a loop - `[imagevalues /logo][button text="[[alt]]" href="[[src]]"][/imagevalues]` draws the alt text in the button and the address of the picture as its link.

A field that is the whole value or its start - `href="[[url]]"`, or the host in `href="https://[[host]]/x"` - is an address like a written one: what the check lets through, a field lets through, so that every `https` host is allowed, and so is every path. What the author does not want to be an address is written with a part in front of the token, which is then a part of a path.

**Places.** A place is a word. `page` is the page itself, the top of a document; `flow` is the flow of content; `loop` is what a container offers to a loop (below); a component's own name is the place of what it holds, and `offers` adds the others. `\Nino\Components::allowed( $appData, $parent )` answers the components that may stand directly in a parent, in the order they were registered: those whose `in` names a place the parent offers. `''` and `'page'` are the page; a container offers its own name and the places it names; a leaf offers none; a name that is no component is a place that offers itself. For the two components above `allowed( $appData, '' )` is `[ 'callout' ]`, `allowed( $appData, 'callout' )` is `[ 'callout', 'tag' ]` and `allowed( $appData, 'tag' )` is `[]`. A tool asks it and the drawing does not: a component at a place that is not its own is drawn all the same. `\Nino\Components::allowed( $appData, $parent, $container = '' )` takes the container the parent stands in as a third argument, which only a component with `'through' => true` reads. A loop - a container whose renderer draws what it holds once for each element - stands between a row and its columns and draws no element of its own, so what is in it is what the row holds, and not every place the loop offers: with `offers` of `page`, `flow` and `section-row`, `allowed( $appData, 'loop' )` is the wrap of a page, the header and the column of a row alike, which a tool must not offer in a row. With `'through' => true` in its schema, `allowed( $appData, 'loop', 'section-row' )` is what `allowed( $appData, 'section-row' )` is. (The feature Basis brings a loop of its own, `collection`; whether its schema says `through` is the feature's.) A tool that knows where the loop stands says it - the nearest container that is no `through` itself, for a loop in a loop the one the outer loop stands in - and without a container the answer is what the places it offers say, as it is for every container. A component that is not `through` takes no notice of the third argument, and drawing asks nobody where a component stands. A schema that says `through` without `offers` or without `'children' => 'nodes'` is refused.

**Rules of a place.** `allowed()` says which components fit a place; a tool that edits a page needs the rest of what a place says, and the server that saves it needs the same answer. `\Nino\Components::offer( $appData, $path, $siblings )` is that answer for the container at the end of `$path` - the names of the components from the page to it, `[]` for the page - that holds `$siblings`, the nodes `\Nino\Markup::parse()` gave: one entry for each name `allowed()` gives, `true` where it may be put and the reason where it may not. The reasons are constants: `Components::CODE_ONCE` (its schema says `once` and the container holds one), `CODE_DEPTH` (it would be a level beyond `Components::LEVELS`, 6, counted from the first name of the path, a `through` container no level), `CODE_SELF` (a container for `flow` does not stand in itself, however far up the other one is) and `CODE_HTML` (its schema says `markup`, as the schema of the component `html` of the feature Basis does: who may write it is no rule of the register, a caller that may takes it for `true`). A `through` container - one that draws no element of its own, a loop or a filter - is no level and has no places of its own: a container on the path before it that is none stands in its stead, however many follow one another (a filter, a loop and then the columns of a row offer the columns of the row), and where there is none the place is the page. What may stand in a `through` container is the cut of what that container before it allows and of what the container itself lets in: a component that names it in its `in`, or one whose `in` has a place the container offers in `offers`. A filter with `'offers' => []` therefore holds only what names it (a loop that lists the filter in its `in`), and a `through` container does not stand in itself. The cut is not made where the container before it offers `loop` and the `through` container names `loop` in its `in`: a container says with `loop` that its renderer copes with children that come from a loop, and such a loop holds all the container holds - a slide in a loop in a slider, where the slider offers `loop` and the loop names it. A filter that does not name `loop` stays cut in such a container too. `through` means nothing else: the register reads it in `allowed()`, `offer()` and `check()` and validates that the schema has `offers` and `'children' => 'nodes'`; drawing does not read it.

```php
// What a tool shows in the menu of "add" inside the third column of the first section
$offered = \Nino\Components::offer( $appData, [ 'section-wrap', 'section-row', 'section-col' ], $column['c'] );
// [ 'button' => true, 'button-group' => true, 'html' => 'html', ... ]

// What the server finds wrong in the tree it is asked to save: position => findings
$found = \Nino\Components::check( $appData, \Nino\Markup::parse( $source, \Nino\Components::containers( $appData ), $notes ) );
// [ '0.1.0' => [ [ 'code' => \Nino\Components::CODE_PLACE, 'detail' => 'section-col' ] ] ]
```

`\Nino\Components::check( $appData, $nodes )` reads a whole tree by the same rules and answers, for each node that has something against it, its position - the path of the trace, the index of the node in each level, text nodes counted (`0.1.0`) - and a list of `[ 'code', 'detail' ]`. The codes: `CODE_UNKNOWN` (F1, a name that is no component and no shortcode) and `CODE_BARE` (a shortcode, a call with no schema, whose content is its own); neither is looked into. `CODE_LOOK` (F2, a look the component does not have, asked of the callbacks of `/nino/components/looks` as `render()` asks them; the detail is the word), `CODE_MOD` (a word of `mod` that is none of `Components::MODS`, one the component does not have, or two of one axis; the detail is the word, or the two joined by a plus, `dense+airy`), `CODE_OUTSIDE` (F3, a value that is none of what its attribute takes) and `CODE_FOREIGN` (F3, an attribute the schema does not name); the detail is the attribute. `CODE_PLACE` (F7, a component at a place that offers none for it), `CODE_ONCE` (K4, for the second and each after), `CODE_SELF` and `CODE_DEPTH` (K5; said once, at the first, and what stands below it is looked at all the same); the detail is the name. `CODE_DUPLICATE` (an id of an attribute of the type `id` that stands twice in the tree, for the second and each after) and `CODE_FREE` (a text between calls that holds a `<`: html that is no component). What stands in a call of a component that says `markup` is its content and no finding; the call itself is `CODE_HTML`, and whether that is wrong is for the caller, who knows what the account may write. `check()` does not look at the sources of the calls, at textfills in values or between calls, at the length or the control characters of a value, at where a link goes or at the ids of what a call with no schema holds: the drawing makes these safe, or the caller looks. A tree with nothing against it is `[]`. The two functions share one rule: what `offer()` does not offer, `check()` finds (and a component that says `markup`, which `offer()` names and `check()` reports).

**Classes.** The name first, then in the order of the schema one class for each attribute that is a class, then the look: `callout callout--tone-warn callout--sticky callout--look-quiet`. A responsive choice says the width for every viewport in its first part and, behind it, one for each breakpoint of `\Nino\Markup::BREAKPOINTS` - `m` from 768 px, `l` from 1024 px: `size="100 m:50 l:33"` is `callout--m-size-50 callout--l-size-33` (the first part is the default and no class), and `size="50"` is `callout--size-50`. A second part without a breakpoint, a breakpoint nobody knows, a value outside the options and a breakpoint named twice fall away; where the first part has a breakpoint, the value for every viewport is the default.

**Looks.** `look="quiet"` is the class `callout--look-quiet`; `regular` is no class. The looks of a component are the list of its schema and what the callbacks of **`/nino/components/looks`** make of it - the way a part that brings looks adds them. A callback is handed `[ 'name' => 'callout', 'looks' => [ 'regular', 'quiet' ], 'standard' => 'regular' ]` and answers the same shape:

```php
\Nino\Callbacks::registerCallback( $appData, '/nino/components/looks', static function( array &$appData, array $answer ): array {

	if( $answer['name'] === 'callout' ) {
		$answer['looks'][] = 'dark';
		$answer['standard'] = 'dark';
	}

	return $answer;
} );
```

A look that the call names and the list does not hold is the standard, and so is none; the standard is `regular` unless a callback says another. An answer that is no list of words with `regular` in it and a standard among them is a notice in the log (`E_USER_NOTICE`, once for the name in a request), and the schema's looks stand. The callbacks are asked once for a name in a drawing.

An answer may also carry `labels`, a map of look => label - a text, or a locale => text map, as the `label` of a component is - for a tool that shows a look and wants more than the word: `'labels' => [ 'dark' => 'Dark surface' ]`. A label is taken for a word the answer names, when it is at most 200 bytes and holds nothing empty and no control character but the line break and the tab; one that is not is left out and its look stays. A schema says the same for its own looks with a `labels` key beside `looks`. `\Nino\Components::looks( $appData, 'callout' )` answers what `render()` sees, the callbacks included: `[ 'standard' => 'dark', 'looks' => [ 'regular' => null, 'quiet' => null, 'dark' => 'Dark surface' ], 'grounds' => [], 'mods' => [] ]` - the label of a word that has none is `null`, and a name that is no component has no looks.

A look that colours its surface stands on a ground. An answer may carry `grounds`, a map of look => word: `'grounds' => [ 'dark' => 'dark' ]` for a component that has the attribute `ground`, as `section-wrap` has. A word is taken for a look the answer names when it is an option of the attribute `ground` of the component, `none` apart; the rest falls away and the look stays, and a component without that attribute has none. Where the value of `ground` is the default - the call names no ground, or names the default itself, which the two cannot be told from - the look of the call, the standard included, writes the class `section-wrap--ground-dark` behind `section-wrap--look-dark` (where `ground` is no class, the template gets the word as `[[ground]]`), and `Nino.css` sets the roles of the brand and the surface for it; a renderer is given that ground as `$args['ground']`. A call that names another ground of its own keeps it. `looks()` answers `grounds` for the looks that stand on one.

**Additions.** `mod` names additions of a component, words that a theme gives token values to and that carry no style of their own: `mod="caps pill"` on a `button` that has both words draws `button button--mod-pill button--mod-caps` (with `look="card"`: `button button--look-card button--mod-pill button--mod-caps`), a class `<name>--mod-<word>` behind the look and the ground. `Components::MODS` lists the axes and their words: `density` (`dense airy slim tall`), `size` (`small large display lead`), `corner` (`square round pill circle`), `type` (`caps italic`), `weight` (`bold light`), `colour` (`accent quiet ink mono`), `depth` (`shadow`), `layout` (`center stacked spread columns full reverse`), `fill` (`dots spotlight gradient-1 gradient-2 flat`), `line` (`divider stripe plain line-gradient-1 line-gradient-2`); `edge`, `reveal` and `scroll` hold no word yet. A word stands in one axis only, and a call names at most one word of an axis. The classes follow the order of the axes in `MODS` and, inside an axis, of its words - not the order of the call. A component has the additions its callback of `/nino/components/looks` names in the key `mods`, a list of words of `MODS` (a schema has none): `$answer['mods'] = [ 'caps', 'pill' ];`. An answer whose `mods` is no such list is a notice and the component has no additions; its looks stand. A word that is none of `MODS`, one the component does not have, and both words of an axis a call names twice are `CODE_MOD` for `check()` and are drawn as no class, without a word; a call without `mod`, or with an empty one, draws what a call draws where no theme has additions. A block that names a word that is none of `MODS`, or two words of one axis, is refused; one that names an addition the active theme lacks is valid and draws without it, as with a look. `Components::looks()` answers `'mods' => [ word, ... ]`, in the order of `MODS`. A renderer is given no argument for `mod`.

**Sources.** What the first word of a call - or the value of an attribute of the type `link` or `image` - names, and what comes of it:

| Written | Is |
| --- | --- |
| `text="..."` | for a component whose `source` is `text`: a fixed text instead of the first word. The fills of the site in it are put in, `[[/key]]` as the text of the key |
| `~name` | the key `/template/<template>/<scope>/<name>` of the context, the scope being the id of the call itself where it has one, else the nearest above. Without a template or a scope there is no key: nothing is drawn and the log says so once |
| `/a/b/c/d` | a key, as it is written; a fill inside it is put in first |
| `.field` | a field of the element of the context - `.id` the number in the loop, `.uri` its uri, `.slug` its name alone - and nothing where there is no element |
| `page:/contact#form` | for a **link** - the text of a key, or the value of an attribute: the address of that page of the site in the language of the page, with the directory the project is served from in front and the anchor or query behind. Only a route that is a page of the website is one; otherwise the link is nothing |

The first word of a call is a key, `~name` or `.field`, because a source begins with `~`, `/` or `.`: an address or `page:` stands in the text of a key or in an attribute. A **text** is the text of the key in the language of the page - where that has none, the text of another language, and the component writes it with `lang` (the token `[[lang]]`, ` lang="de-DE"`, which `\Nino\Html::fillOrigin()` supplies); where no language has one, or the text is empty, the component draws nothing, and nor do its children. It is never read as markup: `plain` is read as the text it is - entities are the characters they stand for - and escaped once, `inline`, `lines` and `blocks` are sanitized by `\Nino\Html::sanitizeHtml()`, and every `[` stays what it is. A **link** is an address that a browser may be sent to: a path, an anchor, or `https:`, `http:`, `mailto:` and `tel:` - any other scheme, a control character and a second slash are no address and the link is nothing. A key that is no text of the site is the address it is written as (`/contact`), and a key under `/_nino/webpage/` is the address of a page and is written with the directory the project is served from. An **image** is the reference to the picture - the key as it is, escaped, or the file an image field holds - and the renderer looks the picture up.

**The context of a drawing.** A call reads from the place it stands in, the context of [Drawing a page](#drawing-a-page). `~name` is the key `/template/<template>/<scope>/<name>`: the template is the page template that is drawn (`[template /templates/page-home]` makes it `page-home`) and the scope the `id` of the call itself, or of the nearest call above that has an attribute of the type `id`. In `page-home.tpl`

```html
[section-wrap id="news"]
	[section-row]
		[section-col]
			[section-title ~head tag="h2"]
		[/section-col]
	[/section-row]
[/section-wrap]
```

draws the text of `/template/page-home/news/head` as `<h2 class="section-title">...</h2>`, and a call with no template or no `id` above it has no key and draws nothing (the log says so once). A call in a loop reads the fields of the element of its round: `[elements /meetups sort="date"]` draws what stands between its tags once for each element, with the element as the context, so that `[section-title .title tag="h3"]` writes the field `title` as the type of the field writes it, `.id` is the number in the loop, `.uri` the uri of the element and `.slug` its name alone. The textfills of the fields, `[[place]]`, are the loop's own and stand in the text between the calls:

```html
[elements /meetups sort="date"][section-title .title tag="h3"] ([[place]])|[/elements]
```

draws `<h3 class="section-title">Party</h3> (Hall)|<h3 class="section-title">Walk</h3> (Park)|` for two elements, `party` in the hall and `walk` in the park.

**The template.** The markup is filled in one pass, so that what a value brings is never looked at again: a value never becomes a call or a fill, and a value that spells `[[content]]` stays what it is. The placeholders:

| Placeholder | Is |
| --- | --- |
| `[[class]]` | the classes, the name first, with no space in front |
| `[[value]]` | the value of the source, escaped; empty where the source is `none` |
| `[[content]]` | what the children drew |
| `[[content:name]]` | what the children called `name` drew: a template that names a slot gets the children of that name there, and `[[content]]` the others |
| `[[id]]` | ` id="top"` for the attribute of the type `id`, or nothing |
| `[[lang]]` | ` lang="de-DE"` for a text of another language than the page's, or nothing |
| `[[attribute]]` | the value of each attribute that is no class |
| `[[/a/b/c/d]]` | a fill of the site, with a slash in front: the text of the key as plain text, escaped, and nothing where the key has none |

**The renderer.** A component that computes is handed `( array &$appData, array $args, string $content, array $context ): string`; with a renderer, the template is not drawn - the renderer has it filled, `\Nino\Components::fill()`, below. `$args` holds `value` (as `[[value]]`), `source` (the first word as it is written, not escaped), `class`, `look` and `lang` (as `[[lang]]`), then each attribute under its name as a string, the default where the call says none, an `id` as its slug, and `content:<name>` for each `[[content:<name>]]` the template names: what the children of that name drew. `$content` is what the other children drew and `$context` the context of the call (see [Drawing a page](#drawing-a-page)). What it answers is finished and read by nobody. A scalar is written as a string, anything else is nothing. A renderer that throws a `\Exception` draws nothing, the page is finished, and the log has one line for the name in a request (`E_USER_WARNING`); an `\Error` is a bug of the renderer and goes on up.

**`fill( $appData, $name, $args, $content, $tokens )`** answers the template of a component filled the way the register fills it - `[[class]]`, `[[value]]`, `[[content]]`, `[[content:name]]`, `[[id]]`, `[[lang]]`, `[[attribute]]` and the fills of the site the template names - with the tokens of the renderer's own added, in one pass. A renderer that has markup to leave out or to add - a link around a title only where there is an address, a `<figcaption>` only where there is a caption - makes that markup, escaped, and gives it as a token, so that the markup of the component stays in its template:

```php
public static function componentTitle( array &$appData, array $args, string $content, array $context ): string {

	$open = $args['href'] === '' ? '' : '<a href="'. $args['href']. '">';

	return \Nino\Components::fill( $appData, 'title', $args, $content, [ '[[open]]' => $open, '[[close]]' => $open === '' ? '' : '</a>' ] );
}
```

With the template `<h2 class="[[class]]">[[open]][[value]][[close]]</h2>`, the call `[title text="Hi" href="/x"]` is `<h2 class="title"><a href="/x">Hi</a></h2>` and `[title text="Hi"]` is `<h2 class="title">Hi</h2>`. `$tokens` is `[ '[[token]]' => markup ]`; a token wins over a placeholder of the same name, and one whose value is no scalar is no token. What a token holds and what an argument holds is read by nobody - a token that spells `[[content]]` stays so - and the `$args` of the renderer may be changed before it asks; what is not there is nothing. A name nobody registered, and a component without a template, is `''`. The fills of the site are read when the template names one, so a fill the renderer added before is in it.

**A component that draws what it holds.** With `'children' => 'nodes'` the register draws nothing of what the component holds: the renderer is handed `$content` as `''` and `$context` as the context its children are drawn in - the template, the scope its own id makes, its name as the place, the root, one deeper, the element and the tokens of the call - with the nodes under `'children'`, an empty list for a call that holds nothing. It draws them with `\Nino\Components::render( $appData, $nodes, $context )`, once for each round of its own, and gives each round the context it needs, `'element'` and `'fills'` among them:

```php
foreach( $items as $index => $item ) {

	$round = [ 'element' => $item, 'fills' => [ '[[n]]' => (string) $index ] ] + $context;
	$html .= '<li>'. \Nino\Components::render( $appData, $nodes, $round ). '</li>';
}
```

What the children are is not looked at before: a name nobody registered in them is not said, since nothing is drawn unless the renderer draws it. `addComponent()` refuses `'children' => 'nodes'` without a renderer.

**When a call is not what the schema says.** The register never refuses a document; it draws what it can.

| The call | What is drawn |
| --- | --- |
| a name nobody registered | nothing, and nothing it holds; the log says so once an hour for the name |
| a look the component does not have | the standard look |
| an attribute value outside its options, a number that is none, a word that is no bool | the default |
| an attribute the schema does not have | it falls away |
| a component at a place that is not its own | it is drawn |
| a text that is missing in the language of the page | the text of another language, with its `lang`; where there is none the component draws nothing |
| a call with no end, an end with no call | the open call is closed where the container round it or the document ends, a stray end is skipped; the page stays whole (the notes of [the notation](#html---the-notation)) |

**What a source reads.** `\Nino\Components::sources( $appData, $source, $template )` answers what the calls of a source - html+, as a template file is written - read through the register, for a tool that looks for the keys a template uses or for the slots of its pictures, and draws nothing: no renderer runs, no key is looked up, and the log is not told. `$template` is the name `~name` reads under, as the context calls it (`page-home`). Of each call of a registered component, in the order they stand, it lists the first word where the source of the component is a text, an image or a link, and then each attribute of the type `text`, `image` or `link` - the default where the call says none - that names a key: `~name`, which the template and the id of the call itself, or else the nearest above it, make a key of, and a key with a slash in front. A link names a key only as `~name`: written with a slash it may be an address as well, which the drawing decides. Not listed are a fixed `text="..."`, a `.field`, a `~name` where there is no template or no id above, a name nobody registered, a fill that stands in the source (`[[/key]]`; whoever scans for fills finds it in the text), the template a `[template]` includes, and everything that holds a space, a bracket or a control character: a value is no call, and what a value holds reads nothing. An entry is `[ 'name' => 'figure', 'kind' => 'text', 'source' => '/template/page-home/hero/caption', 'written' => '~caption', 'attribute' => 'caption' ]`, the attribute for one that is an attribute. For `[hold anchor="hero" image="~background"][heading ~title][/hold]` it lists `/template/page-home/hero/background` as an image and `/template/page-home/hero/title` as a text, the same keys the drawing reads.

**The rest of the API.** `components( $appData )` answers the clean schemas by name, in the order they were registered - an attribute whose options are a method carries the answer of the method as `options` and `optionLabels` - and `containers()` which names are containers (those that have `offers`), as `\Nino\Markup::parse()` is told them. `version( $appData )` is the sha1 of the schemas: what a tree kept in a file depends on. `escape()` escapes a value for html. `validate( $name, $schema )` answers the clean schema or what is wrong with it as a string; `addComponent()` ends the request with `\Nino\Runtime::fail()` on it - and on a component with neither a renderer nor a template - and registers nothing.

**What is refused.** A schema is, with the reason in the message, when
- the name is no slug, is longer than 40 characters, or is `page` or `flow`, or the schema is no array;
- a key of the schema or of an attribute is none of those above - nothing unknown is left out;
- `label` is empty or no text or map; `group`, `in`, `offers`, `looks` or the words in them are none, or a place is named twice; `once` is no bool;
- `source` or `preview` is none of its words, `format` stands with a source that is no text or is none of its words, `children` is anything but `'nodes'`;
- an attribute named `format` stands on a component whose source is no text, is no choice, has options that are a method or are none of `plain`, `inline`, `lines` and `blocks`, or has a default that is not the `format` of the schema where the schema names one - without it, the default is the format of the clean schema;
- an attribute has no `default`, an unknown `type`, a name that is no lowerCamel identifier or that is reserved, a `choice` without options, with a repeated option, with a default outside them or with options that are no words where they are classes, an `int` with a bound that is no integer, `min` above `max` or a default outside them, a `bool` whose default is no bool, a `string`, `link` or `image` whose default is no string, an `id` whose default is no word or longer than 64 characters, a `class` that is no bool or is `true` on a type that makes no class, a `responsive` that is not on a choice that is a class, `options`, `min` or `max` on another type, or an `input` its type has not;
- an attribute is named `id` and is not of the type `id`, or a second attribute is;
- a `template` is no string, is longer than 65 536 bytes or has a null byte;
- an `icon` is no string (a name the table has not is no reason: the neutral icon stands for it).

### A feature's components

A feature brings components of this register in folders, so that the kernel reads and checks them, writes down what it found, and registers them in every request before the `init()` of any module runs:

```
<Feature>/
	feature.php                      the manifest; its keys components and stacks are not read
	<Feature>.php                    the class: init(), the renderers component<Name>(), the methods that answer the options of an attribute
	components/<name>/component.php  returns the schema; the name of the folder is the name of the component
	components/<name>/template.tpl   the template, where the schema names none
	groups/<group>/group.php         returns the words of the group and its tokens
	groups/<group>/part/part.css     the standard part of the group; the first :root rule of it holds the default of each token
	groups/<group>/demo.tpl          a piece of a page that shows what the tokens of the group do
```

The kernel does this for each feature that is listed in `/nino/modules` and has a folder `components/`, a feature of `features/` (`\Nino\Features::registerComponents()`, asked by `\Nino\init()`). The folder of a component is a slug; its `component.php` returns what `addComponent()` takes, with the `template.tpl` beside it as its template where the schema names none: the markup is the schema's own or the `template.tpl` beside the file, and a schema that names another file as its template is refused, since a file the stamp does not list would change unseen. The schema is checked by `validate()` with the key and the directory of the feature, and a component of a feature **names its `group`**, which has a folder `groups/<group>/` with a `group.php` that is accepted. The renderer of a component is `[ \Nino\Modules\<Feature>, 'component'. <Name> ]`, the name in studly caps, where the class has that method; a component with neither that method nor a template - or one that draws what it holds and has no renderer - is said once in a request and left out. A manifest that has the keys `components` or `stacks` is a valid manifest: the keys are not read, the names they declare are registered nowhere, and the Features panel says so (`\Nino\Features::componentProblems()`).

**A group** is `groups/<group>/group.php`, which returns `[ 'label' => text or map, 'tokens' => ... ]`. A token is `'<component>.<name>' => [ 'token' => '--<component>-<name>', 'label' => text or map, 'kind' => one of the kinds ]`, of a component of the group, at most 24 for a component. `\Nino\Components::validateGroup()` checks it; a key of a group or of a token that is none is refused with a sentence. The **kind** says what a theme may set the token to, how a tool offers it and which factor of the brand it follows:

| Kind | A value is | Written to the css as |
| --- | --- | --- |
| `space`, `text`, `length` | `N%` (1 to 1000, two decimals at most) - a share of the default of the token - or a length of its own: a number with `rem`, `px`, `em`, `ch`, `vw` or `vh`, or `0`; a `length` that says `signed` takes a minus on a length of its own as well (`-0.02em`). No `calc()`, no `var()`, no `min()` | `N%` is `calc( ( <default> ) * <N / 100> )`; a `rem`, `px`, `ch`, `vw` or `vh` length of a `space` is `calc( <length> * var(--brand-scale-space) )`, of a `text` with `--brand-scale-text`; `em`, which follows the size of the text already, `0` (written `0px`) and every length of a `length`, a signed one too, as it is given |
| `number` | a number from `min` to `max` on the grid of `step` counted from `min` - the keys `min`, `max` and `step` of the token, numbers with `min` below `max` and `step` above 0 | as it is given |
| `time` | a number with `s` or `ms` | as it is given |
| `choice` | one of the words of `options`, a map of 2 to 12 words (lower case letters, digits and hyphens, starting with a letter) to their labels | as it is given |
| `colour` | `ink`, `ink-quiet`, `accent`, `second`, `line` or `ground` | `var(--brand-<word>)`, and under every ground as well, see below |
| `font` | `title`, `text`, `button` or `mono` | `var(--brand-font-<word>)` |
| `gradient` | `none`, `gradient-1` or `gradient-2` (`\Nino\Components::GRADIENTS`) - the gradients of the page. A token of the kind says no key but `token`, `label` and `kind`, and its default is `none` | `none`, or `var(--page-gradient-<n>)`, and beside it the writing that is readable on it, see below |

**A gradient and the writing on it.** A token of the kind `gradient` is a ground a component paints itself: `--button-gradient: none` is its default, and a part reads it as the picture of its ground. The writing that stands on a gradient is another colour than the writing of the page, and a custom property cannot work it out of the value, so that `\Nino\Components::siblings( array $token, string $value ): array` answers the custom properties that are written beside the token for a value, property to text: `--<token>-on` is `var(--page-gradient-<n>-on)` for a gradient - the writing on the gradient as the page has it, so that a gradient that is off takes the writing with it - and `initial` for `none` (a custom property is inherited, so that a token set to `none` by a look or an addition that left `-on` out would keep the writing of the gradient from `:root`; `initial` gives the part its fallback, `var(--button-gradient-on, var(--brand-on-accent))`). Every other kind answers an empty list. A tool that sets a token - the Theme feature does, for a theme and for a look or an addition of a component - writes the properties of `siblings()` next to the one of `written()`, with the same selector; a part reads `--<token>-on` with a fallback. The switch of a page gradient writes its writing as well: its entry in `PAGE` says `'beside'`, the property `--page-gradient-<n>-on` and the writing `var(--brand-on-gradient-<n>)`, and `siblings()` answers it for the value of the switch, `initial` where the switch is `none`. A brand that sets `--brand-gradient-<n>-off: none` writes `--page-gradient-<n>-on: initial` beside it, since its no never reaches a custom property that reads the writing. A ground `gradient-<n>` reads `--brand-on-gradient-<n>`, the writing on the colour it starts on.

**A signed length.** A token of the kind `length` may say `'signed' => true` (the key is `true` or it is left out, and no other kind has it): the letter spacing of a title is a length that goes below 0. With it `validValue()` takes a fixed length with a leading minus - `-0.02em`, `-1px`, in any unit of the list - and `validForm()` takes the form of it, so that a theme whose `part.json` holds one is not refused; `written()` writes it as it is given, a length has no factor of the brand. A minus zero is no value, with a unit or without (`-0`, `-0px`, `-0.0em`), and a share is never negative (`-5%`). Without `signed` a minus is refused: a radius or a line has none.

**The factor of the brand on a fixed length.** The factor puts a fixed value of a `space` or a `text` in step with the setting of the customer: `rem`, `px`, `ch`, `vw` and `vh` get it, so that `4vw` as a space is `calc( 4vw * var(--brand-scale-space) )` and grows with the room the customer chose. `em` does not, since it is the size of the text and follows that already. A `length` has no factor (its share and its fixed value are written as they are).

**A colour under the grounds.** A custom property that reads a role - `--section-title-color: var(--brand-ink)` - is worked out where it is set, and a ground sets the roles anew on the element that has it. A token of the kind `colour` that is set on `:root` alone would keep the ink of `:root` inside a section with a ground (a title on `primary` would stay dark on the dark blue). So the kernel sets every such token under every ground as well: `\Nino\Components::GROUNDED` is the selector `:where( [class*="--ground-"] )`, the classes `<name>--ground-<word>` of the contract of the grounds below, which carry no weight of their own. When the style bundle is built with the parts, a rule `GROUNDED { --<token>: <default>; }` with a line for each token of the kind `colour` of a group of a feature that is switched on, with the default of the first `:root` rule of its part, follows the last part in the layer `nino.components`, in front of the theme and the project (`\Nino\Components::groundedRule()`, put in by `\Nino\Modules\Assets`, and part of the stamp of the bundle). Each ground works the token out with its own roles, nested grounds and the header and footer included, and whoever sets the value of a token of the kind `colour`, a theme, writes it on `:root` and on `\Nino\Components::GROUNDED`, in the layer `nino.theme`: written on `:root` alone it loses to the default this rule sets under a ground. Where no group has a token of the kind `colour` there is no rule and the bundle is the one it is without. `font` needs none: no ground sets a font.

**The default of a token is written once, in the css.** `group.php` does not name it: the kernel reads the first `:root` rule of the group's own `groups/<group>/part/part.css` when it registers the group, and the line of each declared token in it - the text after the colon, in one line, without the semicolon - is the `default` of the token. Comments before or inside the rule are not read; a token written twice in the rule has the last line, as css has it; only the first `:root` rule counts - a token set in a second one, on a class or in a media rule has no line. A token that has no line, a group that has tokens and no `part.css`, and - for a group that has tokens - a `part.css` that cannot be read (as a file or as css) or is longer than 262 144 bytes refuse the group with a sentence, and its components with it; a group with no tokens needs none. A leading byte order mark is skipped and `:ROOT` is `:root`, as css has it. The file is read whether the part keeps the rule of mixing or not, and whether a hook puts another part in its place: the default is what the file of the group says. A default is written into the css as it is, so it is held to a shape: not empty, at most 120 characters of letters, digits, spaces and `. , % ( ) + * / # -`, every bracket closed, no comment, no `url(`, and to its kind - a `choice` has one of its options, a `colour` `var(--brand-<role>)` of a word of `\Nino\Components::COLOURS` or `var(--brand-on-accent)`, the writing on the accent that a filled button has before a theme sets its fill, a `font` `var(--brand-font-<word>)`, a `time` a time, a `number` a number of its grid or one `var(--page-...)` of a token of the page that is a number (`var(--page-weight-title)`); a `space`, a `text` and a `length` have the shape alone. What does not hold refuses the group, even where its part is refused for the rule of mixing. A default of a `space`, a `text` or a `length` has its unit - `0px`, not `0`, since a bare `0` is no length inside a `calc()` or a `min()` - and the group is refused with a sentence where it has none. A share (`N%`) of a default that is a bare number is no value either, and a length of its own is the way there; `written()` writes a `0` that a theme sets as `0px`. A token that a later `:root` rule of the part - on the top level or in a `@media` or `@supports` rule - sets it too refuses the group: the page would show that value, and the default is the line of the first rule. Write a token the way a part reads it - `--section-wrap-space: var(--page-space-5);` - and a colour or a font as the custom property the kind writes (`var(--brand-ink)`, `var(--brand-font-text)`).

`\Nino\Components::validValue( array $token, mixed $value ): bool` says whether a text is a value of a token - of a token as `groups()` gives it, with its `default`, or of an entry of the list of the page - and `\Nino\Components::written( array $token, string $value ): string` is the text for the css; it throws an `\InvalidArgumentException` for a value `validValue()` refuses, so that a caller asks the first. A tool that sets a token, as a theme does, checks and writes with these two and nothing of its own. **The tokens of the page** are the list `\Nino\Components::PAGE`: for each of the 30 tokens of the page its `kind`, its `label` - a path of the texts of the workbench, in `_admin/text/<locale>.php`, which `\Nino\Features::localized()` reads - and its `value`, which is the value `Nino.css` gives it before the factor of the brand; a suite holds `Nino.css` and the list to each other. `\Nino\Components::page( array &$appData ): array` is that list and, behind it, the tokens that the features that are on name under `page` in their manifests (`--page-<key>-<name>`, each with the key of its feature under `feature`, [Tokens of the page](features.md#tokens-of-the-page)); a tool that lists or sets the tokens of the page of a site asks `page()`, and `PAGE` is for what only the kernel's own tokens are meant, as the tokens `Nino.css` reads. `\Nino\Components::PAGE_NAMES` lists every `--page-*` that `Nino.css` declares, which no token of a feature may be. A token of the kind `choice` of the page, `--page-field-fill`, has `options` as a token of a group has: its words, each with the path of its label. **The two gradients of the page** are eight of the 30: for each, a switch and the three numbers of its shape. The angle (`min` 0, `max` 360, `step` 1, `value` 135) and the beginning and the end of the colours along it (0 to 100, `value` 0 and 100) are tokens of the kind `number`, and `Nino.css` has them with no unit (`--page-gradient-1-angle: 135;`, the unit is put on in `calc()` where the gradient is worked out), so that a theme sets `135` and not `135deg`. The switch is a `choice` of `initial` (on) and `none` (off). It stands in the list under the key `--page-gradient-<n>`, which is the gradient that `Nino.css` works out, and its entry says `'token' => '--page-gradient-<n>-off'`: an entry says `token` where the custom property it sets is not its key, and the switch sets the property that the gradient reads - `Nino.css` has `--page-gradient-<n>-off: initial` on `:root`, which is the same as not setting it, and a theme that sets `none` there turns the gradient off - and never the gradient itself. A tool that walks the list reads `$entry['token'] ?? $key` for the property of an entry (the name of the token in a theme is `page.gradient-<n>` for the switch, whatever the property is). A token cannot be worked out of itself - `--x: calc( var(--x) * 1.5 )` is no value - which is why the list holds the value. `written()` writes the factor of the brand once for a token of the page: a share of a `space` or a `text` is `calc( ( <value> ) * <N / 100> * var(--brand-scale-space or text) )`, and a fixed `rem`, `px`, `ch`, `vw` or `vh` length gets it as it does for a token of a group (`em` does not). `--page-gutter` and `--page-scroll-pad` read `--page-space-3`, which has the factor in it, and a share of them is a share of that with no second factor. A group and a component name belong to **one feature**: what a feature registered first is not another's to take - the second is said once in a request with both names, and goes on without it (a component of a group that is refused goes with it). A feature is registered after the features it requires and otherwise in the order of `/nino/modules` (`\Nino\Features::ordered()`), so that a name that a feature it stands on holds stays its own whatever order a project switched them on in. `\Nino\Components::groups( $appData )` answers `group => [ 'feature', 'label', 'tokens', 'part', 'demo', 'components' ]` in the order they were registered, each token with its `default` last.

**The demo** of a group is its `demo.tpl`: a short piece of a page in HTML+ that shows what the tokens of the group do, for a screen that lets a person turn them and wants something to look at while they do. The group answers it as `demo`, the text of the file, `''` where it has none. The kernel brings no route and no page for it: whoever shows it draws it with `\Nino\Html::renderSource( $appData, $demo )` into a page that has the style bundle, and the tokens that a theme set are the ones the page has. A demo is made of components - those of its feature and of the features it stands on: the ones its manifest `requires` that are on, and those they require - and of texts of its own written in the file: `[section-title text="A title"]`, and for a text with paragraphs `[text text="<p>One</p><p>Two</p>"]`. It reads nothing of the project: no `[[` in it (a textfill, or a fixed text that would fill one in), no source that is a key, `~name` or `.field`, and no value of an attribute that begins with `~`, `/` or `.`, which a text, a link or a picture would read as a reference. A picture is one that the kernel brings: `\Nino\Images::PLACEHOLDERS` names two, `/nino/placeholder/landscape` (800 x 600) and `/nino/placeholder/mark` (160 x 160), which `\Nino\Images::picture()` answers as a vector picture in a `data:` address whatever slots the project has, so that `[image /nino/placeholder/landscape decorative]` and `[header-logo light="/nino/placeholder/mark" dark="/nino/placeholder/mark" href="#"]` draw one. Elements are the kernel's as well: `\Nino\Elements::PLACEHOLDERS` names one type of elements, `/_placeholder`, a type file in the constant - the fields `title`, `text`, `image` (of the type `image`, each element holding `/nino/placeholder/landscape`), `date` (an ISO date), `price` (a number) and `link` (a string), none of them per language, and six elements that differ in the length of their texts and in the order of every field that sorts. Where a call names it - `[collection-list /_placeholder sort="title" limit="3"]` - the demo may loop it, and a child of that call may read the fields of the round with a source or a value that is a dot and the name of a field - `[table-cell .price]`, `[text text=".title"]` - and no other field and nothing outside the loop. `\Nino\Elements::getElementModel()`, `queryElements()`, `getElement()` and so `\Nino\Modules\Elements::queryLoop()` answer it from the constant, with sort, offset, limit and query as they answer a type of the project, whatever types the project has; no write knows it (they refuse it and say so in the log), a file of the project of that name is never read, the workbench lists it as no type, and its name - it begins with an underscore, where the name of a type of the project begins with a letter - is none the workbench or a feature's seed takes. A demo should show every token of its group at work and every value of the choice a token hangs on - the gaps of a row, the sizes of a button, the look card of a column - and call every component of the group once: two sections and a row of cards for a group of sections, every tone and size for a group of buttons. What a component of Basis reads from the project by itself is the project's all the same: the menus in the demos of the header and of the foot, and the name of the company in the line of the copyright.

The demo is read like a template of the feature (`\Nino\Components::demoProblem()` asks what is wrong with it): a file of the folder, not a link, at most 65 536 bytes, utf-8 with no null byte, and read as HTML+ with no note - every call closed, no stray end, nothing deeper than sixteen levels. One that breaks this - or that calls a component that is registered for none of its own feature and the features it stands on - the name of an empty folder, of a component that was left out, of one that a feature it does not stand on has - is said once in a request with the group and the reason, and the group has no demo (`''`): its tokens, its part and its components are the feature's all the same.

**What a part may overrule.** A part - the standard part of a group, or one a hook puts in its place - works with what the register holds and is checked by `partProblems()` for nothing more than the rule of mixing. It reads and sets the tokens of its own components, as it reads the tokens of the page and of the brand; and through `/nino/components/looks` it may add looks to its components and choose their standard - the looks the schema names stay in the list, in front, whatever a callback answers. The values a theme gives the tokens of a group are the `tokens` of its `part.json`, each held to its token by `validValue()`.

**A ground** is the one attribute whose name is the kernel's, like the look: a component of a feature that has an attribute `ground` makes it a choice among `none`, `base`, `alt`, `tint`, `primary`, `dark`, `gradient-1` and `gradient-2` (or part of them), or `\Nino\Features::readComponents()` refuses it. The register writes it as the class `<name>--ground-<word>`, and `Nino.css` answers that class, the same for every component, so that a part never has to know what it stands on: it names the roles `--brand-ground`, `--brand-ink` and the rest for what stands on it. `base` is the roles of the page, `alt` and `tint` take `--brand-ground-alt` and `--brand-ground-tint` as the ground, `dark` sets `color-scheme: dark`, which turns every `light-dark()` pair of the palette at once, `primary` takes the ground, the ink and the accent from `--brand-color-1` and `--brand-on-color-1`, and `gradient-1` and `gradient-2` draw the gradient of the brand, `--page-gradient-1` from colour 1 to colour 2 and `--page-gradient-2` the other way, on the ground of its first colour and with the writing of that colour (`--brand-on-color-1`, `--brand-on-color-2`; white where the brand has no entry), the same in a light and a dark page. The two gradients also set `--brand-ground-fill` to `transparent`, which every other ground that paints resets: a part that stands on a gradient with no ground of its own paints `var(--brand-ground-fill, var(--brand-ground))` and lets the gradient show through. A ground with a picture in it - a component with a child `<wrap>-image`, which `header-wrap`, `footer-wrap` and `section-wrap` draw - is the dark page whatever the word (`none` included): the roles of the palette and `color-scheme: dark`, the ground of `alt` and `tint` kept, so that `primary` too has the ink of the dark page on the veil and never the colour written on the first colour of the brand. The line (`--brand-line`) there is the quiet ink, which keeps a border 3 : 1 over any picture, and it is so for a wrap that says no ground as well. The selectors meet the word whole - at the end of the value of `class` or before the next class - so that `--ground-alt` is not `--ground-alternative`. A button on a dark section is right because it reads `--brand-ground`, `--brand-ink` and `--brand-accent` and nothing else.

**`Nino.css`** is the reset and the common denominator of every page, and the whole of it is the layer `nino.reset`: the tokens below, the contract of the grounds, the elements at rest, `.nino-sr-only` for what only a screen reader hears, `.nino-richtext` for a text that keeps its paragraphs and lists, and an article in `main` for the pages of the kernel's modules. It draws no component and sets no type of a page - outside such an article, headings are the size of the text and lists have no marks - and that is meant: the look of a page is a feature's or the project's. `body` is a column, so that the foot of a short page stands at the bottom; a project that needs the block flow of its own markup says `body { display: block }`. The tokens are the contract a standard part reads, and a part reads these and no others of the page:

| Tokens | Hold |
| --- | --- |
| `--brand-scheme` | the mode of the page, `light dark` for the visitor's own, `light` or `dark`; `color-scheme` is set from it |
| `--brand-color-1`, `--brand-color-2`, `--brand-on-color-1`, `--brand-on-color-2` | the two colours of the brand and the colour written on each |
| `--brand-font-title`, `--brand-font-text`, `--brand-font-button`, `--brand-font-mono` | the fonts of the titles, of the text, of the buttons and the monospaced font of code and figures; the text and the buttons follow the title, the monospaced font does not |
| `--brand-ground-base`, `--brand-ground-alt`, `--brand-ground-tint`, `--brand-ink-base`, `--brand-ink-quiet-base`, `--brand-line-base`, `--brand-accent-base`, `--brand-on-accent-base` | the palette worked out of the colours, a `light-dark()` pair each |
| `--brand-second-base`, `--brand-on-second-base` | the second colour as a thing that stands on a ground, a `light-dark()` pair: `--brand-color-2` and its writing on a light page, on a dark page the colour lightened by a half with white and dark writing; a brand with one colour sets `--brand-color-2` and `--brand-on-color-2` to `initial` and has 35 % of the first colour mixed with the ink (`--brand-second-from-1`) under white writing, which holds 4.5 : 1 for every first colour; a brand that writes its colours by hand chooses a first colour that reads on white, since the accent is that colour in a light page |
| `--brand-ground`, `--brand-ink`, `--brand-ink-quiet`, `--brand-line`, `--brand-accent`, `--brand-on-accent`, `--brand-second`, `--brand-on-second` | the roles: what the ground is and what is written on it, the quiet ink, the line, the accent and what is written on it. Each points at the palette, a ground names them again, and a part reads these |
| `--brand-scale-size`, `--brand-scale-text`, `--brand-scale-space` | three factors, `1` by default and set only by the feature Design: the size of the root is `--page-size` times the first, each `--page-text-N` is its value times the second, `--page-space-1` its value times the third, and `--page-space-2` to `-6` follow `--page-space-1` |
| `--page-size`, `--page-width`, `--page-gutter`, `--page-leading`, `--page-radius`, `--page-line`, `--page-motion`, `--page-scroll-pad` | the size of the text, the width of the page, the room kept at each side of a column (`--page-space-3`), the leading, the radius of a corner, the width of a line, the duration of a movement (`0s` on every element for a visitor who asked for less motion, whatever a theme, a look of the page or the project sets: the rule stands outside of the layers) and how far a focused element is kept from the top of the window, for a bar that stands there (`calc( 3rem + 2 * var(--page-space-3) )`, so it grows with the room) |
| `--page-field-radius`, `--page-field-line`, `--page-field-height`, `--page-field-fill` | how a field looks - an input, a select and a text area, not a button: the radius of its corners (`--page-radius`), the width of its line (`--page-line`), its least height (`2.75rem`, the least target for a finger and the keyboard: a smaller value is taken and the field keeps 2.75rem) and its fill, `ground`, `tint`, `ink` or `none` (only a line below it). The form of the kernel, `.nino-form`, reads all four; the fill by a style query, so that it is set on the form or on an element above it |
| `--page-space-1` to `--page-space-6`, `--page-space-spread`, `--page-text-1` to `--page-text-6` | the scale of the room and of the type. Space 1 is `.25rem` and the multiplier `--page-space-spread` is `1`; space 2 to 6 stand in the fixed ratios 2 : 4 : 6 : 10 : 16 to space 1, each `calc( var(--page-space-1) * ( 1 + <ratio - 1> * var(--page-space-spread) ) )` with the ratio - 1 of 1, 3, 5, 9 and 15, so that a multiplier of 1 gives `.5rem` to `4rem`. Only space 1 and the multiplier are tokens of the page (`\Nino\Components::PAGE`); the type runs from `.875rem` to a fluid `3.5rem` at the top |
| `--page-weight-title`, `--page-weight-text` | the weight of the headings and of the name of a logo (`700`) and of the text (`400`) |
| `--brand-gradient-1-from`, `--brand-gradient-1-to`, `--brand-gradient-2-from`, `--brand-gradient-2-to`, `--brand-on-gradient-1`, `--brand-on-gradient-2`, `--brand-gradient-1-under`, `--brand-gradient-2-under` | the colours of the two gradients of the brand: gradient 1 runs from `--brand-color-1` to `--brand-color-2`, gradient 2 the other way (a brand with one colour has `--brand-second-from-1` for the second); the writing on each (`--brand-on-color-1`, `--brand-on-color-2`) and the plain colour that stands under it. They hold the same in a light and a dark page, with no `light-dark()` |
| `--brand-gradient-1-off`, `--brand-gradient-2-off` | not in the file: a brand that sets one of them to `none` has no such gradient, and its no wins over the page's. It writes `--page-gradient-<n>-on: initial` beside it |
| `--page-gradient-1-angle`, `--page-gradient-1-start`, `--page-gradient-1-end`, `--page-gradient-2-angle`, `--page-gradient-2-start`, `--page-gradient-2-end` | the shape of each gradient as numbers with no unit: the angle in degrees (`135`) and where the first colour starts and the second ends, in percent (`0` and `100`) |
| `--page-gradient-1`, `--page-gradient-2` | the finished value, `linear-gradient()` of the shape and the colours, which a ground of the same word and a part that wants a gradient read; `none` when the brand or the page sets `-off` to `none`. The shape and the `-off` words act at `:root` only, not on a section. The values are worked out in the reset; they are keys of `\Nino\Components::PAGE`, whose entries set the switch and the shape, and no theme sets the value itself |
| `--page-gradient-1-off`, `--page-gradient-2-off` | `initial`: the switch of each gradient, `none` where a theme or a look of the page turns it off. Set by the entry `--page-gradient-<n>` of `PAGE` (its `'token'`) |
| `--page-gradient-1-on`, `--page-gradient-2-on` | the writing on the finished value, `var(--brand-on-gradient-<n>)`; the switch sets it to `initial` where the gradient is off, so that a token of a component whose `-on` reads it falls back. No token of `PAGE` |
| `--page-bleed` | `1` on the first child of a component that has the attribute `bleed` and `0` on everything inside that child, set by the reset and nowhere else: what draws a corner of its own leaves it out, as the figure of the picture does with `--image--corner: calc( var(--image-radius) * ( 1 - var(--page-bleed, 0) ) )`, so that the edge of the component is the corner |

**The list is frozen for 2.x:** a token, an attribute and a look of a component of a feature of the catalogue keeps its name and its meaning, and within 2.x a name is only added. The attributes a component never declares itself are `value`, `source`, `content`, `class`, `text`, `look`, `lang`, `block` and `variant`, and the keys of a schema are those of the table of the schema in [The Register of Components](#the-register-of-components). `block` and `variant` are the marks a tool writes at the root of a block it puts into a page ([Blocks](#blocks)): `\Nino\Components::check()` takes them on a call of the top level whose schema says `block`, the drawing never writes them, and on any other call they are an attribute the schema does not name. Nothing reads `variant` as a look. A part reads for what stands *on* something - writing, line, accent, a button - the roles, and the palette (`--brand-ground-alt` and the rest of the `-base` names) only for the surface it paints itself where it has no attribute `ground`, as a footer does; the roles turn with a ground, the palette does not. The tokens a feature declares are each a token of its component with a kind, and the value without a theme is what the part sets in `:root`; the tokens of the feature Basis are listed in its handbook.

**A fixed step is a factor on the token of the same size.** A step of a component - `gap="0"` to `"4"` of a row, say - is 0, a half, one, one and a half or two and a half times its token, so that a theme that sets a token sets every fixed step with it (the steps of the components of Basis are in its handbook), and the steps never change their order, for a token larger than 0. The factors are the contract; the tokens that carry them in a part (in Basis `--section-row--f`, `--section-row--space`, `--section-col--f`, `--section-col--inset`, `--image--corner`, `--image--f`) are not: the name of such a helper has two hyphens after the component, which no token a group declares can have, and a part of a theme does not calculate with them. The sizes `s` and `l` of `text` and `button` are tokens of their own (`--text-size-s`, `--button-size-l`), whose defaults hold the factor on the token of the size; the sizes of `section-title` and the widths `narrow` and `wide` of `section-row` are tokens whose defaults read the page. The other fixed steps follow the page and no token: `spacer size`, `section-wrap height` and `footer-col size`.

**For the author of a theme:** a part should calculate with the tokens of the page and of its group - `calc( var(--page-space-4) * 1.5 )` - and not write a fixed value such as `1.5rem` where the page has a token for it; a fixed value beats the fixed steps of the components, which only multiply the token. This is a recommendation and no check: what a theme writes in its own part is the author's to answer for. `bleed` is a bool, and a component of a feature that gives the attribute another type is refused by `\Nino\Features::readComponents()`; its token is `--page-bleed`.

A project turns them in its `assets/style.css`, `:root { --brand-color-1: #0a7d5a; }`, which is a later layer and so overrules `Nino.css` whatever the selector says. A part writes a token without a fallback, `var( --page-space-2 )`: the token is there, or the kernel is older than the feature's floor. The one exception is `--page-bleed`, which is set on the first child of a component with `bleed` only and is read as `var( --page-bleed, 0 )`.

**The layers of the style bundle.** The first rule of every stylesheet bundle of the site is `@layer nino.reset, nino.components, nino.theme, project;` (`\Nino\Modules\Assets::LAYERS`), and the bundle puts each file in one of the four: `Nino.css` is `nino.reset` and holds that layer itself; the standard part of every group and the stylesheet of every feature and module are `nino.components`; the project's `assets/theme.css` - a file of its own, none is delivered - is `nino.theme`; every other file of its `assets/`, `style.css` among them, is `project`. A rule in a later layer overrules a rule in an earlier one whatever the selectors say: a rule of the project overrules a part with a plain selector (`.button { border-radius: 0 }`), and a part needs no heavier selector to stand against the reset. A part never writes a layer, the bundle does ([Assets](features.md#assets)), and `partProblems()` refuses `@layer` in one.

**The standard part** of a group is its `part/part.css`: the default look of its components, which `\Nino\Features::registerParts()` puts into the style bundle of the site in the layer `nino.components` ([Assets](features.md#assets)). Before it does, it asks the hook `/nino/components/parts` with `[ 'group' => 'section', 'feature' => 'basis', 'css' => '/features/Basis/groups/section/part/part.css' ]`: a callback that answers another `css` replaces the part, and `''` leaves the group without one. The other part is a stylesheet that is there below a feature, written as a path of the bundle: `/features/<Name>/...css`; a file of the project, of the private tree or of no feature is none, and an answer that is none of these is said once and the standard part stands. The hook is asked behind the `init()` of the modules, which is where a callback is registered. A standard part keeps the **rule of mixing**. It is read as css - comments, strings with their escapes, blocks - and not searched for patterns: it has no backslash outside a string (no name, selector or function is spelt with an escape); each of its selectors has a class of the components of its group - the name, or the name, a hyphen and more - or is `:root`, so that a selector of a type, `*`, an id, a class of another component or an attribute selector on `class` stands only behind such a class; it reads only `--brand-...`, `--page-...` and the tokens of its own components (`--<component>-...`), and sets only the latter, in `:root` as well; and it has no `!important` (whatever stands between the `!` and the word), no `@import`, `@layer`, `@namespace`, `@charset` or `@property`, and nothing that loads from outside or takes a picture from another element: `url()`, `image()`, `image-set()`, `-webkit-image-set()`, `src()`, `element()` or `cross-fade()`, in any case. A part that cannot be read - a string or a comment that is never closed, braces that do not balance, nesting deeper than 16 - is refused as well, and so is one longer than 262 144 bytes. `\Nino\Components::partProblems( $css, $components )` answers what a part does against it, one sentence each, and the kernel asks it when it reads the folders: a part that breaks the rule is said and left out of the bundle, while the group and its components are the feature's all the same. A feature's own suite asks it of every part it ships.

**What a request reads.** The checked schemas of a feature are kept in `private/data/cache/register/<key>.php`, written by `\Nino\Filesystem::putFileContent()` from the result of the reading and nothing else: php that holds the data of the schemas and groups, the kernel version it was written for and a stamp - the size and the modification time of each `component.php`, `template.tpl`, `group.php`, `part.css` and `demo.tpl`, with the lists of what the folders hold and the names of the components of the features the feature requires, which its demos are read against. A request that finds the stamp as it was registers from the file and **includes no `component.php` and no `group.php`**; where a file changed, came or went, or the kernel is another, it reads the folders and writes the file. The comparison has the limit the trees have: a file of the same size written within the second of the one before it, by a tool that does not set the time, is not seen until it changes once more or the folder is emptied. Nothing is stored while anything of the folders is refused - a schema, a group or a standard part that breaks the rule of mixing - so that a feature that is wrong is read, and said, at every request until it is mended; a part the check refuses switches the cache off for that feature. The file is never the truth and never a reason for a message: a folder that cannot be written, a file that is none of the shape or has no right to be there, is a feature that is read at every request. The folder is emptied by `\Nino\Html::dropTrees()`, is no part of a backup, and `'/nino/markup/cache' => false` turns it off like the trees of the templates: the folders are read at every request and nothing is written. The kernel version is part of what the file says, and in a kernel taken from git it does not change: the number of the form of a group (`\Nino\Components::FORM`) is part of the stamp, so that a file written for another form of the groups is not taken, while where the form that `validate()` answers changes, a file written before keeps being taken until the folder is emptied - the limit the trees have. Measured on one machine (medians of 400): 20 schemas in 6 groups register from the file in 0.09 ms with opcache and in 0.4 ms without, since php then parses the file at every request; reading, checking and registering them from the folders takes 0.5 to 0.9 ms with opcache and 1.0 ms without.

**What is included.** `component.php` and `group.php` are php of the feature, like its `feature.php`, and are included for a feature that is on: by the request that reads the folders and by the Features panel for the feature it lists as on - never for a feature that is off. They are read inside a closure, what they print is dropped, what they throw is the reason the component is refused. Nothing in the folders is a link: a folder, a `component.php`, a `template.tpl`, a `group.php`, a `part.css` or a `demo.tpl` whose real path is not the one it is written under is refused, since what is read goes into the register, the bundle that is served and the demo that a panel draws. A folder of `components/` whose name is no slug is refused with nothing of it included; a template named by the schema is a file of the folder of the feature (`validate()` reads no path that leaves it). `\Nino\Features::readComponents( $dir, $key )` answers `[ 'components', 'groups', 'rejected' ]` (a group is `[ 'label', 'tokens', 'part', 'demo' ]`) with a sentence for everything it refused (or the sentence alone where the folders cannot be read), and `componentProblems( $appData, $key )` those sentences, and the ones for what another feature owns, for the Features panel.

**The feature Basis** is a feature of the catalogue and its folders are the pattern to copy: its components stand in groups, each group with its standard part. It is switched on in the Features panel, which lists `\Nino\Modules\Basis` in `/nino/modules` (`\Nino\Features::activate( $appData, 'basis' )`) and puts the three words of its menus into the texts of the project. Where it is off or not installed its names - `section-wrap`, `text`, `button` and the rest - are names nobody registered: they draw nothing, nor what stands between their tags, and the log says so once. The examples of this manual that write a page in components use those of Basis as their example. The table of its components is in [the feature Basis](features.md#the-feature-basis).

### Blocks

A block is a piece of a page that a tool puts in: a hero, a picture beside a text, the header of every page. It is data and has no code - a folder `blocks/<key>/` with `block.json` (the name and the description in every language, the `category` - `intro`, `content`, `trust`, `offer`, `action`, `contact`, `header` or `footer` -, the `rank`, the `images` and, optional, the `label`, the `variants`, the `standard`, `hidden`, `unlisted` and `requires`), `block.tpl` (one call of a root - a component whose schema says `block` - with an `id`, made of components), optional `variants/<name>.tpl` (one more template of the block for each variant `block.json` names) and `text/<locale>.json`, one file for each language, `en_US` among them; a slot of `block.json` may have a picture of its own, `images/<slot>.svg`, `.webp`, `.png` or `.jpg` (at most 512 KB and 4 096 pixels on a side, a svg only where `\Nino\Images::cleanSvg()` takes it); a block may bring `parts/<group>/part.json` and `parts/<group>/looks/<component>.<look>.css`, the styles of its parts in the form of the parts of a theme. `\Nino\Blocks` reads the folders `blocks/` of every feature that is on - the feature Basis brings eight ([the feature Basis](features.md#the-feature-basis)) -, of the project (`private/blocks/`) and of the roots a callback of the hook `/nino/blocks` adds, by rank - the project 0, a feature 1, the hook 3: of two blocks of a key the one of the lower rank stays, and at one rank the first. The hook is handed a list and answers it with `[ 'dir' => '/absolute/path/to/a/folder/of/blocks', 'origin' => 'theme-name', 'label' => 'Theme name' ]` added - the `label`, a text or a locale => text map of at most 80 characters, is optional and is what a tool shows for the origin: where a theme puts its own (see [Packages](features.md#packages)). An entry that says `'first' => true` has the rank of the project, 0, so that its blocks are not put out by those of a feature; where it and the project bring one key the project stays, being listed first. A `first` that is anything but `true` is said once in the log and the entry is left out. A block of the project is checked as a block of the kernel is.

```php
$blocks = \Nino\Blocks::all( $appData );          // key => key, origin, label (of the origin), name and description (locale => text), category, rank, wrap, side, locales, features, missing, looks, form, standard, hidden, unlisted, requires, variants, images, pictures (slot => 'images/<file>')
$block  = \Nino\Blocks::get( $appData, 'hero-full' ); // the same, with tree, source, id, texts (locale => name => text) and slots - and each variant with its own tree, source, texts and slots
$why    = \Nino\Blocks::rejected( $appData );     // '<origin>/<folder>' => the reason, for what is not listed
$roots  = \Nino\Blocks::wraps( $appData );        // the components that are the root of a block: name => 'page', 'header' or 'footer'
$check  = \Nino\Blocks::validate( $appData, 'my-block', [ 'json' => $json, 'tpl' => $tpl, 'texts' => [ 'de_DE' => $de, 'en_US' => $en ], 'pictures' => [ 'background.png' => $bytes ] ] ); // the block, or the reason as a string
```

**What a block may be.** `validate()` is the rule for every block, the files of a folder and what a tool is about to write alike. A block that fails is left out of `all()`, said once in the log and named by `rejected()`.

- The folder is a slug (lower case letters, digits, hyphens), no other block has the key - the root of the lower rank wins: the project, then the features - of two that bring a key the one that [`\Nino\Features::winner()`](features.md#a-features-components) names: the one the other requires, else the one that stands first in `/nino/modules` - then the hook, so that the block of a feature that is on is put out by no feature behind it, and the project puts out any, a block of the project is not put out by a feature that is switched on later and a block that is put out says by whom in `rejected()` - and it is a folder of its own, no link. It holds `block.json`, `block.tpl`, `text/`, `images/` for the slots that have a picture and `variants/` for the variants, and nothing else; `text/` holds `<xx_XX>.json` and nothing else, and `variants/` holds `<name>.tpl` and nothing else, the name a slug as the key of a block is. A block may also have `parts/`: one to 16 folders, one for each group of parts, each with `part.json` (at most 16 KB) and, optional, `looks/` of at most 16 files `<component>.<look>.css` (at most 64 KB each), the names those of the parts of a theme (`\Nino\Packages::shape()`), no link, nothing else - not a `part.css`, which belongs to a theme. The kernel checks only this shape: nothing of `parts/` is read into the block, `validate()`, `all()` and `get()` know nothing of it and nothing is drawn from it; whoever takes the styles checks them, `\Nino\Packages::check()` on an import. A name that ends in `.php` (or `.phtml`, `.phar`, `.inc`) is code and refuses the block wherever it stands; a name that begins with a dot is the file system's and is not read.
- An address a link takes - written into the template or the text of a source a link reads - is one a link is drawn for: a page of the site (`page:/…`), a path, an anchor, `https:`, `http:`, `mailto:` or `tel:`. `\Nino\Components::address()` answers it for any tool that stores a link target.
- The json is an object of at most five levels and 16 KB, the keys of `block.json` are twelve (`name`, `description`, `category`, `rank`, `images`, `label`, `variants`, `standard`, `hidden`, `unlisted`, `requires` and `source`, the last where the block was taken from a theme: `{ theme, name, version }`, all three and nothing else, see [Packages](features.md#packages)), the name and the description have the languages of the texts and no other, and each language has the same names of texts. A text is words: no control character but a line break, no `<` or `>` and no `[[`, at most 600 characters.
- The template - `block.tpl` and each of `variants/` - is at most 16 KB, valid utf-8, read by `\Nino\Markup` with no note and written back byte for byte, and it is one call of a root - a component whose schema says `block`, which `\Nino\Blocks::wraps()` lists: the feature Basis names `section-wrap` for the page, `header-wrap` for the header and `footer-wrap` for the footer, and the kernel names none - whose `id` is at most 32 characters. The side the schema says is the `side` of the block - the root of every template of the block is of that one side -, and the `category` has to fit it: `header` for a block of a header root, `footer` for a block of a footer root and one of the other six for a block of a root of the page; any other pair is no block. It has no `[[`: a block reads no key of the project's. `\Nino\Components::check()` finds nothing against it - no name nobody registered - but a name that a feature which is off brings as `components/<name>/` - or that a feature which was removed had, see `\Nino\Features::remove()` - is a block that needs that feature: `all()` lists it with the keys in `missing` (`[]` for a block that can be put in), `get()` answers what `all()` does and none of the tree, source, texts and slots, and nothing of it is drawn or put in; a variant whose template needs such a feature is the one that is missing, with its own keys in its `missing`, and the block and its other variants stay what they are -, and so is a name nobody registered, or a root nobody registered, in a block that names a feature that is not installed in `requires` ([The key requires](#blocks)): that feature is in `missing` -, no call that has no schema, no `[html]`, no html between the calls, no component at a place that is not its own, no value outside what its attribute takes - but a look that the active mixture of the components does not have: the block names it (`looks`) and a tool says what it appears as - and no call that carries the attribute `block` or `variant`, which a tool writes at the root of a block it puts into a page: a template of a block has neither on any call.
- **Rule B6:** the id of a call inside the block begins with the id of the root and a hyphen (`cards-a` in `cards`). A tool that puts the block in makes the id of the root free and gives the ids inside the same new beginning.
- A source is `~name`, a picture of `\Nino\Images::PLACEHOLDERS` or the type of elements of `\Nino\Elements::PLACEHOLDERS` - below which `.field` is a field of its model - and nothing else: no text of the project, no slot of a page. The value of an attribute that begins like a source is held to the same - except that an attribute of a call that has no schema, which only a feature that is off brings, may read `~name` (its type is not known, and the words of such a call read the same names); `/…` and `.…` stay as they are there. A **frame** (a block whose root says the side `header` or `footer`, the category `header` or `footer`) may read more, in the first word of a call and nowhere else: a text key of the text store in the form a person gives one (`\Nino\Text::isGrammarKey()`, at most 200 bytes) under any of its four roots - `/template/`, `/project/`, `/feature/` and `/module/` - where the call's first word is a text, and the picture `/logo` or `/logo/dark` where the first word of a component whose schema says `logo` is an image (`footer-logo` of the feature Basis). So the standard footer of a site - `[footer-logo /logo]` and `[text /project/company/general/description]` - is a block. Only the form and the root are checked: a text that is not there is a text that is not there, drawn as a page draws it, since a package comes from another site. The block carries the key and never the text: no file of it, nor an export, holds what the site says, and what is drawn is what a page draws for the call, cleaned alike. **The responsibility is the developer's**: a frame can show ANY text of the site - the texts of the pages, one behind a password or not yet published among them, the mailbox the forms go to, the words of the features - on every page, and a frame of a package of another site can too, from the moment it is put in, and already in its tile and its preview in the workbench. A textfill is not where a secret is kept, and whoever puts a block on a site answers for what it shows. `\Nino\Blocks::reads( $block )` answers the keys a block reads - texts and logo, each once, sorted; always `[]` for a block of the page - for a tool to show before a block is put in (give it what `get()` answers: it reads the `side`). The prefixes are two constants, `Blocks::FRAME_TEXT_ALLOWED` and `FRAME_TEXT_EXCEPT` (empty); a prefix in the second closes it again, one line. An attribute, a loop, an element, `[html]`, a key of the configuration, the accounts, the session, `/nino`, `/_nino` and `/_admin`, and every source of a block of the pages stay refused. A tool that makes such a block the frame of a site keeps the source a source: the template is put in as it is written.
- The texts and the picture slots belong to the block and not to a template: each `~name` that a template of the block reads has a text in every language and, as a picture, a slot of `block.json`, and each text and each slot is read by a template of the block. A template that needs a feature which is off is not held to have a text for each source it reads, and is read as far as the register and the words of its calls tell for the rule that each text and slot is read by a template. The `features` of the block are those of all its templates. The block has at most 60 texts and 8 slots. The name a text has in its file is the name of the source for a call whose nearest id above is the id of the root, and for a call below another id the part of that id behind the id of the root and a hyphen, a hyphen and the name: `~title` below `cards-a` in a block whose root is `cards` is `a-title`; `get()` lists each in `slots` with its `scope` (`a`). Two sources that come to one name refuse the block.
- A `~name` that is a picture - an `image` attribute, the source of `[image]` - has a slot in `images`: `{ "placeholder": "/nino/placeholder/landscape", "width": 1920, "height": 1080, "label": { "de_DE": "...", "en_US": "..." } }`. The block brings no picture of its own, only a placeholder of the kernel; a tool gives the slot of the page the placeholder as its file.

`features` of a block is worked out from the register - the feature each component of its template belongs to - and not stated by it. A name that no feature brings, off, on or removed, is refused - unless the block names a feature that is not installed in `requires`, see below -: a feature that is removed keeps the names of its `components/` in its record (see [Settings](features.md#settings)), and no other name is held for one that is gone. A block that is listed with `missing` is checked for what can be checked without the register of the component that is not there: its ids, its sources and its words, and each text and slot of the block has to be read by a template of the block - by a template that is missing as far as the register reads it and, for a call of a component the register has not, by the `~name` words of the call. What a missing template reads is not held to have texts. An attribute of a call of the component that is not there may read `~name`; a key of the project there is refused as it is for any attribute.

**Variants.** A variant of a block is a template of its own. `block.json` names the variants, at most eight (`\Nino\Blocks::MAX_VARIANTS`), in the order a tool offers them - a name (a slug, as the key of a block is) and a `label` in the languages of the block - and has a `label` of its own that names the form `block.tpl` has; a block that has variants has that `label`. Each name has its file `variants/<name>.tpl` and each file its name, and a block where one of them is missing is refused with a sentence that says which. Every template is checked as `block.tpl` is, with the file named in the sentence: one root, of the same side of a page, no call that carries `block` or `variant`. The variants share the texts and the slots of the block: they differ in the components and attributes their templates are made of, and what two templates read by the same name stays when a tool puts one in place of the other.

**The standard form and hidden forms.** A block is a list of forms that stand side by side: `block.tpl` and each variant. `standard` in `block.json` is the name of the variant that is the standard form, or `""` for `block.tpl`; where it is left out it is `""`. The standard form is the one a tool puts in where a person makes no choice, and it stands first in every list of the forms. `hidden` is `true` at the top of `block.json` for `block.tpl` and in `variants.<name>` for a variant; where it is left out the form is shown. A hidden form is not offered as a choice where a page is built; a tool that works on the files of the block still lists and keeps it. Neither key swaps a file: `block.tpl` stays the template of `block.tpl`, a page whose block call has no mark `variant` has `block.tpl`, and a call that has the mark `variant` with the name of a variant has that variant, whichever form is the standard. The checks refuse a block whose `standard` is no string or names no variant, whose `hidden` is anything but `true`, and whose standard form is hidden, each with a sentence of its own. A block without the two keys has `block.tpl` as its standard form and shows every form.

**The key unlisted.** `unlisted` is `true` at the top of `block.json` for a block that a tool does not offer to put in; where it is left out the block is offered. It is about the whole block, where `hidden` is about one form: a block whose every form but the standard one is hidden is not unlisted, and an unlisted block keeps its forms and their `hidden`. The kernel filters nothing: `all()` and `get()` list the block as they list any other and tell `unlisted`, and the tool that offers blocks leaves it out. A page that has the block keeps it. The checks refuse an `unlisted` that is anything but `true` with a sentence of its own.

**The key requires.** `requires` is a list of one to eight keys of features at the top of `block.json` - each a slug as the key of a block is, at most 40 characters (`\Nino\Components::NAME_LENGTH`), none twice; a map, an empty list or any other value is refused with a sentence of its own - and `all()` and `get()` tell it (`[]` where the key is left out). It is for a block whose components a feature brings that is not installed on the site, which a tool can then still list and say what the block needs. A feature is installed where it has a folder with a manifest the kernel reads (`\Nino\Features::all()`), on or off; a feature that was removed or whose manifest is refused is not. A call of a name nobody registered - one that no feature brings, off, on or removed - and a root nobody registered are no fault while at least one feature of `requires` is not installed: the form rests as it does for a feature that is off, with every feature of `requires` that is not installed in `missing` (which of them the name belongs to nobody can tell), the root has the side its category says, and `get()` gives nothing of it to draw or put in. Everything else stays what it is: a name that a feature which is off or removed brings goes by that feature alone, whatever `requires` says, and every other finding of `\Nino\Components::check()`, a `[[`, a mark `block` or `variant`, a source of the project and the rule B6 refuse the block as they do without `requires` - only the call of the name itself is let go, and inside it the register looks at nothing, as it does for a feature that is off. Once a feature of `requires` is installed it brings its components or it does not: the block is read once more and is held to the schemas the register has, and a name it does not bring is refused. `requires` is no promise about the feature the block belongs to, which does not name itself, and the kernel does not check that the list matches the calls of the templates.

```json
{
	"label": { "de_DE": "Bild links", "en_US": "Picture left" },
	"variants": {
		"image-right": { "label": { "de_DE": "Bild rechts", "en_US": "Picture right" } }
	}
}
```

The tool that puts a variant into a page writes the marks at its root, `block="<key>"` and, for a variant, `variant="<name>"`: reserved attributes that `\Nino\Components::check()` takes at the root of a page, a header or a footer and the drawing never writes. `all()` and `get()` answer the top fields of `block.tpl` - `looks`, `missing`, `source`, `tree`, `slots`, `texts`, `id` - and with them `form`, the `label` of `block.json` (`[]` where it has none), and `standard` (the name of the standard form, `""` for `block.tpl`), `hidden` (whether `block.tpl` is hidden), `unlisted` (whether the block is left out of what a tool offers, `false` where the key is left out), `requires` (the keys of `block.json`, `[]` where the key is left out) and `variants`: name => `[ 'label', 'hidden', 'tree', 'source', 'texts', 'slots', 'missing', 'looks' ]` in the order of the file, for the templates of `variants/` alone. `texts` of a variant holds the texts its template reads and `slots` its sources; of a variant that needs a feature which is off - and in `all()` of every one - the answer is `label`, `hidden`, `missing` and `looks`.

**What is kept.** The blocks that were read are kept in `private/data/cache/blocks.php` - the blocks, the reasons of those that were refused, the kernel's version, the version of the register of components (`\Nino\Components::version()`), the components the features that are off bring, the keys of the features that are installed, and the size and time of every file below the roots, the templates of `variants/` and the entries of `parts/`, of each group and of each `looks/` among them - and read once more where any of it differs. A request that finds the file as it was reads and checks no file of a block and says nothing; it still lists the folders and looks at the size and time of each file, which is what the stamp is made of (about 2 ms for fifty blocks), and a file that changes to the same size within the same second is not seen until it changes once more. The log hears of a block that is refused once, when it is read. `'/nino/markup/cache' => false` turns the file off; `\Nino\Html::dropTrees()`, which the page cache calls, removes it; a backup does not take it.

### Pages

A page is a route that draws a template of `templates/page-*.tpl`, with a name and a title in every language of the site, an address for each language and a place in the menus. `\Nino\Pages` makes one in one call and lists them; the Routes panel of the workbench calls the same function, so a tool that makes pages has the rules of the panel and no copy of them. Neither function knows an account: the caller checks the right of its own (`\Nino\Admin\Admin::guardPerm()` in a panel) before it calls.

```php
$made = \Nino\Pages::put( $appData, [
	'uri'      => '/site-news',                                  // the Element-URI the texts of the page are filed under
	'httpUris' => [ 'de_DE' => '/neuigkeiten', '' => '/news' ],   // a language => its address, '' => the address of the others
	'template' => 'page-news',
	'text'     => [ 'de_DE' => [ 'name' => 'Neuigkeiten', 'title' => 'Neuigkeiten' ], 'en_US' => [ 'name' => 'News', 'title' => 'News', 'description' => '' ] ],
	'navs'     => [ 'main' ],
	'source'   => '[template /templates/html-header]',            // optional: the new template, which is written with the page
] );

if( isset( $made['error'] ) === true )
	\Nino\Http::fail( $request, $made['error']['status'], $made['error']['message'], $made['error']['code'], $made['error']['params'], $made['error']['field'] );

$pages = \Nino\Pages::all( $appData ); // [ [ uri, template, names, addresses, locales, navs, runtime ], ... ]
```

`put()` makes the template (where there is a `source`), the name, the title and the address of each language in its text file, the blacklist entry of the address and, as the last of the writes, the routes of the languages and the entry in the menus - all under the one lock of `config.php`, which is held from the first check to the write of the routes. A write that fails gives back the ones before it: each text file has the bytes it had, or is no file where it was none, and the template file is removed, so nothing is left of a page that is refused - not even when the write of `config.php` itself fails, which is an answer like any other. It makes a new page, or saves the page named by `originalUri`, which keeps what its first route carries and the form does not edit. An address must be a plain path that is no reserved one (`/_admin`, `/_nino` and the like, `\Nino\Http::isReservedUri()`) and that no other route answers on; the Element-URI is the page's own; there is a name and a title in every language of the site; the template is one of `templates/page-*.tpl` that is there.

With `source` the template is made, in the same step and as the one file of that name: the name is `page-` and words of lower case letters and digits joined by hyphens, at most `\Nino\Pages::MAX_NAME` long, and none the kernel draws by itself (`\Nino\Pages::reserved()`: the maintenance page and the pages of the legal module); the file is not there yet - a template that is there is never overwritten, nor one that differs from it in case only -, and the source is at most `\Nino\Modules\Template::MAX_BYTES`. **The source is not checked.** It is written as the bytes it is and never run or read by the call; it is drawn when the page is, with the rules of every template, so free html and a call without a schema in it are drawn for every visitor. Whoever hands over a source that an account wrote checks it first with the rules of the right that account has (a feature: `\Nino\Components::check()` and its own rule) and checks the right itself. Where a later write fails, the file is removed.

A save writes the files that hold what it changes and no other. The comparison is made under the lock of `config.php`, on the stored form - what the write would put in the file, compared with what the file holds -, so a page that is put as it stands opens no file for writing and leaves every mtime and inode as they were, and one text of one language is the file of that language alone; the routes are `config.php`, and a new page, a changed Element-URI or the one address of every language write all of them. Two shapes of project data that the writer does not make are met as they stand. A page that exists, has one address for every language and is made by the setup wizard has that address in `global.php` alone: a language file that holds no key for it is not given one, since the reader lays the file of a language over `global.php` - but a page whose languages do not all have that one address, or with another language file that holds a value of its own for the key, is written in full. A route that someone wrote by hand and that is the route the writer would make, apart from the order of its keys, a status of 200 written out, a status or a priority written as a string, stays as it stands in `config.php`; a save that changes something of the page may write its routes in the shape of the writer. What is the same is decided strictly: `'10'` and `'1e1'` are two texts. The answer is that of a page that is written in either case. `duplicate()` writes a page and its texts through the same function and has nothing to compare with.

A form that was read from a page that exists can carry the page's state: `\Nino\Pages::stamp( $routes, $files, $uri )` answers it as an opaque string - the route keys of the page in the order they stand in with the Element-URI, language, body, status code and menus of each, and the name, title, description and address of the page in the text file of every language and in `global.php`, each as the file holds it; what a save keeps and no form edits (a `maintenance`, a `header`, a priority in a menu) and the place of the page among the others are not in it - or `null` for an Element-URI no page has. `put()` takes it as `stamp` and compares it under the lock of `config.php`, before anything else is held against the stored routes and texts: a page that differs is refused with 409 (`routes_conflict`), a page that is gone with 409 (`routes_conflict_gone`) and is not made anew, a stamp that is no string or a stamp for a new page with 400 (`routes_invalid_stamp`), and nothing is written. The Texts panel writes a text file under that file's lock alone, which the lock of `config.php` does not keep out: so, before it writes the first file, `put()` locks every text file of the page in a fixed order, reads the keys of the page in each and, where one differs from what the stamp was made of, refuses with the same 409 and writes none of them; a file stays locked until its own write is done. The state the call wrote is handed back in the third argument, `put( $appData, $page, $stamp )`, computed from the content each file had when it was written and the routes that were written - what a caller that answers a form takes as the state the form has, since a read after the call may find another writer's change in it. `\Nino\Pages::stale()` is that question for a caller that acts on a page itself (the Routes panel's delete). A call with no `stamp` is written as it is posted - a page that is gone is made anew - which is what every caller but the Routes panel does, and `duplicate()` reads none.

A save of a page that exists can leave the site without its start page (the route `GET://`) or without the page that answers every address without a page (the route `GET://404`): the page moves its address and no other route holds it. `\Nino\Pages::leaves( $before, $after )` names what two route arrays lose, `home` and `not_found`. `put()` asks the question where the page it is given carries the key `confirm`: `false` refuses such a save with 409 (`routes_leaves_home`, `routes_leaves_not_found`, and `routes_leaves_both` where the save loses both) and writes nothing, `true` writes it, and a caller that gives no `confirm` - a tool that makes a new page has nothing to leave - is not asked. The Routes panel gives it, as `true` only where the request says `confirm : true`. The page that is written with `GET://404` has the status 404 for every caller, whether it held the route before or takes it with the save: a save with another status is refused with 400 (`routes_not_found_status`, field `statusCode`), no confirmation lifts it, and a save that moves the route away from it in the same call is not held to it.

The answer of a page that was written is `[ 'uri', 'routes', 'template', 'created' ]`, that of a refusal `[ 'error' => [ 'status', 'message', 'code', 'params', 'field' ] ]` - the arguments of `\Nino\Http::fail()`, so that a panel makes a sentence of the code in the language of the account; the refusals of a `source` have codes with words as well (`routes_invalid_template`, `routes_reserved_template`, `routes_template_exists`, `routes_template_too_large`). `all()` is one entry for each page (Element-URI), however many routes it has, so several entries may name one template: its template (`''` where the body picks the file at runtime), its name - the title where it has none - and its address for each language, the languages it has an address in and the menus it is in; the pages that a module routes at runtime and no `config.php` has, such as the imprint and the privacy policy, stand behind the stored ones with `runtime` set.

#### Removing and copying a page

`\Nino\Pages::remove( $appData, $template )` takes a page away whole, and `\Nino\Pages::duplicate( $appData, $template, $page )` makes a new page whose template is a copy of another. Both answer like `put()` - the result, or `[ 'error' => [ status, message, code, params, field ] ]` with nothing written - and know no account.

```php
$gone = \Nino\Pages::remove( $appData, 'page-news' );
// [ 'template' => 'page-news', 'uri' => '/site-news', 'routes' => [ 'GET://news' ], 'texts' => 6, 'slots' => [ '/template/page-news/hero/image' ],
//   'files' => [ 'template/page-news/hero/image.800x600.webp' ], 'kept' => [], 'linked' => [], 'remnant' => false ]

$asked = \Nino\Pages::uses( $appData, 'page-news' );  // the same refusals, or [ template, uri, routes, remnant, kept, linked, removable ] - nothing is written

$copy = \Nino\Pages::duplicate( $appData, 'page-news', [
	'uri'      => '/site-news-2',
	'httpUris' => [ '' => '/news-2' ],
	'template' => 'page-news-2',                                  // the name of the new template
	'text'     => [ 'de_DE' => [ 'name' => 'Neuigkeiten 2', 'title' => 'Neuigkeiten 2' ], 'en_US' => [ 'name' => 'News 2', 'title' => 'News 2' ] ],
	'navs'     => [],
] );
// the answer of put(), and 'copied' => [ 'texts' => 6, 'slots' => 1, 'files' => 1 ]
```

**What `remove()` takes.** The routes of the page in every language, which are its entries in every menu - a membership is the route's own `navs`, and the page's entry in `/nino/html/navroutes` goes with them -; the template `templates/<template>.tpl`; the keys `/template/<template>/...` of every language and of `global.php`, with their format and limit in `meta.php` and their entry in the blacklist; the four details of the page, `/_nino/webpage<uri>/{name,title,description,uri}`, unless a page that is routed at runtime has the same Element-URI; the slots `/template/<template>/...` of `/nino/html/images`; and the files of those slots that are named for the slot - the uri of the slot without its first slash, a dot and the rest, the name `\Nino\Images::process()` gives - and that no remaining slot names (`\Nino\Images::deleteUnlessShared()`). Every file below `images/template/<template>/`, the folder of the page, that no remaining slot names goes with them. A file under another name outside that folder, or one with `..` or a control character in it, is nobody's to delete here and stays. Everything of the page's that **something else reads** stays - a text or a slot of the namespace and the details under `/_nino/webpage<uri>/`, with their format, slot and file: a fill, a source or the value of an attribute of a call in another template or in the body of a route (read as `\Nino\Markup` reads them: a comment and the text between tags read nothing), or the value of a text of any language or of `global.php` that holds the key, found by a pattern. The answer lists them under `kept` as `[ 'key' => ..., 'by' => [ who reads it ] ]`, and the page goes all the same: nothing refuses it for a reader, and a text that stays reads what it read. What **links** to the page - with `page:<uri>` in a call of a template or route or as the value of a text, or by reading the address of the page, the detail `/_nino/webpage<uri>/uri`, which stays as a text and leads to a page that is gone - holds nothing: a link with `page:<uri>` to a page that is gone is drawn without a target, and the address that was read answers 404. The answer lists it under `linked` as `[ 'by' => ..., 'key' => the text that holds the link, '' for a template or route ]`, so that a caller can say so before it asks. `\Nino\Pages::uses()` is that question without the act: it answers what `remove()` would keep and who links, and the refusals below, and writes nothing. What is kept stays under the name of the page: `\Nino\Pages::taken( $appData, $name )` answers whether a template, a text, a meta entry, a slot or a picture file stands under a name, and a tool that writes the words of a new page before it calls `put()` asks it first and takes another name, so that it never writes over what another page still reads.

**Which page may go.** The page is named by its template, which is `page-` and lower case words (`\Nino\Pages::TEMPLATE`: `mail-*`, `html-*` and every other template are never taken, not even as a leftover). A template that no stored page draws and that has nothing of a page is `routes_unknown_page` (404); one that has something is a leftover (below). It is refused with 409, and nothing written, when it is

- the page at the address `/` (`routes_remove_home`) or the page of the status 404 (`routes_remove_not_found`, the route `GET://404` or the Element-URI `/404`);
- a page that a module or a feature routes at runtime and no `config.php` has, or a template the kernel draws itself (`\Nino\Pages::reserved()`): the imprint and the privacy policy, the maintenance page (`routes_remove_runtime`);
- a template that more than one page draws (`routes_remove_shared`, the pages are named): the call takes one page, and the template would be gone from the others - a caller removes the other pages' routes first;
- a template that another template, another route or a link to its file names in a `[template /templates/<name>]` call (`routes_remove_included`): that page would draw nothing where this one stood;
- a template that is a link to another file, or has a twin that differs in case only (`routes_template_alias`).

A name that is no page template is `routes_invalid_template` (400). **A leftover** is what a cut-off run leaves: a template with no page that draws it, or words, slots or picture files below `images/template/<template>/` under the name of a template with no route. It is taken like a page, with `remnant => true` and no routes, together with every file below its picture folder that no remaining slot names (the folders go with them), and with the details under `/_nino/webpage/<name>/` and `/_nino/webpage/site-<name>/` (`<name>` is the template without `page-`) that no route answers for - it cannot know the Element-URI of a page that has no route. After it the project is as it was before the page, and the name is free. `duplicate()` refuses a name that has any of it - a text, a meta entry, a slot or a picture file (`routes_namespace_taken`, 409) -, and `put()` with a source refuses a picture file below the folder of the name that no slot names (the same code): a tool that makes a page writes its words and slots before it calls `put()`, so these are no leftover for it.

**All of it or none.** The lock of `config.php` is held from the first check to the last write, with no gap: the write of `config.php` is made under the held lock and does not let it go, so no other `put()`, `remove()` or `duplicate()` runs in between. Every `\Nino\Filesystem::lockFile()` drops what the request had read of the file, so that a writer that locks and then reads - the Routes and Navigation panels do - reads the disk and not an older copy. The order is the one that keeps the site whole at every step: the routes, the slots and the page's memberships go in the one write of `config.php`, so no visitor is sent to a page that is half gone; then the texts, `meta.php` and the blacklist, file by file; the template is the last of the writes that can be given back, so no route ever points at a template that is not there; the files of the pictures go last, when nothing can fail any more that would need them. A step that fails gives every file back byte for byte, the last first: the bytes it had are written again where the file still holds what this call wrote, and where another writer changed it meanwhile only what this call took out is put in again, where it stood, and what they took out stays out. The answer of a failed write is a 500 that names the file. Where a file cannot be given back - its lock cannot be had, the write fails - the answer is a 500 with the code `routes_unrestored` and `error.unrestored`, the list of the files that were not put back, and the log says the same; `put()` and `duplicate()` answer so as well.

**The hook.** After the page is gone and the lock is let go, `/nino/pages/removed` is fired once, with the answer of the call as its argument (`template`, `uri`, `routes`, `texts`, `slots`, `files`, `kept`, `linked`, `remnant`). A feature that keeps state of its own for a page removes it there - the Builder, its last state below `data/builder`. It is a message and no veto: the page is gone when a callback runs, and what a callback returns changes nothing of the answer. A callback that throws is caught and logged and the callbacks after it run (a `\Nino\Failure` is thrown on, as everywhere). A removal that is refused fires nothing.

**What `duplicate()` copies.** It is `put()` with the source of the copy, in the same step and under the same lock and giving-back, so every refusal of `put()` holds for it - the address, the Element-URI, the name of the new template, which is held to the rules of the name of any template `put()` makes. `$page['template']` is the new name; `source` and `originalUri` in `$page` are not read. The copy has

- the source of the template, read with `\Nino\Markup`: every textfill, source and attribute value of a call that begins with a key of the original's namespace, `/template/<template>/...`, is written for the new one, and so are the four details of the original page, exactly - `/_nino/webpage<uri>/{name,title,description,uri}`, not those of a page below it - and a link `page:<uri>` to it, where one page draws the original: the copy shows and links to itself. The same holds for a fill or a `page:` link in a text that is copied. Free text, comments and the attributes of html elements are not read as keys and stay as they are, and a source the parser does not write back as it read it is refused (`routes_source_unreadable`). The display name in `<!-- nino:template-name ... -->` is the new page's name in the language of the site. The ids stay: a `~name` is the key of the template it stands in, so the copy reads its own words with no change, and an id is the scope of one template and nobody's else;
- every text of the namespace in every language that has a file, and in `global.php`, as the text of the copy, with the format and the limit it has in `meta.php`;
- every slot of the namespace as a slot of the copy, with its label, its size and its alt texts, and its file as a file of its own under the name of the new slot (the old name with the path of the slot replaced, the same bytes) - the two pages share no file, so removing either never touches the other. A slot whose file cannot be read has none in the copy; a slot that names a picture of the kernel (a reference that begins with `/`) names it again.

It copies nothing that is not in the namespace: a source that points at `/template/common`, at `/project`, at the slot of another page or at elements (`[elements /services]`) stays a reference, and the copy shows the same. The name, title, description, addresses and menus are the caller's in `$page`. A link in free html that names the original by its address stays as it was written, and the entries of the blacklist and a feature's last state of the original (the Builder's) are not copied. A namespace that has a text, a meta entry, a slot or any picture file below `images/template/<new name>/` already is `routes_namespace_taken` (409): what is there is nobody's to overwrite. A feature's own state of a removed page (the Builder's) is not counted by the kernel - the feature removes it at `/nino/pages/removed`. A template that is a link or has a case twin is refused as the source and as the name (`routes_template_alias`).

The codes are `routes_unknown_page`, `routes_remove_home`, `routes_remove_not_found`, `routes_remove_runtime`, `routes_remove_shared`, `routes_remove_included`, `routes_template_alias`, `routes_namespace_taken`, `routes_source_unreadable` and `routes_unrestored`; their words are in the text files of the Routes module, `/_admin/error/<code>`. `kept` and `linked` have none: the panel makes the sentence.

### Elements in Templates

The shortcodes `[element]` and `[elements]` load structured content. Within their block, fields are addressed with `[[field]]`; `[[.id]]` contains the internal element ID, `[[.uri]]` the uri of the element, `/<type>/<name>`, and `[[.slug]]` the name alone - the last segment of the uri, which is what a link to a page of the element needs: `<a href="/blog/[[.slug]]">`. The type is in `[[.uri]]` and not in `[[.slug]]`; an element without a uri has a slug of nothing.

```html
[elements /services sort="-date" limit="6" query="featured=1"]
    <article id="service-[[.id]]"[[.lang]]>
        <h2>[[title]]</h2>
        <p>[[description]]</p>
    </article>
[/elements]
```

A list with no element is nothing. `empty="<name>"` on `[elements]` makes it the template `private/templates/<name>.tpl`, rendered as a `[template]` is: `[elements /meetups empty="meetups-none"]...[/elements]`. The name is slugs with a slash between them, below `/templates`; any other value renders nothing and is a warning. A kernel that does not know the attribute leaves the list empty. It is the attribute of the catalogue's `[search-results]`, and a stack that loops elements does not take it.

Where the language of the page has no text of an element - the element has no version in that language, or a field of it is empty - the block shows the text of another language instead: `\Nino\Elements::getElementWithFallback( $appData, $uri, $locale )` answers the element with each field of the model that is per language (`'locale' => true`) and missing or empty in `$locale` taken from the native language, then the other available languages in their order, then the others the type file holds a bucket of, and `'.lang'` beside it - the tag of the language that gave the first field taken, `''` where the language had it all; `false` where no language has the element. `'.langs'` stands beside `'.lang'` and says it for each field: `field => tag` of the language that gave it - `[ 'summary' => 'de-DE' ]` for an English page whose element has its summary in German only - and `[]` where the language had it all. `'.lang'` is what it was, the tag of the first field taken, and `[[.lang]]` is what it was; `.langs` is an array and no fill, so it is in no `[[token]]`. A block that shows the title in the language of the page and the summary in another one - the card of a collection - puts the `lang` attribute on the summary alone, from `$element['.langs']['summary']`. `\Nino\Modules\Elements::queryLoop( ..., true )` hands each element on with it. `[elements]` draws every element through it, and `[[.lang]]` is that tag as an attribute with its space in front - ` lang="de-DE"` - or nothing: put it on the element that shows the text, so that a screen reader reads a German text with a German voice on an English page. The query lists the elements it lists - an element that exists in German only is listed on the English page, and shown - and a field of the model that no language has a value for is replaced by nothing, so that the block never shows `[[summary]]`. A sort is the order of what is drawn. `[element]` and the stacks of the Components module read the language they are asked for, as before.

`query` filters - `key=value`, several joined with `&`, `%` as a wildcard at either end. `sort` orders by a field: `sort="title"` ascending, `sort="-date"` descending, `sort="category,-date"` by the first and, where that is equal, the second; two numbers compare as numbers, everything else as a text of the language the list is asked for - the language of the page, or the `locale` of the loop - where the php extension intl is there (`Collator`: a letter with an umlaut stands with its letter, `Ärzte` before `Zebra`, the case of a letter is no difference, "Item 9" comes before "Item 10") and naturally, without regard to case, by the bytes where it is not ("Item 9" before "Item 10", `Ärzte` after `Zebra`). The sort of `\Nino\Elements::queryElements()` and of `\Nino\Elements::sortElements( $elements, $sort, $locale )` takes the language the same way (`''` sorts by the bytes; `\Nino\Elements::sortLocale()` is the language a call for `$locale` is sorted in, the current one for `*`); `[elements]` sorts what it draws, the fallback included, in the language of the loop. The values of `[elementvalues]` (`sort="value"`, the default) are sorted the same way, in the language of the call (`locale`, else the page), so that a bar of filter buttons and the cards beside it have one order, and two values that are numbers compare as numbers there as well. The sort keys are made once for each element and compared as bytes, which is the order of `Collator::compare()`; a text that is no UTF-8 is sorted by its text with what is wrong replaced. An element without the field comes last, and what compares equal keeps its order. `sort="random"` shuffles the list - the whole value, never combined with fields (among several it is a field named `random`) - and the Cache module keeps a rendered page, so the order stays fixed for the life of a cache entry. `offset` and `limit` cut a window out of the sorted list. A `callback` runs between: it sees the sorted list and may drop or reorder, and `offset` and `limit` apply to what it let through - a page is a page of that. In PHP the same is `\Nino\Elements::queryElements( $appData, $typeUri, $query, $locale, $return, $options )` with `sort`, `offset` and `limit` under `$options`, and `\Nino\Elements::sortElements( $elements, $sort )` orders a list you already hold.

**A component that is a loop** draws its elements with `\Nino\Modules\Elements::loop( $appData, $uri, $args, $nodes, $context )`: the type, `query` and `sort` of the call are read by the rules above - what cannot be read is a note in the log (prefix `Elements: `, at most `NOTES` in a request) and an empty loop, an unreadable sort no sort -, and `$uri` is the type where the call names none. For elements it asked for itself a component calls `rounds( $appData, $uri, $elements, $model, $nodes, $context )`. Either draws `$nodes` once for each element and answers each round as `[ 'html', 'element', 'mark', 'lang' ]`: the context of a round has `element = [ uri, id, element, model ]` and the fills of the element over those of the context, the ids of the components in `$nodes` are taken out so that no round repeats one, and `lang` is the tag of the language of the round where it is not the page's, unescaped, for the caller to write. All loops of the service inside one another share a budget of `ROUNDS` (20 000) rounds; a loop that finds it spent asks nothing, and the log says so once. `[elements]` has no part in it. A feature that draws the rounds of a loop of its own - each round with a type, an element and a model of its own - draws them with `rounds()` and a shape (`fn( $element, $index ): [ $uri, $element, $model ]`), so that they count in the budget; with `through` set the rounds pass the mark of a filter on to the loops inside them. `unid( $appData, $nodes )` answers the nodes without ids that `rounds()` draws. A component that groups the loops below it by a field - a bar of filter buttons - gives them the field with `markContext( $context, $field )` and draws them with `drawMarked()`, which answers the values the rounds were marked with; the token `MARK` goes to the loops below and to nobody inside their rounds. See [Drawing a loop in a component](recipes/element-types.md#drawing-a-loop-in-a-component).

Normal field values are HTML-encoded. A field released in the model with `html => true` may only contain a limited, sanitized amount of inline HTML: `strong`, `em`, `span`, `code` and `a`. `blocks => true` beside it adds paragraphs and lists (`p`, `ul`, `ol`, `li`) and the `<br>` inside them; `breaks => true` on a field *without* `html` keeps the line breaks of its plain text, escaped, as `<br>`. All of it is `\Nino\Html::fieldValue( $value, $field )`, which `[element]` and `[elements]` call and which a feature that draws a field itself should call instead of keeping a copy; `\Nino\Html::sanitizeHtml( $html, $format )` takes `inline`, `lines` or `blocks` - and, with a third argument `true`, keeps the `[` and `]` the source wrote and writes every one that an entity decoded to as `&#91;` or `&#93;`, which is how `[html]` treats the template's markup that the fills have put an editor's text into - and `\Nino\Html::detectFormat()` reads the widest format a value holds. Give the element that holds a `blocks` value the class `nino-richtext`: the reset at the top of `Nino.css` takes every paragraph gap and list marker away, and the class restores them. The protection deliberately takes place in the Elements module: Element placeholders are local data of the respective block and not part of the global textfill space.

### Assets Are Not Templates

The assets shortcode bundles and caches CSS or JavaScript:

```php
'/nino/html/assets' => [
    '/.cache/site.min.css' => [
        '/assets/reset.css',
        '/assets/site.css',
    ],
    '/.cache/site.min.js' => [
        '/assets/site.js',
    ],
],
```

The respective target names are then included as shortcodes:

```html
[assets /.cache/site.min.css]
[assets /.cache/site.min.js]
```

A stylesheet bundle of the site puts each file in the block of its layer (`@layer nino.theme { ... }`), moves an `@import` of a file to the front and repairs a file whose braces do not balance inside its layer; a bundle written below `/_admin/` is no such bundle. Only if the target name ends with `.min` is it additionally minified. The stamp of a bundle is the path, size and modification time of each source file and the layer it gets. A file put back with the size and time it had (`cp -p`, `rsync`, `touch`) is not seen. `\Nino\Modules\Assets::stylesheet()` answers the bundle the next link of its target writes.

A feature does not write that array. It names its files under `assets` in its manifest, and `\Nino\Features::registerAssets()` adds every `.css` to `/.cache/style.css` and every `.js` to `/.cache/script.js` while the feature is active - see [Assets](features.md#assets). What a feature or a module adds with `\Nino\Html::addAsset()` stands behind the kernel's files and in front of the project's own files below `/assets/`, whatever order the files come in, so that `assets/theme.css` and `assets/style.css` are the last of the stylesheet bundle. Which rule wins is a matter of layers: the bundle begins with `@layer nino.reset, nino.components, nino.theme, project;`, `Nino.css` stands in the first two, a feature or a module in `nino.components`, `assets/theme.css` in `nino.theme` and the other files of `assets/` in `project`, so that a rule of the theme or of the project overrules a rule of a feature whatever its selector (see [Assets](features.md#assets)).

**A bundle that only some pages load.** The link of a bundle stands where a template writes `[assets ...]`: the style bundle in the head, the script bundle at the end of the body - before the page knows what it draws. `\Nino\Modules\Assets::follow( $appData, '/.cache/style.css', '/.cache/form.css' )`, called from an `init()`, lets a bundle of its own follow another one: its files are listed with `\Nino\Html::addAsset( $appData, '/.cache/form.css', ... )` and it is built, stamped and cached like any bundle, but its link stands behind the link of the bundle it follows only on a page for which `\Nino\Modules\Assets::need( $appData, '/.cache/form.css' )` was called while the page was drawn - the template that comes first need not know what comes after it. The page is finished when the callbacks of `/nino/html/render` run, and that is where the link is written or left out: `[assets]` leaves a mark behind the link it follows, made with a token of the request that nothing a page holds can write, and a bundle with no files or no `need()` leaves no link and no mark. The callbacks of `/nino/shortcodes/assets/output/css` and `/js`, which may answer another tag for the link a template writes, are asked for that link and not for the link of a bundle that follows it, and every callback gets the name of the bundle as its third argument (`static function( array &$appData, string &$tag, string $bundle )`), so that a callback that answers for one bundle leaves the tag of every other one as it is - a page that links a second bundle is asked once for each bundle, with its name. The module Form uses it for its stylesheet and its script, which the pages with a form load and no other: [Forms](#forms). A feature that wants the same for a script of its own does the same in its `init()`; a template that wants such a bundle on every page names it itself, `[assets /.cache/form.css]`.

Assets deliberately **do not** go through the full HTML+ engine. Only the two secure directory fills are replaced: `[[/nino/dir]]` and `[[/nino/public]]`. This prevents editorial textfills or shortcodes from inadvertently generating executable CSS or JavaScript code. Both are needed - the script of the form module falls back to `[[/nino/dir]]/.form` for a form that carries no action of its own, and a stylesheet addresses a file under `public/`, a webfont for one, through `[[/nino/public]]`.

### Final HTML Callbacks

After fills and shortcodes, the kernel callback `/nino/html/render` runs. The registered methods and functions receive the finished string and can finally modify it:

```php
\Nino\Callbacks::registerCallback(
    $appData,
    '/nino/html/render',
    static function( array &$appData, string &$html ): string {
        return str_replace( '<html>', '<html data-project="example">', $html );
    },
    8
);
```

This hook is suitable for clearly limited, global post-processing. Project logic and content queries belong in modules or shortcodes.

---

## Important Kernel APIs

The kernel classes live one per file, in `_nino/Nino/<Class>/<Class>.php`, and are loaded on first use; the docblocks of each state its public tasks. `\Nino\Markup` reads HTML+ into a tree and writes a tree back ([HTML+ - the notation](#html---the-notation)), and `\Nino\Components` is the register of the components and draws that tree ([The Register of Components](#the-register-of-components)). `\Nino\Format` writes a number or a date for the language of the page and is the registry of the formatters a component's renderer may call (see [Formatting a value](#formatting-a-value)). Use the public methods instead of the internal implementations starting with `_`. This keeps project code decoupled from details like cache invalidation, file format, and session rotation. `\Nino\Feature` is the class a feature calls for what every feature needs - the template its markup lives in, the class attribute, a flag, a counter per client, a slug, the widening of the Content-Security-Policy - and its docblocks are the reference; [the toolset](features.md#the-toolset) of the feature manual lists it with the rest of what a feature calls. The browser has the same for a feature's scripts, in `Nino.js` and `Nino.admin.js` (the docblocks are the reference there too): `Nino.adminUi.panel()` is the lifecycle of a workbench panel, with `levels()`, `hint()`, `textField()`, `button()`, `el()` and `localeSelect()` beside it; and `Nino.slug()` and `Nino.clipboard()` serve a site script and a panel alike.

### Reading and writing an archive

`\Nino\Archive` reads a `.tar.gz` that somebody else made - a package from the catalogue, a family of fonts - in memory: nothing is written to a disk, no `PharData` and no extension but zlib is asked for, and nothing is used that only one C library has (`Archive::supported()` says whether the functions of zlib that inflate are there). The answer is the files, or the code of what is wrong.

```php
$files = \Nino\Archive::read( $bytes, 'inter', 40, 4194304, 16777216, '~\.(?:woff2|json|txt)$~' );

if( is_string( $files ) === true )
	// one of the constants of \Nino\Archive: UNSUPPORTED, GZIP, BOMB, TRAILING, TRUNCATED, HEADER, TYPE, PAX, PATH, DEPTH, FOLDER, DUPLICATE, NAME, COUNT, FILE_SIZE, TOTAL_SIZE
	return;

// $files: [ 'font.json' => '...', '400.woff2' => '...', 'sub/x.txt' => '...' ] - the path below the folder, the bytes, in the order of the archive
```

The arguments are the archive; the one folder it holds at its top, as it is named in it (`null` for the one it has, whatever it is called); the most entries it may hold, folders counted; the most bytes of one file; the most bytes of all files together; and which files it may hold, a pattern for `preg_match()` or a `Closure` that is asked `( string $path ): bool` of each path below the folder - without it every file whose segments are plain names (`[A-Za-z0-9][A-Za-z0-9._-]*`, at most 81 characters) is allowed. The limits are the caller's: what a feature, a theme and a font may hold is not the same. An archive holds exactly one folder at its top, and below it plain files and plain folders at most `Archive::DEPTH_MAX` (8) segments deep - a theme a feature ships in its install unit lies that deep; the folders themselves are no result, an empty one is not heard of.

What is refused is what a reader of another make could read as something else: a link of either kind, a device and any other entry that is no file and no folder (the long names of the GNU tar among them), a pax header with a key that is not on the list of what says nothing of a name or a size - the times, the owner, a comment, `LIBARCHIVE.*` and `SCHILY.xattr.*` and the attributes of the file system are skipped and never read: the name of an entry is the one of its header; `path`, `linkpath`, `size`, `GNU.sparse.*` and any key nobody knows are refused, a header whose checksum does not hold, a path that is absolute, climbs, has a backslash, a control character or a NUL byte with bytes behind it, a name twice - also in the spelling that differs in the case alone, which the file system of a Mac folds together - and a file below a file, a folder that has a size, bytes behind the end of the tar and bytes behind the end of the gzip stream (a second stream among them). A stream that unpacks to more than the limits allow is stopped while it is inflated, in steps of 4 KiB of the stream, and not read to its end.

Three things for the caller. A `$allow` pattern has to be anchored: `'/\.css/'` lets `x.css.php` through, `'/\.css$/D'` does not. The keys of the answer are strings: a name that is nothing but digits is refused (`path`), since PHP would make it an integer. And the answer holds the archive twice while it is read, the stream unpacked and the files cut from it, and the inflating stops at the limits plus a reserve of about 6 KiB for each entry the caller allows: choose `$entries` and `$total` for what the memory of the host can bear, not for what an honest archive needs.

An archive that is accepted has one folder at its top (`tar czf x.tgz folder/`, not `-C folder .`), a path of at most 100 bytes in the name field of its header or one that the ustar prefix carries (the long-name records of the GNU tar and of pax are refused), and none of the files a Mac adds - `._*` and `.DS_Store` are names the reader refuses, so a package is built with `COPYFILE_DISABLE=1 tar --format=ustar` or by the build script of the catalogue.

`\Nino\Archive::write()` makes such an archive, for a tool that exports a package - a block, a theme - and wants it read again by `read()`: `write( string $folder, array $files, int $entries, int $each, int $total, int $time = 0, string|\Closure|null $allow = null ): string|array`. `$files` is path below the folder => bytes, the limits and `$allow` are those of `read()`, and `$time` is the time of every entry (0 where it is left out). The answer is the bytes of the `.tar.gz`, or an array `[ 'code' => one of the constants of the class, 'path' => the path that is refused ]` - the codes of `read()` for the same faults (where two rules catch one fault the other code may answer: a path that is too deep and not plain is `depth` here and `path` there), and `Archive::LONG` for a path that does not fit the name and the prefix fields of a ustar header (a long-name record is never written). Everything `read()` refuses is refused here, for the folders it writes as for the files, and nothing is corrected: a path that is not of plain segments, one deeper than `DEPTH_MAX`, a name twice - in the case alone as well, or a file that is a folder of another -, content that is no string, a name of digits alone (a folder below the top as well), a file the field of a header cannot measure (`header`), and a number or a size over a limit - `$entries` counts the folder itself, so that `0` refuses even the empty archive (`count`); a `Closure` of `$allow` that throws is not caught. `$folder` is held to more than `read()` holds it to: a plain name as the paths below it are, or the answer is `FOLDER`. The answer is the archive where `is_string()` says so, else the array. The tar is ustar, written in memory with no `PharData` and no shell: the folder first, the files in the order of their paths with each folder written before its first file, the rights 0644 and 0755, owner 0 and no names, the type flags `0` and `5` and nothing else. The gzip stream is made by `gzencode()` at level 9, only where `supported()` says so (`UNSUPPORTED` otherwise), and its header says no time, no name and no level, the system Unix: the same arguments give the same bytes where the zlib is the same one, which is what a catalogue that compares the checksum of an archive relies on.

`read()` takes a last argument by reference, `$refused`, in which a refusal says the entry it is about - the path below the folder, the whole path of an entry in another folder, a name with each character that is not printable ASCII as a question mark - and which is `''` for a good archive and for a refusal that is about no entry; the answer is the code, as it was.

`\Nino\Http::download( $request, $bytes, $filename, $contentType )` answers bytes as a file to save: status 200, `Content-Disposition: attachment` under a name made harmless (no path, no quote, no control character, no character that turns text round - U+202E, the line and paragraph separators; cut at 150 bytes with its ending kept; `filename*` in utf-8 where it is not ASCII), `X-Content-Type-Options: nosniff`, `Cache-Control: private, no-store` and `Content-Length`, and a body that is not drawn - a csv or a page of html that is a document is sent as it is, whatever `[[...]]` or tag it holds. A type that is no `type/subtype` is `application/octet-stream`. It writes the status, the body and these headers into the response and nothing else: a `fail()` after it keeps `Content-Disposition`, `Content-Length` and the other headers of the download on the failure, so a handler calls it last, once nothing can fail any more.

```php
$bytes = \Nino\Archive::write( 'my-blocks', $files, 400, 262144, 4194304 );

if( is_array( $bytes ) === true )
	return $bytes['code']. ': '. $bytes['path'];
```

### Formatting a value

`\Nino\Format` writes a number or a date the way the language of the page writes it, and is the registry of the **formatters** a component's renderer may call by name. The kernel calls none itself: it is the API of a feature whose components format a field - a price, a date - and let the editor choose how. A formatter is `( array &$appData, mixed $value ): ?string`: it gets the **raw** value - the float of a `double` field, the integer of an `integer` field, the string of a `date`, a text key's text with its entities read and its tags dropped - and answers plain text, or `null` for a value it cannot read, which the caller then shows as it is stored. `\Nino\Format::apply( $appData, $name, $value )` runs the formatter of that name in the language of the page and answers `null` for a name nobody registered, as it does for a value the formatter cannot read; the caller escapes the answer with `\Nino\Components::escape()` and never writes it as html. A template never names a callable: only what `add()` registered is ever called. A formatter that answers anything else than a string or `null` is an `E_USER_WARNING`, once for each formatter in a request, and the value shows as it is; one that throws is not caught. A built-in formatter throws nothing and raises nothing. Add one from the `init()` of a module or a feature, before the first render:

```php
\Nino\Format::add( $appData, 'nights', static function( array &$appData, mixed $value ): ?string {
	$number = \Nino\Format::number( $appData, $value );
	return $number === null ? null : $number. ( (string) $value === '1' ? ' Nacht' : ' Nächte' );
}, [ 'en_US' => 'Nights', 'de_DE' => 'Nächte' ] );
```

The name is a slug, the label a string or a `locale => string` map; `add()` with the name of a built-in replaces it at its place. `registered()` lists them. `options()` is the options method of an attribute named `as` - the empty word, which shows the value as it is stored, and every formatter by its name - for a component that registers with `addComponent()`; the schema of a component in a feature's folders names a method of the feature's own class, which may answer `\Nino\Format::options()`. `words()` answers the words of the language and `amount()` writes a number with the separators of the language.

The seven built in write what the table says, in German for a language whose id begins with `de` and in American English for every other, with the no-break space (U+00A0) before `€`, `%` and `AM`/`PM`. A value is read only if it is exactly what the editor of the type stores: an `int`, a finite `float` below 1e15 (an amount of money below 1e13, so that its cents are its own), a string of digits with a point (`1234.50` - not `12,50`, ` 12.5` or `1e5`), a date as `Y-m-d`, `Y-m-d\TH:i`, `Y-m-d\TH:i:s` (or with a space for the `T`) or a time as `H:i` and `H:i:s`; a date php would roll over (`2026-02-30`), a year below 1 or above 9999, an offset and a timestamp are not read. A date is a wall-clock time written as it stands: no zone is converted and the clock is not read.

| Value | Formatter | `de_DE` | `en_US` |
| --- | --- | --- | --- |
| `1234.5` | `number` | `1.234,5` | `1,234.5` |
| `1234.5` | `currency` | `1.234,50 €` | `€1,234.50` |
| `-1234.567` | `currency` | `-1.234,57 €` | `-€1,234.57` |
| `19`, `7.5` | `percent` (the value is the percent number) | `19 %`, `7,5 %` | `19%`, `7.5%` |
| `'2026-11-11'` | `date`, `date-long` | `11.11.2026`, `11. November 2026` | `11/11/2026`, `November 11, 2026` |
| `'2026-03-05T09:05'` | `datetime`, `time` | `05.03.2026, 09:05`, `09:05` | `3/5/2026, 9:05 AM`, `9:05 AM` |
| `'2026-11-11'` | `time` | not read | not read |
| `'12,50'`, `true`, `NAN`, `'2026-02-30'` | any | shown as stored | shown as stored |

`number` writes as many decimals as the value has, up to six and as far as the fifteen digits of a double reach, and no zero at their end; `currency` always two, with the sign in front of the whole and none for an amount that rounds to nothing, in the currency of the configuration key `/nino/format/currency` - a code of three capital letters, `EUR` by default and where the value is none - with the symbol of `EUR`, `USD`, `GBP`, `CHF` and `JPY` and the code itself for any other. Set it in `config.php`; a page that writes a second currency adds a formatter of its own that calls `\Nino\Format::amount()`. There is no `intl` and no `setlocale()`: the same page reads the same on every host.

A language overrides each word by a text of its own, read only where the language has one - not the text of another language that the fills would fall back to, and not an empty one: the keys `/template/common/format/decimal`, `thousands`, `currency`, `percent`, `date`, `date-long`, `datetime`, `time`, `am` and `pm`, and `/template/common/month/january` to `december`. The patterns of `currency`, `percent`, `date`, `date-long`, `datetime` and `time` are text with the placeholders `{amount}`, `{symbol}`, `{day}`, `{day2}`, `{month}`, `{month2}`, `{monthname}`, `{year}`, `{hour}`, `{hour2}`, `{hour12}`, `{minute2}` and `{ampm}`. The kernel delivers none of these keys; the Text Keys tab creates them. A language other than German with no words of its own gets the English ones.

---

## Integrated Modules

Modules are activated in `/nino/modules`. The order of the array is relevant if several of them register callbacks of the same priority. The modules Nino ships are the directories of `_nino/Nino/Modules/` (`\Nino\Modules\*`): the always-on ones, which `\Nino\AppData::DEFAULTS` lists, and `Form`, `Legal`, `Localepicker`, `Maintenance` and `Navigation`, which the setup wizard applies on every run and a project may still switch off by hand. `_nino/` stays replaceable wholesale. Everything beyond is a **feature**: an installable package under `features/<Name>/` with a `feature.php` manifest, switched on in the workbench's Features panel and bringing its panel the same way. A checkout ships none; they come from the catalogue [dapeio/nino-features](https://github.com/dapeio/nino-features), and each documents itself in the `manual` of its manifest. See [Developing a feature](features.md), [Panels of the Workbench](#panels-of-the-workbench) and the [autoload layout](recipes/runtime-module.md#autoload-layout).

### Forms

`Modules\Form` owns the route `POST /.form` and nothing else: what a submission is, what it has to look like, the mail pair it sends and the record it leaves is `\Nino\Form`, and the split is what lets a project have more than one form without a second endpoint answering the same uri.

**Where the form is loaded.** The module costs a page that draws no form nothing: no stylesheet, no script, none of the words of the script in the `[jstext]` block, and the engine `\Nino\Form` - the class of the forms, the checks and the mails - is not loaded for it either. A request loads the engine where a form is built (`\Nino\Form::form()` in a component, `outcome()` for a page that was sent back) or a submission arrives (`POST /.form`); the question every response asks, whether the guard refused the request, is `\Nino\Csrf::blocked()` and not the engine's, and `\Nino\Form::blocked()` is the same question for the callbacks of a route. The module itself registers the route, the callback of the route and the two bundles of the form, `/.cache/form.css` and `/.cache/form.js`, in its `init()`, and links them where a page draws a form.

What makes a page one that draws a form is decided in one place, `\Nino\Modules\Form::draws( $appData )`. Every form that posts carries a token field - without one the guard answers 403 - and `[csrf]` draws it, so `[csrf]` says it: the callback `/nino/csrf/field`, which `[csrf]` calls each time it draws the field, is what the module listens to. A page with `[csrf]` - the contact page of the starter, the forms of the catalogue's features, a form of a template of your own - gets the two bundles behind the style bundle and the script bundle of the site, and the words of the script (`\Nino\Modules\Form::WORDS`) in the `[jstext]` block, wherever the page puts it: the block is written when the page is finished. The page text is never searched for a form. A form that has no `[csrf]` because its token travels in a header calls `\Nino\Modules\Form::draws( $appData )` from the code that draws it, while the page is drawn. A form that a script loads later from another request has no page to tell: its fragment brings its own files, `form.css` and `form.js` linked by the page that inserts it. A page the project's cache stores is stored with the links, and served with them.

A project defines its forms under `/nino/form/forms` in `config.php` - beside its routes and its image slots, so they are hand-editable, they travel in every backup, and a form needs no file format of its own. Defining none gives `\Nino\Form::DEFAULT_FORM`, the contact form Nino has always shipped, field for field:

```php
'/nino/form/forms' => [
	[
		'key'						=> 'quote',
		'name'					=> 'Quote request',
		'to'						=> 'sales@example.com',	// '' sends to '[[/project/mail/address/owner]]'
		'subject'				=> '',									// '' uses '[[/module/form/subject/owner]]'
		'confirm'				=> true,								// a confirmation to the first address the visitor gave
		'ownerTemplate'	=> '/templates/mail-owner',
		'userTemplate'	=> '/templates/mail-user',
		'fields'				=> [
			[ 'name' => 'email',	'label' => '[[/template/common/form/email]]', 'type' => 'email',		'required' => true ],
			[ 'name' => 'budget',	'label' => 'Budget',								'type' => 'number' ],
			[ 'name' => 'wishes',	'label' => 'What for?',							'type' => 'textarea' ],
		],
	],
],
```

The field types are `\Nino\Form::TYPES` and the names a field may not take `\Nino\Form::RESERVED`; `\Nino\Form` documents what each type posts and how `normalize()` and `problems()` treat a definition. The `label` of a field and the `subject` of a form are texts: the fills of the site in them are put in and nothing else is read, so a shortcode in one is the text it is.

Only `[[fields]]` carries every field into a mail - the whole submission as a table, whatever the form asks for. The `mail-owner` and `mail-user` templates a new installation starts from carry it; a project that installed before copies it into its own templates by hand. A template that fills only `[[name]]`, `[[email]]`, `[[subject]]` (the field `cat`) and `[[message]]`, as the earlier ones did, mails nothing of a field of another name.

Two more keys sit beside them. `/nino/form/retention` is how many months of submissions stay on disk (1 to 60, `\Nino\Form::RETENTION_MONTHS` without one), and `/nino/form/store` set to `false` means the mail goes out and nothing is written at all - a site that answers its inquiries and keeps no copy has less to protect, and the Submissions panel then stays empty because there is nothing to show. Two caps bound what a stream of submissions from many addresses leaves on disk. `/nino/form/month-cap` is how many entries one month's file takes (1 to 10000, `\Nino\Form::MONTH_CAP_DEFAULT` without one): a submission over it is still taken and mailed, and not recorded, so a full month never closes the form - only where the owner's mail does not go out either, so that nothing would have the inquiry, it is answered 429. `/nino/form/hour-cap` is how many submissions the whole site takes in an hour (1 to 10000, `\Nino\Form::HOUR_CAP_DEFAULT` without one), which protects the owner's mailbox: a submission over it is answered 429 like one the mail cap refuses, sends no mail and is not recorded. The Submissions panel says which cap is reached. The retention times the month cap is the most the panel loads at once and has to fit the memory limit - at 128M keep it at 9000 or below.

A project that changes the retention or the confirmation mail changes what its privacy policy has to say: the section "Contact form" of the privacy policy (type `privacy`, element `contact-form`) names the period the submissions are kept and the confirmation the visitor gets. Whoever sets `/nino/form/retention` or `/nino/form/store`, or sends no confirmation, adapts that section to it - see [Legal](#legal).

The markup is the project's own: `page-contact.tpl` carries a hand-written `<form class="nino-form">` that the script of the module (`Modules/Form/assets/form.js`) drives, and a feature's form is driven the same way ([A form of a feature](#a-form-of-a-feature)). A project with several forms writes each one's markup the same way; the script sets `novalidate` on every form it drives and so takes the check of the required fields and of the address - it says what is wrong in the language of the page, in the message of the form and with `aria-invalid` on the field, where the browser's own bubble speaks the language of the browser - while a visitor without the script keeps the check of the browser, which is why `page-contact.tpl` does not write it; the form of `page-contact.tpl` carries `autocomplete` on the two fields a browser can fill. The script checks an address only where the field holds one, so an address field the form does not require may stay empty, and it sends a form once: while the request is out the button is disabled and a further submit does nothing, and the button is given back when the request ends without a delivered message. When the answer comes the keyboard goes to the message of the form - the first `<p>` of it, which gets `tabindex="-1"` and, where the markup says none, `role="status"` - since the button that was focused is disabled while the request is out and a delivered message locks every field; a form the script refuses itself puts it on the first field it refused. The catalogue's Forms feature draws one from its definition. The stylesheet of the module, `form.css`, draws the fields, their labels, the message, the note under the fields (`nino-form-note`), the honeypot out of the window and the button of such a form from the tokens of Nino.css (`--brand-...` and `--page-...`) and four of its own for the colours of the message (`--nino-form-error-...`, `--nino-form-success-...`), which a theme moves on `:root`; the pages with a form load it ([where the form is loaded](#forms)). A feature that writes a form uses two classes of its own beside the field classes, `.nino-forms-check` for a checkbox beside its words and `.nino-forms-group` for the group of radio buttons under one question, and the same block draws both.

**Refusing a submission** needs no callback name of its own. A module or feature that wants to turn one away registers on the same route callback ahead of the module - `\Nino\Callbacks::registerCallback( $appData, '/nino/http/response/POST://.form', ..., 1 )` - and leaves a status behind; `\Nino\Form::handle()` sees a status that is not 200 and returns without sending or writing anything. `\Nino\Csrf` refuses the same way one step earlier - on the global `/nino/http/response`, at priority 1, which runs before any route's callback - which is why the endpoint has no csrf check of its own:

```php
\Nino\Callbacks::registerCallback( $appData, '/nino/http/response/POST://.form', static function( array &$appData, array &$request ): void {

	if( yourGuardRefuses( $appData ) === true )
		$request['/nino/http/response']['statusCode'] = 418;

}, 1 );
```

418 rather than a status of its own for every refusal: the shared `.nino-form` script shows one generic message for anything that is not 200 or 400, so a bot never learns which check it tripped.

The endpoint's own answers follow the same rule. A submission the per-address mail cap refuses is a `429`, neither mailed nor recorded - the visitor sees the generic message and tries again later, and a throttled flood does not become unthrottled disk growth. A submission whose owner mail no transport took is answered `500` - the generic message on the page, so the visitor knows it did not arrive - and, where the project keeps a copy, still recorded, since the inquiry is in the Submissions panel; the Dashboard says why. Only the owner's mail counts: a visitor confirmation that could not be delivered, with the owner's mail out, answers `200`.

#### A form of a feature

A feature that writes a form of its own gets the behaviour of the contact form - the check of the entries in the language of the page, the mark and the caret on a refused field, one request at a time, the answer in the form's message and the lock after a delivered one - by meeting an agreement, and writes no JavaScript. The contact form and the newsletter signup meet the same one.

The markup:

```html
<form class="nino-form" action="[[/nino/dir]]/meetups" method="post" data-form-texts="/feature/meetups/signup/">
	[csrf]
	<input type="text" name="website" value="" tabindex="-1" autocomplete="off" aria-hidden="true" class="nino-form-trap">
	<label for="meetups-name">...</label>
	<input type="text" id="meetups-name" name="name" class="nino-form-input" required>
	<button type="submit" class="nino-btn nino-btn--primary nino-form-submit">...</button>
	<p class="nino-form-message"></p>
</form>
```

- `class="nino-form"` hands the form to the script. `action` is the endpoint it posts to, below the project's directory, and what a visitor without JavaScript posts to as well. A form with no `action` posts to `/.form`.
- `data-form-texts` is the prefix, ending in `/`, of the five lines the script says: `required` (a required field is empty), `email` (an address is not one, and a 400 on a form that asks for an address and holds none of the typed fields below), `invalid` (a url, number, date, select, radio or checkbox the browser or the server refuses, and a 400 on a form that asks for no address), `success` and `error`. A key the feature did not write says nothing, and the words of the contact form are never a fallback. Without the attribute the prefix is the contact form's `/module/form/info/`. The words are fills of the feature, so a feature publishes the prefix to its page in `init()`: `\Nino\Modules\Jstext::publish( $appData, [ '/feature/meetups/signup/' ] )`. A prefix starts and ends with a slash with a name between; `publish()` refuses any other with a warning and publishes nothing for it.
- The script sets `novalidate` on the form itself, so that it says what is wrong in the language of the page; a visitor without the script gets the check of the browser for `required`, `type="email"` and the other attributes. A form that still carries `novalidate` in its markup keeps working - without the script it posts what the browser lets through, and the route refuses the rest.
- A hidden field named `id` that carries the id of the form on its page (`<input type="hidden" name="id" value="meetups-signup">`) is what a visitor without the script is sent back to.
- The first `<p>` of the form is its message, a live region the script writes into, and the first `<button>` is the one it holds back while a request is out. Every `input`, `textarea` and `select` is posted by its `name`, hidden fields and the honeypot included; the script adds the token of the page when the form has no `[csrf]`.

**A form in a template of your own.** A page of a project needs no PHP for a form that posts to `/.form` or to the route of a feature: it writes the markup and the page loads what the form needs.

1. Write the form in the template of the page, with `class="nino-form"`, the `action` below `[[/nino/dir]]` and `method="post"`.
2. Put `[csrf]` inside the form. This is the line that makes the page one with a form: the stylesheet and the script of the module are linked, in the head and at the end of the body, and the words of the script are in the `[jstext]` block. Without it the guard refuses the post, and the page loads neither.
3. `[jstext]` and `[assets /.cache/script.js]` stand in the footer of the starter, `html-footer.tpl`; where they stand in relation to the form does not matter.
4. Write the honeypot field `location` empty and out of the way (`class="nino-form-trap"`), the message paragraph first in the form and the `button` with `type="submit"`; `page-contact.tpl` of the starter is the whole of it.

A form with no `[csrf]` - one that sends its token in the header `X-CSRF-Token` - has the code that draws it call `\Nino\Modules\Form::draws( $appData )`.

The answer of the route is its status and nothing else, the body is not read: **200** is `success`, **400** the entries were refused (`invalid` where the form holds a url, number, date, select, radio or checkbox or asks for no address, else `email`), and every other status is `error` - one generic line, so that a bot never learns which check it tripped. A redirect is followed, so a route that answers a sign-up with a redirect to a page that answers 200 is a 200 to the script; a route that answers a refusal by drawing its page again with a status, as the guide's Meetups does, is that status. Without JavaScript the browser posts the form natively. The script marks every request it makes with the header `X-Nino-Form: 1` (`\Nino\Form::SCRIPT_HEADER`; `Nino.http.sendRequest()` takes request headers as its sixth argument), and a post without it comes from a browser that runs no script, which `\Nino\Form::answer( $appData, $request, $outcome )` answers with a `303` back to the page the form came from instead of a status nobody reads: `/.form` calls it itself, and a feature that serves a form of its own calls it from its route callback once it has set the status and the body for the script - with the marker it leaves the response as the callback made it. `$outcome` is one of `success`, `invalid`, `email` and `error` (`\Nino\Form::OUTCOMES`), the words of the lines of `data-form-texts` that say how a post ended, and another word is `error`. `Location` is always a path of this site: the path and query of the `Referer` where its scheme, host and port are the ones the request was made to, else the start page; the query of the page stays but for a parameter `form`, which carries the outcome (`?form=success`), and the fragment is the value of the field `id` where it is the shape of an id (a letter, then letters, digits, `-` and `_`, at most 64). A `Referer` with a control character, a space, a backslash, credentials or a path outside the project's directory is not trusted and sends the visitor to the start page. The refusal of the csrf guard stays a `403` and `blocked()` is respected as before; `/.form` answers the honeypot, like every other status that is neither 200 nor 400, with `error`, the word the script says for it, so that a bot learns no more from the redirect than from the status; a 400 is `invalid` or `email` by the same rule as the script. A page reads the word back with `\Nino\Form::outcome( $request )`: one of the four, or `''` where the address names none, and draws the message from the same lines of `data-form-texts` - the kernel itself draws nothing of it.

What the feature does itself is everything that protects its endpoint, and the script and the kernel give it no more than the field and the token: the route checks its entries itself, because a request need not come from the script. **The callback of the route runs after the kernel has refused a post without a valid token** - `\Nino\Csrf` sets the status 403 and a flag and nothing more - so the callback returns at once when `\Nino\Form::blocked( $request )` is true, and writes nothing; without that line a forged post is stored. A route none of whose callbacks has asked `\Nino\Form::blocked()` and whose callbacks answered such a post with a success or a redirect is overruled: the kernel answers the guard's 403 and writes a warning to the log with the method, the route and the registrants of its callbacks. One callback of the route asking is enough. Only the answer is replaced; what a callback did directly - a header or cookie sent at once, the session, a file, output - stays, so this does not undo a write, it makes the missing line visible. The honeypot is the route's to read - a filled field is a bot, answered 418 - and so is a time trap; the kernel has no helper for either, `\Nino\Form::handle()` reads the honeypot `location` of `/.form` alone and nothing in the kernel keeps a time trap. Counting tries is `\Nino\Feature::count()`, `spent()` and `forget()`; the month and hour caps of `/.form` are the contact form's and do not reach a route of a feature. `\Nino\Form::posted()` reads the entries as plain, shortened text.

A template a project copied keeps working: the class `nino-newsletter-form` of the Newsletter feature's signup names the prefix `/feature/newsletter/info/` and, with no `action`, the endpoint `/.newsletter` - the one class the script knows - and where a form carries it and `data-form-texts` both, the attribute wins; `page-contact.tpl` and a contact form copied from it need no attribute.

### Mail

`\Nino\Mail` has two ways to send, and the difference is who is waiting for the answer.

| | `send()`, `sendAll()`, `sendSystem()` | `queue()` |
|---|---|---|
| When the mail leaves | in the request, before its response | after the response of this request or of a later one |
| What the caller learns | whether the transport took it, at once | an id, and that the mail is kept |
| If the transport does not answer | the mail is lost, `failure()` says so | it is tried again, six attempts in all, and given up on only after the last |
| If the request ends, or the server drops the work after the response | the mail is lost | the mail waits in the outbox and the next request delivers it |
| Use it when | the visitor has to be told whether it went - the contact form answers 200 or 500 by it | the mail has to get out and nobody is waiting for the answer |

**The promise.** A mail that `queue()` answered an id for is delivered, or - after the attempts - given up on, and then said (or, where it was given an expiry, lapses, see **A mail that expires** below, and is delivered by nobody, with no word of its text anywhere): one line in the log with the count (no address, no subject), a raised record in `failure()`, which the dashboard shows, and a count in `queued()`. It stays so when the request ends, when the visitor leaves, when the server drops the work that was asked for with `\Nino\Http::afterResponse()`, and when the transport does not answer. A mail goes to the transport only after the outbox has written, and read back from the disk, that it was taken: where the disk is full or the file cannot be written, nothing is sent from the outbox and the log says so once an hour. What it does not promise is that a mail comes once: the delivery is *at least once*, and a mail can come twice in two cases and no other. A process that dies between the moment the transport took the mail and the moment the outbox lets it go - a window of one write of a small file, and the kill of a process in it - leaves a mail that is sent again at its next attempt; and a transport that takes longer than `MailQueue::LEASE` (300 seconds, where the smtp transport of the catalogue waits 15 seconds for each step of a dialogue) lets a second deliverer take the mail while the first is still in it. A mail that has to be harmless twice (a notice, an invoice with its number) is no problem; one that is not carries a mark that makes the second a no-op for the person who reads it.

```php
$id = \Nino\Mail::queue( $appData, [
	'to'			=> $address,
	'subject'	=> $subject,
	'body'		=> $html,		// rendered before the call: the outbox keeps the finished mail
	'replyTo'	=> '',
], \Nino\Mail::CLIENT, 'invoices/2026-0042' );	// CLIENT, SYSTEM, TEST, VOID, CONFIRM or OWNER, see The kind

if( $id === '' ) {
	// \Nino\Mail::queueRefused( $appData ): 'invalid', 'size', 'full', 'conflict', 'ratelimited', 'session', 'method' or 'unwritable'
}
```

`queue()` answers the id, 16 hex digits, or `''` where it refused the mail, and `queueRefused()` says why. The limits refuse at the call and nothing is dropped silently: a mail over `MailQueue::MAX_BYTES` (64 KiB, address, subject, reply address and body together) is `size`; an outbox that holds `MailQueue::MAX_WAITING` (100) mails of the visitors and of the system is `full` for the next of them, and so is one that holds `MailQueue::MAX_CLIENT` (60) mails of visitors for the next mail of a visitor - the other places are the system's, so that a flood of visitors cannot keep a sign-in mail of the system out - and of the places of the visitors the kind `Mail::CONFIRM` holds at most half, `MailQueue::MAX_CONFIRM` (30): the next mail of that kind is `full` over them, and the other half stays for the mails of other visitors; the mails of the owner (below) have `MailQueue::MAX_OWNER` (600) places of their own, which the others do not share in, and are `full` there alone; a mail of the owner that comes with no session is `session` and one that comes in a request that is no POST is `method`; an address that is none, an address or a reply address with a control character in it (a line break, a nul byte), a reply address that is a list, a text that is no utf-8, a subject over 998 bytes, a reply address over 320, a key of another form, a kind that is none or an `expires` that is none of the numbers it may be is `invalid`. A line break and a nul byte in a subject and a nul byte in a body are taken out, as `send()` takes them out; `send()` itself strips what it cannot send from an address, where a mail that waits is refused for it, since it would be another address than the one that was given. A mail that waits longer than `MailQueue::MAX_AGE` (two days) is given up on like one that had its last attempt, which is what happens to the mails of a feature that was removed.

The **key** makes a second `queue()` of the same mail one mail: while a mail with that key waits, or for ten minutes (`MailQueue::KEY_MEMORY`) after it went out, and the second call is the same mail, its id is answered and nothing is added and nothing is sent. It is for the request that comes twice - a double click, a retry of the browser, which may well find the first mail delivered already, since the response of the first request delivers it. The key belongs to its caller by its form, not by an owner: it starts with a name of the feature or module that queues, a slug of at least two characters, a slash and what the caller makes of it - `invite/2026-0042` - and is at most 128 characters after the slash; nothing stops a feature from writing the name of another, which then meets a `conflict` where its mail differs. Another mail under a key that waits or was delivered a moment ago is `conflict`: it is never answered with the id of a mail it is not. After the ten minutes the key is forgotten, and queued again it is a new mail. The key is kept as a hash, and a mail that was given up on keeps no key. The ten minutes hold up to `MailQueue::MAX_KEYS` keys, as many as the outbox has places (`MAX_WAITING` and `MAX_OWNER`: 700), so that a wave of 500 that is queued twice is one wave from its first mail to its last, whichever of them went out in between.

**The kind** says whose hourly limit the mail is charged to. `Mail::CLIENT` (the default) is one try of the cap of the client address that set it off, `/nino/mail/cap`, charged when the mail is queued - the one moment the client is known - and refused as `ratelimited` over it (`rateLimited()` says so, as for `send()`). `Mail::SYSTEM` and `Mail::TEST` are charged to the cap of the whole site, `SYSTEM_CAP` and `TEST_CAP` mails an hour, at the moment the mail is about to go out, and never to the cap of a client: one over the cap waits for the next hour, is no failure, and its attempts are not used up. Each mail of the outbox is one unit of that cap, where `sendSystem()` counts all the addresses of one call as one. `Mail::CONFIRM` is the confirmation of a sign-up, for `queue()` alone (`sendSystem()` refuses it; `send()` and `sendAll()` have no kind and always count under the cap of the client): it goes the way of a mail of the kind CLIENT and is stored as one, with the places of the visitors (`MailQueue::MAX_CLIENT`), of which it holds at most half (`MailQueue::MAX_CONFIRM`, 30) at once - it is stored as kind `client` with a mark of its own, and a mail that waits with no mark is a mail of a visitor - so that one network, whose cap of 60 an hour is as large as the places of the visitors, cannot fill them all where the delivery stops: over the share the mail is `full`, which counts no try on either cap (only a place taken by a second request between the look and the write is refused after the caps counted, as for a mail of a visitor), and a key that is known still answers its id. It is charged to no cap of the client and counts against two caps of its own - `Mail::CONFIRM_NET_CAP` (60) tries an hour for the network of the client, then `Mail::CONFIRM_TO_CAP` (20) an hour for the recipient over all networks, the address in lower case and nothing else of it changed - so that a class of thirty people behind one router signs up within the hour, each with two mails of the kind (the link, then the confirmation once the link is followed), and a stranger without an account sends no more than sixty such mails an hour from one network, and no more than twenty to one address from all of them. The recipient is the address in lower case as given, so a sub-address (`name+tag@...`), a provider's dot forms and the routing forms some mail servers rewrite (`name%domain@...`, `domain!name@...`) are recipients of their own - a feature that wants a stricter brake for each mailbox keeps its own; an address with a quoted local part or a domain literal, which have many spellings for one mailbox, is `invalid` for this kind. A try that the network refuses is not counted for the recipient; the cap of the client (`ratelimit`) neither counts the kind nor keeps it out. Over a cap the mail is `ratelimited` and `rateLimited()` says so; a key that is known answers its id and counts nothing. The kind is for the address the visitor writes in this very request, or one a token of a link has proved to be theirs, and for no other: not for an address read from a row another request wrote, not for a third party. `Mail::OWNER` is charged to no cap of the hour: it is the kind of a round mail that an account of the workshop sets off, see [A round mail of the owner](#a-round-mail-of-the-owner).

**A mail that expires.** A mail whose use is over after a time - a code that is good for 15 minutes - carries the optional field `'expires'` in the array of `queue()`: whole seconds from now, at least `MailQueue::MIN_EXPIRES` (60) and at most `MailQueue::MAX_AGE` (172800), and anything else - a float, a string, `null`, a number outside the two limits - is `invalid`, with nothing queued. Without the field the mail is as it always was, and the file holds no field for it.

```php
\Nino\Mail::queue( $appData, [ 'to' => $address, 'subject' => $subject, 'body' => $html, 'replyTo' => '', 'expires' => 900 ], \Nino\Mail::CLIENT, 'signin/'. $key );
```

From the second that lies `expires` seconds after the call of `queue()` the mail is delivered by nobody: not by a request, not by the command of the outbox, and not by a deliverer that took it a moment before and has not yet asked the transport (it is let go with no transport asked). The next run - a request that finds the second due, since the outbox counts the expiry among the seconds at which something is due, or the command - takes it out of the file together with its text, the file of the text of a mail of the owner included, and notes its key as `failed`. `state()` says `failed` for it from the second of the expiry, whether a run has taken the mail out of the file yet or not - unless its transport was asked before, which keeps it `waiting` until the answer (see below); a fifth word for it, `expired`, would break every caller that knows the five words and means by `failed` that the mail never went out, which is what a lapsed mail is. The key of a lapsed mail is free: the same mail queued again under it is a new mail, also while the old one still lies in the file. The expiry is no part of what a mail is, so that the same mail with another expiry, or none, under its key is the mail that waits, with the expiry it had.

**What is told, and what lapses in silence.** A mail that a transport refused or threw on at least once and that then lapses is a sign of a transport that is down, and the outbox says so: a site whose mails all expire - the sign-in - would otherwise never hear of it, since none of them is ever given up on. It counts as a mail given up on: a record in `mail-failed.php` with the word `lapsed` (no text, no address, no key, as every record; the last 50 of them, `MailQueue::MAX_LAPSED`, in a list of their own, so that a flood of lapsing codes in a bad hour pushes out no record of a mail given up on and the failure of such a mail is not lost with it), a count in `queued()['failed']`, the failure of the dashboard and a line in the log - at most one an hour for these, as the other troubles of the outbox are said. The failure goes with the first delivery that went out, as it does for the other mails given up on; the records of the word `lapsed` stay for fourteen days with the others but are no reason to hold it back. A mail that lapses before any transport was asked for it - no request came and no cron job ran in time - is no fault of the transport: it leaves nothing but its state, no record and no failure, and the log says once an hour that mails lapsed before any run took them, which is what a cron job that does not run looks like. A mail that a deliverer took and did not finish - a process that died, a transport that never answered - lapses with its lease and is said apart, once an hour, with no question for the cron job.

Three things stay. Where nothing runs - no request comes, no cron job - the mail lies in the file until something does, and its text with it; the kernel has no other way, and adds none (no process of its own, no timer). A mail whose transport was asked before the second stays in the file until its lease (`MailQueue::LEASE`, 300 seconds) is over: the transport cannot be called back and the mail goes out when it takes it, and the answer finds the mail, notes `sent` and its key - so `state()` says `waiting` until the answer, never `failed` and then `sent`, a second click of a round mail of the owner is the same mail and sends nothing twice, and a transport that never answers loses the mail with its lease, which is then taken out of the file and never asked again. And the clock is the site's: one that is set back after the second makes the mail due again. A feature that must have a code unusable after its expiry checks the code's own time when it is entered, and does not leave that to the outbox: the expiry keeps a code out of the mailbox, not out of a mail that was already on its way.

**A mail to nobody.** `Mail::VOID` is a fourth value for `queue()`, no fourth kind of the outbox: see [A sign-in that tells nothing](#a-sign-in-that-tells-nothing) below.

**Delivery.** Every request that finds a mail *due* delivers after its own response, up to `MailQueue::BATCH` (5) mails, one at a time. A deliverer takes a mail, and writes down that it did - the attempt counted, the next attempt set, its lease on the mail, which is `MailQueue::LEASE` long - and only then asks the transport; two deliverers at once take different mails, and a mail whose deliverer died is free again when its lease ends. The request that queued a mail delivers it as soon as its response is out, where the server lets the work run (see `\Nino\Http::afterResponse()`); a request whose response cannot be let go leaves the mail for the next. After an attempt that failed the mail waits 1 minute, then 5 minutes, 30 minutes, 2 hours and 12 hours (`MailQueue::BACKOFF`), and is given up on after the sixth attempt. The mails of the owner are taken after the others and at a pace of their own, see [A round mail of the owner](#a-round-mail-of-the-owner). What is *due* is told by a note of a few bytes beside the file, which the outbox keeps with every write: a site whose outbox is empty pays one stat of a file per request, a site whose mails wait for a time to come the read of the note, and neither loads a class of the outbox (`\Nino\MailQueue`) or has its responses changed by it - the work after the response is asked for only where something is due, since it is what makes a response carry a length and, where no server lets the client go, close the connection. A site with a mail that is due pays the read of the outbox after the response, never before it.

**Without a visitor.** A site nobody visits delivers nothing. Where a mail may not wait for the next visitor, a cron job asks for the delivery, as the user the webserver runs as: the files of the outbox are `0600`, so they belong to whoever wrote them and nobody else reads them. A command run as another user - root, a deploy user, one test run by hand with `sudo` - cannot read what the webserver wrote, and the webserver cannot read what that command wrote. Where a file of the outbox is there and cannot be read, nothing is taken from it and nothing is written over it: `\Nino\Mail::queue()` answers `''` and `queueRefused()` says `unwritable` - for a mail of every kind, and also where it is the secret, `mail-secret.php`, that cannot be read, which no kind goes without - a delivery sends nothing and says `unwritable`, `\Nino\Mail::queued()` answers `unreadable` as `true`, and the log says it - once an hour, with the owner and the mode of the file and no address. The command refuses to run as another user than the owner of `private/data`: it writes nothing, sends nothing, says on its error stream which two users there are and ends with a code that is not 0 - the cron user hears of it there, since the log of the site is written by a user it may not be. The webserver's log says it, once an hour, for the files it cannot read. A file that belongs to another user stays unreadable, and entering the cron job as the right user afterwards does not undo it: only that user, or root, can give it to the user of the webserver (`chown`) or remove it. Nothing is lost meanwhile - the mails wait in it - but no new mail is queued while the outbox itself cannot be read, a record of the mails given up on that cannot be read holds only the mails that are to be given up on, and a file of the keys that cannot be read is replaced once it is older than the ten minutes the keys are kept. A mail that went out while the file turns unreadable under its deliverer is sent a second time after its lease, as with a write that fails: a wrong cron job costs that too:

```
* * * * * php /path/to/site/_nino/Nino/MailQueue/deliver.php
```

The command boots the project as `index.php` does. Where `index.php` defines `NINO_PRIVATE_DIR`, `NINO_CONFIG_DIR`, `NINO_APP_DIR` or `NINO_FEATURES_DIR`, the command is given the same value from the environment, which needs no change of a file of the kernel: `* * * * * NINO_PRIVATE_DIR=/path/to/private php /path/to/site/_nino/Nino/MailQueue/deliver.php`. It delivers up to 100 mails and prints one line, with no address in it: `delivered 3, void 0, retry 1, held 0, failed 0, waiting 4`. Where it cannot boot the project or cannot write the outbox it says so in a sentence on the error stream and ends with 1. It answers 404 and does nothing when a webserver is asked for it. It is the same delivery a request makes.

Before it delivers, the command notes the second of its run in `private/data/.mail-cron.txt` (`\Nino\MailQueue::ran()`), whatever a transport does afterwards. `\Nino\Mail::cron()` answers that second, or `null` where the command never ran, where the file is missing or holds no number: it is the one answer to *does the cron job run*, which a feature that needs it - a round mail goes out only with the command - asks, and does not guess from the age of the mails. `\Nino\Mail::cronUnreadable( $appData )` tells the two `null`s apart for a screen: it is `true` where the note is there and `cron()` cannot read a second from it (its mode, another owner, no number in it) and `false` where there is no note, so that the one case asks the operator to look at the file and the other to put the line in the crontab. A request, `deliverQueued()` and the work after a response note nothing, and a command that refuses to run as another user than the owner of `private/data` notes nothing either, so a cron job that delivers nothing is not one that runs. The command makes no folder: a project without `private/data` has no outbox, and a folder made by a command run as root would be one the webserver cannot write in. A note that cannot be written - a directory stands in the place of the file, the disk is full - is said on the error stream and ends the command with 1 after it delivered. The dashboard tells an account that may change the configuration, in a site that has queued a mail, that the cron job has not run yet, or when it last ran where that is more than `\Nino\Mail::CRON_STALE` seconds (15 minutes: the entry runs every minute, and an entry every five or ten minutes is well within it) back - with the line to put in the crontab of the user the webserver runs as, the directories `index.php` defines included. A clock that was set back leaves a note that lies ahead, which counts as a run that is fresh.

**What the outbox is.** Files below `private/data/`, written in the read-modify-write shape of `\Nino\Filesystem::mutate()` (the lock of the file, the read, the write), never served, never in a backup and never brought back by a restore - an archive that carries them, an older one or one that somebody made, loses them on the way - since a restore must not send a mail that went out months ago. They are `.php` files of one statement, `<?php return '...';`, that returns the json they hold - a webserver that serves `private/` by mistake runs one and answers with nothing, as it does for any other file of `data/` - and they are data: read from the disk with `file_get_contents()` and decoded (`\Nino\MailQueue::decode()`), never loaded with `include`, which would be the compiled copy of a script that the cron command, a second process, cannot invalidate for the webserver. `mail-queue.php` holds the mails that wait - each with its address, subject, body, reply address, kind, time, attempts, the time of the next attempt, its lease, the second of its expiry where it has one and what went wrong, a code and never a word the transport said - and is removed when the last mail leaves it, with the note `mail-queue-due.txt`, a few digits and no php - the second at which something is due, written after the file, which a request reads before its response and which says 'look' where it is missing, is no number, lies further away than any wait does or is older than the file; `mail-secret.php` holds the secret of the outbox, 32 random bytes as hex in one json statement like the others, made by the first `queue()` that needs it, asked for by every `queue()` of every kind (so that all of them ask the disk alike) and the key of the hash that stands for the address in the content of a mail to nobody; it is `0600`, no part of any backup and no restore brings it back, and a file that is damaged or does not hold 64 hex digits is made anew - it serves comparisons of ten minutes; `mail-keys.php` holds the keys of the mails delivered in the last ten minutes, a hash, an id and a time; `mail-failed.php` holds for fourteen days a record for each mail given up on, with its time, its attempts and the code, and neither the address nor the text nor the key; `mail-states.php` holds for fourteen days what became of the mails that carried a key - a keyed hash of the key, the word `sent` or `failed` and a time, for the last 2000 mails (see [A round mail of the owner](#a-round-mail-of-the-owner)); and the folder `.mail-bodies/` holds the text of each mail of the owner in a file of its own, named by the id of the mail; `.mail-cron.txt` holds the second of the last run of the command, a few digits and no php, written by the command alone, and starts with a dot, so that no backup carries it. A delivered mail leaves nothing but its key for ten minutes and its state for fourteen days, and a withdrawn mail leaves nothing. A person may edit the first file, and it is read as an outside input: an entry that is no mail - no id, a size over the limit, a kind nobody knows - is given up on and counted, an address that is none is given up on when its turn comes, a line break in a subject is taken out again, a lease that is longer than a lease holds nothing (a clock that was set back is not a locked outbox), and a file that no longer decodes is not kept: under the lock every write takes it is replaced by a notice at `mail-queue-damaged.php` (`mail-failed-damaged.php` for the record of the mails given up on, `mail-keys-damaged.php` for the keys, `mail-states-damaged.php` for the states, each with a line of its own in the log; a notice that is there for the same file is not written again, and a damaged file that cannot be removed is a failed write: the outbox is not started over on it) - the time, the size and the SHA-256 of what was there, and nothing of it, no address and no text - and the outbox starts over, with a line in the log that names no address; the notice is removed when it is fourteen days old, by the next delivery after that, and a file at its place that is no notice - what an earlier version kept of the damaged file itself - is removed by the next delivery, whatever its age. Every file of the outbox is written with the mode `0600` (`\Nino\MailQueue::MODE`, passed to `\Nino\Filesystem::putFileContent()` as its fifth argument): a file that was there with a wider one has it after its next write, and a system that has no modes takes it as no error. The temporary file of a write is made in `data/.private-tmp/`, a folder of the mode `0700` beside the file that nobody else can open, so that nobody holds a handle to a file while its bytes are written; the folder is no part of a backup, a restore drops it, and what a write that was cut off left in it goes after an hour. Where the outbox cannot be written - a directory stands in the place of a file, the folder is full, the lock cannot be taken - `\Nino\Mail::queue()` answers `''` and `\Nino\Mail::queueRefused()` says `unwritable`: no mail is answered with an id that is not in the file, and a delivery that cannot write down that it took a mail sends none. `\Nino\Mail::queued()` answers `{ waiting, failed, last, oldest }` - counts, and the minute of the last mail given up on and of the oldest that waits, for a screen that tells the operator. An `oldest` that is hours old says that nothing delivers: no visitor and no cron job.

**The time of the answer must not tell.** A feature whose answer is the same whether or not there is something to send - a sign-in or a reset that is answered alike for an address that has an account and one that has not - gives itself away by the time: a mail sent in the request takes hundreds of milliseconds, an answer that sends none takes a few (measured: 305 ms against 4 ms). What a feature does for it is the same in both branches, and never the sending itself: in the branch with a mail it calls `\Nino\Mail::queue()`, which costs a few writes of small files and returns, and the mail goes out after the response or with a later request; in the other it calls `\Nino\Mail::queue()` as well, with the kind `\Nino\Mail::VOID`, a mail to nobody (see [A sign-in that tells nothing](#a-sign-in-that-tells-nothing), which also says where this holds: only where `releasesResponse()` is true) - and no branch calls `send()`, `sendAll()` or a transport. A branch that queues nothing is told by the response itself on a server that does not let the response go: a request that queues has its length told and its connection closed, since it asks for work after the response (measured, one page: 14 header lines against 12), and the time of the request differs by the write of the outbox. The work the feature asks for with `\Nino\Http::afterResponse()` is not the way: a server may drop it, and `\Nino\Http::canAfterResponse()` answers in advance whether this request is going to run it, as far as the server and the output of php say before the response is made: it is the decision that the output then acts on, so a no is certain for a body; for a file it is none either, since the output ends the buffers that can be removed before the file goes out; a yes is none, since what the response itself is (a status without a body, a length somebody set, an encoding somebody set) is decided at the output. The outbox does not depend on the answer: where the work after the response is dropped, the next request delivers, and the cron command delivers where there is none. One limit is no limit of the kernel: on a server with a single process (`php -S`, a pool of php-fpm with no worker free) the next request of the same visitor waits behind the work of the one before, and it is then the next request that is slow - whoever needs this tight delivers with the cron command and queues in the feature, nothing more.

Three limits are worth knowing. Delivering costs one write of the whole file for each mail taken and one for each mail settled, so a full outbox of 100 mails of 64 KiB takes about six seconds of a cron run and 28 MB at its peak (a hundred small ones, under half a second); the 64 KiB is a ceiling, and a mail of a few kilobytes is the usual size. The prefix of a key is a form, not a possession. And the 60 places that visitors may take are shared by all the features of the site: a form that is flooded fills them for the mails of visitors of every other feature, and the places of the system stay free; a wave of the owner takes none of them, and no visitor takes one of the owner's.

To test a feature that queues, register a transport of the test under `\Nino\Mail::TRANSPORT` before the first call and check that it sits before anything is sent (see the suite `tests/mail-queue-smoke.php`); `ini_set( 'sendmail_path', ... )` does nothing, since `sendmail_path` is php.ini's alone, and a test that relies on it sends a real mail wherever sendmail is. A process the test starts is given `-d sendmail_path=/bin/false` on its command line, which does reach `mail()`.

The mails of the system that nobody waits for - the report of the Sysadmin feature, a confirmation that can be sent a minute later - are the ones for the outbox; a form that answers the visitor by whether its mail went out keeps `sendAll()`.

#### A sign-in that tells nothing

**The equality holds only where `\Nino\Http::releasesResponse()` is true** - where the server lets the client go before the work after the response begins: php-fpm and LiteSpeed, which have `fastcgi_finish_request()` or `litespeed_finish_request()`. `canAfterResponse()` is the other question, whether the work is likely to run in the request, and it is true under `php -S` and, by the code, under Apache with mod_php, where the response goes out by its length and the connection stays open until the work is done. There a visitor who measures it tells a mail from a mail to nobody with one request: the body is complete at the same time (1.61 ms and 1.61 ms), the end of the connection is not (10.7 ms and 6.8 ms with a transport that answers at once; 111.9 ms and 4.9 ms with a transport of 100 ms). The next request on such a server is slow behind the work of the one before (with the transport in the process of the test 2.7 and 2.8 ms; through `mail()` and sendmail 8.1 and 4.4 ms; with a transport of 100 ms 103.8 and 2.3 ms). When the transport fails, the mail waits for its next try and the responses that find it due carry a length and a closed connection - for a mail, never for a mail to nobody - on such a server, until the mail is delivered, given up on, or lapses at its expiry (up to two days, the expiry sooner). The kernel does not even this out: it adds no delay and has no switch that keeps the work after the response away - the outbox always asks for it, a cron job only adds a deliverer. A feature that must not tell asks `\Nino\Http::releasesResponse()` and gives the guarantee only where it is true; elsewhere it does not build on `VOID`, or it says so to the operator.

Where the server lets the response go, a mail that waits changes no header of any response: the work is asked for and nothing is told (`tests/mail-void-smoke.php` pins it, also for the response that finds a mail due again after its transport failed), and a response without a mail that waits is as it always was.

A sign-in that sends a code to an address that has an account, and nothing to one that has none, must answer both alike - and a call of `queue()` in one branch and none in the other is seen from outside: the response of a request that queued carries a length and closes the connection on a server without that freedom (measured, one page: 14 header lines against 12) and takes the time of the writes. `\Nino\Mail::VOID` is the kind for the branch with no mail. The recipe has three rules, each of which the suite pins with a fixture feature written this way, for every sequence of two calls in one session:

```php
// The same in both branches: a fresh code of six digits, the same template, the key from the session and the address, the same call
$member	= $members->find( $address );
$code		= $member !== null ? $members->issueCode( $member ) : (string) random_int( 100000, 999999 );

$id = \Nino\Mail::queue( $appData, [
	'to'			=> $address,		// the address the visitor typed, in both cases; a mail to nobody keeps none of it
	'subject'	=> $subject,
	'body'		=> str_replace( '[[code]]', $code, $template ),
	'replyTo'	=> '',
	'expires'	=> 900,					// as long as the code is good, in both cases: after it the mail is delivered by nobody and its text is nowhere
], $member !== null ? \Nino\Mail::CLIENT : \Nino\Mail::VOID, 'signin/'. hash( 'sha256', $sessionId. '|'. $address ) );

// Whatever queue() answered - an id, '', conflict, full, ratelimited, unwritable - the visitor is told the same words
if( $id === '' )
	trigger_error( 'Signin: no mail queued ('. \Nino\Mail::queueRefused( $appData ). ')', E_USER_WARNING );		// no address in the log

echo 'If the address is known, a code is on its way.';
```

The recipe has a fourth line for a code that is good for a time: the same `'expires'` in both branches (see **A mail that expires** in [Mail](#mail)), which a mail takes as a mail to nobody does, with the same operations and the same bytes for the same value; a value in one branch and none in the other is a difference of the file, as a longer text is. Where the transport is down for longer than the code is good, the mail lapses in the outbox - nothing of its text is left in any file, and the failure of the dashboard says that the transport is down - and the visitor, who was told that a code is on its way, finds none: the code could not be used any more.

First, both branches make the same: a fresh code of the same length each time and the same text, so that a second call in the session is another mail in both and `queue()` answers `conflict` for it in both - the same address twice is a conflict for a member and for an unknown address alike. Second, the key is made the same way in both branches, with the address in it, so that a second call with another address is a mail of its own in both. Third, the answer to the visitor never depends on what `queue()` returned: `conflict`, `full`, `ratelimited` and `unwritable` happen to a mail and to a mail to nobody alike, but a feature that answers one differently from an id tells a visitor who makes them happen what an address is.

A mail to nobody takes the whole way of a mail of the kind `CLIENT`: it is checked and cleaned as a mail is - its address too, which has to be one, so the feature passes the address the visitor typed in both cases - and counts one try of the cap of the client and one of the sixty places of the visitors, is written to the outbox, noted, asked for after the response, and has its key remembered once it is delivered. What `queue()` answers for it is what it answers for a mail: its id, or `''` with the same reasons in `queueRefused()` (`full`, `ratelimited`, `conflict`, `size`, `invalid`, `unwritable`) and the flag of `rateLimited()`. The deliverer takes it like any other, lets it go without asking a transport and writes it down as gone: it is no failure, adds no line to the log and no record of a mail given up on, and `queued()` counts it as it counts a mail that was delivered. `deliverQueued()` reports it as `void`, apart from `delivered`, and so does the line of the command (`delivered 3, void 2, retry 0, ...`: a count for the operator, which tells a visitor nothing). A delivery of nothing but mails to nobody clears no failure of the dashboard, which a delivery that went out does.

What is kept of it is a mail of the kind `CLIENT` with its subject, its body, its key as a hash and a hash of its content - and no address: the address is stored as a line of hyphens that takes as many bytes in the file as the address does (a quote or a backslash is written with an escape of its own), and the hash of the content holds the address as an HMAC with the secret of the outbox, 32 random bytes made on first use in `private/data/mail-secret.php` (mode `0600`, no part of a backup). So no file of the project holds the address or lets it be guessed. The outbox knows no kind of its own for it, and a file that says `void` as a kind is no mail and is given up on.

**What is the same, and what is not.** For a mail and a mail to nobody with an address, a subject and a body of the same size, where the server lets the client go before the work (`releasesResponse()`), at the same state of `mail-states.php` (see below): the same files are read, locked and written, in the same order, with the same bytes (the suite records them and compares: 16 operations and 414 bytes in `queue()`, one in the request before the response, 48 operations and 843 bytes in the work after it, counted as the log of `tests/fixtures/faultfs.php` counts them; an expiry adds 21 bytes to the file; also with a full outbox and a key that is known); the response of a request has the same status, the same header lines and the same body; the work after the response is asked for in the same way; the cap of the client, the places of the visitors, the keys and `queued()` stand the same afterwards; and a second call with the same key and another mail is a `conflict` for both. The write is as large as the mail it stands for and no larger: a feature that passes a longer text in one branch writes a longer file in it, and an address the file writes with escapes needs the same template in both. What is not the same: the transport is asked for a mail and not for a mail to nobody (see the first paragraph for what that costs where the server does not let the response go); a delivery that went out may clear the failure of the dashboard, and one to nobody does not; and a mail at the very limit of `MailQueue::MAX_BYTES` whose address is written with escapes is refused as `size` for a mail to nobody and taken for a mail.

**What a refused transport leaves.** The ways of the two kinds part at the first try that a transport refuses: from there a mail lies in the outbox and a mail to nobody does not, and every difference up to the expiry follows from that - the retries (only the mail asks the transport), the read of the note of what is due before each response, a place of the sixty that visitors may take, `state()`, and the removal. A mail that lapses after the refusal is taken out by the run of its second with a record, a line of the log and the failure of the dashboard; the mail to nobody went with the first run, and for it that second has nothing to do. Where `releasesResponse()` is true the response of the request that finds that second is the same for both - the same status, the same header lines, the same body (`tests/mail-void-smoke.php` pins it) - and the work after it is not: 39 file operations for the mail, none for the mail to nobody (measured with the log of `tests/fixtures/faultfs.php`, as above). That is not hidden on purpose: it is the one sign of a transport that is down on a site whose mails all expire, and the operator reads it in the log, in `queued()['failed']` and on the dashboard. And `state()` says `failed` for the one and `sent` for the other, so a feature never shows a visitor the state of a sign-in: it tells the visitor what it tells every visitor.

**The file of the states moves with every mail.** Every mail that carries a key and was delivered - a mail to nobody too, which is delivered when it is let go - writes an entry to `private/data/mail-states.php` in the work after the response. "The same operations and the same bytes" therefore holds at the same state of that file, and the file grows by one entry for each such mail, for both kinds alike: 76 bytes for an entry, measured with two mails in a row and no reset between them (76 and 76 for a mail, 76 and 76 for a mail to nobody), and the suite pins that the second mail of either kind does the same operations and adds the same bytes. The file keeps the entries of fourteen days, the last 2000 of the visitors and of the mails to nobody (`MailQueue::MAX_STATES`) and the last 3000 of the owner, and stops growing there.

**The cap is the feature's.** A mail to nobody takes a place of the sixty that visitors may have, for as long as the outbox keeps it - until the next request after the response - and one try of the cap of the client: whoever sends sign-ins for unknown addresses fills the places of the visitors, as one who sends for known ones does, and keeps the real mails of every other feature of visitors out until the outbox is delivered. The kernel does not solve that, and the kind makes no brake: **the feature needs a brake of its own for each sender - by address of the client, by the address it is asked for, by the session - before it calls `queue()`, the same in both cases.** The kind takes nothing a mail does not: it has the places and the cap of a mail, the size of a mail, the key of a mail and the same limit of keys that are kept, and it can neither go to an address nor take a place of the system.

#### A round mail of the owner

`Mail::OWNER` is the kind of a mail that an account of the workshop sets off in a wave: a mail to each of the 200 people of a workshop, and a wave of 500 is what the places are made for. It is no fifth way to send, but a kind of `queue()` that differs from the others in what the outbox keeps for it and in how it delivers it, and each difference is a decision of the outbox, not a switch of the feature.

**Who may set it off.** `queue()` takes the kind only where the request carries the session of an account (`\Nino\Auth::getCurrentUser()`): a visitor, a session that ended or was never opened, a command of a cron job and a public form get `''`, and `queueRefused()` says `session`. Which account may send a round mail, and to whom, is the feature's to ask, with a permission of its own (`\Nino\Auth::checkPermission()`, or `Admin::guardPerm()` in the action of a panel) before it calls `queue()`; the kernel holds only that nobody without a session can set the kind off, whatever a form of the feature passes on as a kind. `Mail::VOID` gives a visitor no way to it: it is kept as a mail of the kind `CLIENT`. The session matters when the mail is queued and not when it is delivered, which a cron job does without one. The kernel holds the session and the method and nothing more: `queue()` takes the kind only in a POST request, so that no link another page sends the browser of a signed-in account to sets a wave off, and the feature checks its right **and** the token of the form (`\Nino\Csrf::blocked( $request )`, which every route does for a POST) before it calls it.

```php
// In the action of the panel of the feature, after Admin::guardPerm() with the permission of the feature
foreach( $workshop['people'] as $person ) {

	$id = \Nino\Mail::queue( $appData, [
		'to'			=> $person['mail'],
		'subject'	=> $subject,
		'body'		=> $rendered[ $person['id'] ],		// rendered before the call, as for every mail of the outbox
		'replyTo'	=> '',
	], \Nino\Mail::OWNER, 'workshops/'. $workshop['id']. '-'. $person['id'] );

	// 'full': the 600 places are taken - what is left is queued by the next click, the same key being the same mail
	if( $id === '' && in_array( \Nino\Mail::queueRefused( $appData ), [ 'full', 'session', 'unwritable' ], true ) === true )
		break;
}
```

**Places.** A mail of the owner counts against no cap of the hour - not `/nino/mail/cap`, which is a limit on visitors, not `SYSTEM_CAP` - and has `MailQueue::MAX_OWNER` (600) places of its own: a wave of 500 and a few more. The places of the visitors and of the system are counted without it, and the places of the owner without them: a wave that fills its places keeps neither a contact form nor a mail of the system out, and an outbox that is full of visitors keeps the owner's mails out as little. A key that was given to `queue()` for the owner is the same mail for as long as the kernel knows it: while the mail waits, and after it went out for as long as `state()` keeps it - fourteen days and the last 3000 mails of the owner (`MailQueue::MAX_STATES_OWNER`, five full waves), not the ten minutes of the other kinds, which stay as they are (a wave takes 24 minutes, and an owner who clicks twice, in the middle of it or an hour after it, must not send it twice). After more than 3000 mails of the owner in fourteen days the kernel no longer knows the oldest, and a click on them queues them as new. The protection hangs on `mail-states.php` and on the secret of the outbox: where they are damaged - they begin again, as every file of the outbox does - or where a site moves to a new installation without them, the kernel does not know a wave that went out, and a second click is a first one. A feature that has to be sure keeps for itself what it sent, and asks `states()` before it queues after a repair or a move. The second call answers a mail that went out with an id that is the same for every call and none of the first call's, nothing is queued, and `state()` says what the mail is; another mail under the key is a `conflict`; a mail that was given up on is queued anew, which is a second try of its owner. A feature that wants the same text sent again on purpose gives it a new key. The keys of the last ten minutes hold `MailQueue::MAX_KEYS` (700, as many as the outbox has places).

**Where the text waits.** The one file of the outbox is written whole for every mail that is queued, taken and settled, and it holds the text of every mail: a wave of 500 mails of 20 KB would make it 10 MB (measured below). The text of a mail of the owner waits in a file of its own, `private/data/.mail-bodies/<id>.php`, written before the mail is in the outbox and removed with it - delivered, given up on or expired - and the outbox holds the mail with its address and its subject and no text: it is as large for a wave of 20 KB mails as for one of no text. These files are of the form and the mode of the others (`0600`, one json statement), no part of a backup - a folder that starts with a dot is none - and a text that has no mail in the outbox is swept when it is an hour old. A text that is not there when its mail is taken makes the mail no mail, given up on at once; a text that is there and cannot be read leaves the mail waiting for its next attempt, with a line in the log that names no address.

**The pace.** A run delivers the mails of the visitors and of the system first, and then the mails of the owner as long as the credit of their pace lasts: a mail costs `MailQueue::OWNER_GAP` (3) seconds of credit, the credit grows by one for each second and holds `MailQueue::OWNER_BURST` (20) mails at most. So a run that comes once a minute, the cron job of the outbox, delivers 20 mails; two runs in the same second deliver 20 together, and a long pause is no more credit than a burst (a clock that is set back gives one burst each time). No run - of a request, whose limit is `MailQueue::BATCH` (5), or of the cron command, whose limit is 100 - delivers more than its pace. With a cron job every minute:

| Wave | Runs | The last mail leaves |
|---|---|---|
| 200 mails | 10 | 9 minutes after the first |
| 500 mails | 25 | 24 minutes after the first |

The note that tells a request whether anything is due says, for a wave that has used its pace up, the second at which the next mail may go: until then a request pays one stat and the read of the note, as for any outbox whose mails wait for a time to come. Without a cron job every request that finds a mail due delivers up to five after its response, and never more than the pace: a site with a request every few seconds delivers the wave at the pace of the table, a site that is visited rarely delivers it when it is visited. A wave needs the cron job. A mail that failed waits for its attempt as the others do (1 minute, 5 minutes, 30 minutes, 2 hours, 12 hours), and a mail that waits longer than two days is given up on and recorded as every mail is.

**What it costs.** Measured on one file of 100, 300 and 1000 mails of 2 KB and 20 KB (php 8.3, this machine, `private/data` on a local disk): the outbox as it was held the whole text of every mail, and was written whole for every mail queued, taken and settled.

| Mails | Text | Queue them all | Written | Deliver them all | Written | The file |
|---|---|---|---|---|---|---|
| 100 | 2 KB | 0.4 s | 12 MB | 0.8 s | 24 MB | 250 KB |
| 300 | 2 KB | 2.8 s | 110 MB | 7.7 s | 220 MB | 750 KB |
| 1000 | 2 KB | 36 s | 1.2 GB | 121 s | 2.4 GB | 2.5 MB |
| 100 | 20 KB | 2.7 s | 109 MB | 6.2 s | 213 MB | 2.2 MB |
| 300 | 20 KB | 26 s | 970 MB | 67 s | 1.9 GB | 6.6 MB |
| 1000 | 20 KB | not finished after 40 minutes | | | | 20 MB |

Every mail that waits is read and written again with every mail that comes after it, so the cost grows with the square of the wave, and 500 mails of 20 KB would make a file of 10 MB that every request which queues a mail has to read. With the text of the mails of the owner aside the file is as large for any text, and the same waves cost:

| Mails | Queue them all | Written | Deliver them all | Written | The file |
|---|---|---|---|---|---|
| 100 | 0.15 s | 1.7 MB | 0.3 s | 2.2 MB | 34 KB |
| 300 | 1.0 s | 15 MB | 2.6 s | 27 MB | 100 KB |
| 500 | 2.4 s | 41 MB | 7.2 s | 80 MB | 170 KB |
| 1000 | 11 s | 166 MB | 33 s | 334 MB | 340 KB |

(The same for 2 KB and for 20 KB; the texts, 10 MB for 500 mails of 20 KB, are 500 files that are written once and read once.) What one more request pays while 500 mails wait: a visitor's `queue()` 56 ms before and 8 ms now, the work after its response - five mails delivered - 370 ms before and 110 ms now; the check every request makes, one stat and the read of a note, 0.06 ms in both, and where a wave has used its pace up nothing is asked of the request at all. The request that queues the wave pays about 5 ms for each mail, 2.5 s for 500.

**What became of a mail.** `\Nino\Mail::state( $appData, $key )` answers by the key that was given to `queue()`, in the form of a key (a name of the feature and a slash): `Mail::STATE_WAITING` where the mail waits, `STATE_SENT` where it was delivered - a mail to nobody (`VOID`) is delivered when it was let go -, `STATE_FAILED` where it was given up on or its expiry passed (from that second, whether a run has taken it out of the file or not), `STATE_UNKNOWN` where nothing is known of the key - it was never queued, it is older than the outbox keeps it, or it is no key - and `STATE_UNREADABLE` where a file of the outbox is there and cannot be read: what became of the mail is not known then, which is neither of the others. A mail that waits is `waiting` whatever its key came to before. `\Nino\Mail::states( $appData, $keys )` answers `{ key: state }` for many keys, the files being read once for all of them: a page with the 200 people of a workshop calls it once and not 200 times.

```php
$keys = [];

foreach( $workshop['people'] as $person )
	$keys[ $person['id'] ] = 'workshops/'. $workshop['id']. '-'. $person['id'];

$states = \Nino\Mail::states( $appData, array_values( $keys ) );
// $states[ $keys[ $person['id'] ] ] is the mark of the person: waiting, sent, failed or unknown
```

What is kept for it is a record of a mail that carries a key and left the outbox: a keyed hash of the key - the secret of the outbox is its key, so that nobody who reads the file can try a key against it - the word `sent` or `failed`, the time and a keyed hash of the content of the mail (so that a second mail under the key is told from the same one), in `private/data/mail-states.php`, for fourteen days (`MailQueue::KEEP_STATES`, the time the record of the mails given up on is kept) and for the last 3000 of the owner (`MailQueue::MAX_STATES_OWNER`: five waves of 600 places, a list of their own, so that the mails of visitors and the mails to nobody that a sign-in leaves cannot push a wave out) and the last 2000 of all the others (`MailQueue::MAX_STATES`); the oldest go first. Measured with both lists full (371 KB), `queue()` of a mail of the owner costs 12 ms, `states()` of 200 keys 15 ms, and the 20 mails of a run 0.37 s. No address, no subject, no text and no key. The file is one of the outbox: `0600`, no part of a backup, replaced by a notice when it is damaged. There is no call back into the code of the feature when a mail has been delivered or given up on: a hook in the middle of the delivery would be code of a feature in the work after the response of any request, which nobody waits for and nobody sees fail. The feature asks. The prefix of a key is a form and not a possession, as it is for `queue()`: a feature that asks for the key of another feature gets the state of its mail, as it would get its id from `queue()`; a key that has to stay private is one that cannot be guessed.

#### Withdrawing a mail

`\Nino\Mail::withdraw( $appData, $key )` takes the mail that waits under a key out of the outbox - whatever its kind - and answers `true`: the mail is gone from `mail-queue.php` (and the file with the note of it, where it was the last), the text of a mail of the owner is gone from `.mail-bodies/`, and nothing is written of it - no state (`state()` says what it said before the mail was queued, `unknown` for a key that is new), no key of a mail that went out, no record of a mail given up on, no line in the log and no failure on the dashboard. A mail to nobody (`VOID`) and a mail of a visitor (`CLIENT`) cost the same operations and the same bytes, and a `queue()` under the key afterwards is a new mail, for the owner as well. It is for the feature that deletes the data of a person: a mail that has not gone out must not go out after the person is gone. The safe order is to stop whatever queues for the person first - the row that says the person is deleted, a switch the feature checks before it calls `queue()` - then to withdraw each key it gave to a mail for them, then to delete the rows: a `queue()` between the `withdraw()` and the end of the deletion is a new mail that nothing withdraws.

The answer is `false` for a key that is no key in form, a key nothing waits under (never queued, delivered, given up on, withdrawn), a mail whose expiry has passed, an outbox that cannot be read and one that cannot be written, and for a mail that a deliverer took. A mail whose expiry has passed is no mail that waits, and its address and its text stay in `mail-queue.php` until the next run - a request that finds it due, or the command - takes it out. A feature that needs to know why asks `state()` after the `false`:

- `waiting` is a mail that a deliverer holds, or an outbox that could not be written (a disk that is full, a file of another owner): in the second case nothing changed and the mail goes out with the next run. A feature that needs the mail gone calls `withdraw()` until `state()` does not say `waiting` any more.
- `unreadable` is a file of the outbox that is there and cannot be read.
- `sent` and `unknown` say that the mail is gone. `failed` says that no attempt follows; the address and the text of such a mail can lie in the file of the outbox until the next run takes it out. `failed` is also what a mail says whose deliverer took it and whose lease is over (the deliverer died, or its transport is slow): the next run lets it go, and a transport that is still busy may send it, which `state()` does not tell.

A deliverer that has taken the mail and has not settled it holds it, and nobody can call back what a transport is doing: the answer is `false` and the mail stays, with its expiry set to this second, so that the attempt that holds it is the last one. If the transport takes the mail, it goes out and `state()` says `sent`; if it refuses it, the same run lets the mail go as one that lapsed after a refusal - a mail given up on, with the failure of the dashboard and a line in the log at most once an hour - as long as the limit of that run has room (a request delivers five mails, the command a hundred), the next run otherwise, and the transport is not asked a second time; if the deliverer dies, the run after its lease (`MailQueue::LEASE`, five minutes) lets it go with its text, and the log says that a deliverer did not finish. A mail that is held back by the hourly cap of the system (`SYSTEM`, `TEST`) in that very attempt leaves at once, noted as failed, with no line about a cron job that does not run, and the attempt that the cap held back is not counted in the record.

What `withdraw()` does not do: it stops no attempt that runs - a mail whose transport has been asked goes out whatever the answer. One window stays open: a transport that is busy for longer than the lease, whose mail a second deliverer took and settled as refused. The file has no claim on the mail then, `withdraw()` answers `true` and the first transport sends it: the window in which a mail can go out twice, which opens when a transport takes longer than `LEASE` seconds. The key is a form and no possession, as it is for `queue()` and `state()`: the kernel does not know which feature calls, whoever knows the key of a mail can withdraw it, and a feature calls it from its own code with keys it made, never with a key that a request brought.

### Legal

`Modules\Legal` brings the imprint and the privacy policy as **elements**: two types, `legal` (the imprint) and `privacy` (the privacy policy), one element per section, each with a title and a text per language and the fields `order` and `hidden`. The setup wizard applies its `install/` unit on every run (`\Nino\Install\Setup::ALWAYS_MODULES`) and fills the two types with a newly written starting text in German and English. Nothing of it is replaced afterwards: elements are the editors' content, so a second wizard run adds what is missing and leaves every section as it is. The notice that these texts are a starting point and no legal advice stands in full in the [setup manual](setup.md#modules).

| Part | What it does |
| --- | --- |
| `[legal]`, `[privacy]` | draw the sections of one type in the visitor's language, ordered by `order`, without the ones set to `hidden`; a section that has neither a title nor a text in this language is drawn in the native language (or the first that has one - the other languages of the site in their order, then a language that only has a text file) and carries `lang=""` |
| `\Nino\Modules\Legal::render( $appData, $type )` | what the two shortcodes call; title and text are made safe by the field's own model (`\Nino\Html::fieldValue()`) first |
| `\Nino\Modules\Legal::placeholders( $appData, $html )` | replaces `#/project/company/contact/email#` with what that text key says in the current language |
| `\Nino\Modules\Legal::url( $appData, $page, $locale = '' )` | the address of `imprint` or `privacy`, with the directory prefix, per language, falling back to the native one |
| `\Nino\Modules\Legal::addLocale( $appData, $locale )` | what a language added later gets: the page details, field labels and type hints, the page names, and the section versions of this language the module and the active features ship; called by the Language panel |
| `\Nino\Modules\Legal::contributions( $appData, $featureKey, $locale = '' )` | the sections a feature's unit brings, for the dialog that deactivates or removes it |
| `\Nino\Modules\Legal::check( $appData )`, `notices( $appData )` | what is wrong with the setup, for the Dashboard; never called by a page request |

**Pages and routes.** The module routes the two pages itself, in `init()`: one route per language and page, with the language's path from `/nino/legal/paths` in `config.php` (the unit's default is `/impressum`, `/datenschutz` for `de_DE` and `/imprint`, `/privacy` for `en_US`), `locale` set and `'maintenance' => false`, so that the pages stay reachable while the site is in maintenance. A language without a path of its own gets a derived one, `/fr-fr/impressum`; a path that is invalid or taken by another route is left out and reported by `check()` instead of overwriting anything. Both routes of a page share one Element-URI, `/legal/imprint` and `/legal/privacy`, which the setup wizard and the Routes panel keep for these pages. The page text of each is `/_nino/webpage<uri>/{name,title,description}`.

**Placeholders.** A text names a fact of the website by a placeholder instead of writing it: `#/project/company/contact/email#`. Only keys below `\Nino\Modules\Legal::PREFIXES` (`/project/company/` and `/project/website/general/`) in the four-segment form of the key grammar are replaced, only in text and only after the text was made safe, so a value can be nothing but text: tags and entities are removed, the rest is escaped, and every bracket becomes an entity. A key without a value stays as it is written, so that it shows. The list of prefixes is a constant of the kernel and deliberately no setting. The Elements panel offers them at the text field of the two types: a "[ ]" at its name, for an account that may change the field, opens the keys `\Nino\Text::fills()` lists for the form `placeholder` - the same two prefixes - and a click copies the placeholder (`\Nino\Modules\Legal::PLACEHOLDER_FIELDS` names the fields).

**The way to the pages.** The check (`Legal::check()`) tells a page that no way leads to, in each language, as the finding `nav`. A way is a menu a template of the project outputs that has the page - a `[navigation nav="..."]`, or the call of a component whose schema says `menu` (below), of the menu the call names or the schema says - or a `[link]` to it in the scaffold or a frame - `html-header`, `html-footer`, `frame-header`, `frame-footer`, the templates every page draws -, which is how the footer of the html starter site links the imprint and the privacy policy: `[link /_nino/webpage/legal/imprint/uri]...[/link]`. The module registers the path of each page in each language it serves as the text `/_nino/webpage/legal/imprint/uri` and `/_nino/webpage/legal/privacy/uri`, the way the pages of a site have their own address, so one template links the same way in every language and the paths in `/nino/legal/paths` are the ones linked. The source of a link is read as `\Nino\Html::linkPath()` reads it - a path, or the key of a text that holds one - and a link with a query or an anchor is no way to the page. A link in a template that a page may leave out (`frame-footer-<word>`) is none, and one a template builds from a fill is not seen - a hint, no guarantee.

**The legal navigation.** The wizard creates a third navigation, `legal`, with the two pages as its first entries, which a footer outputs with `[navigation nav="legal" id="legal__nav"][/navigation]`. The wizard creates it only while the project does not have one; a second run leaves the entries as the editors set them. Its entries are Element-URIs: a page that has one route per language is one entry.

**The name of a navigation.** A navigation may have a name for the workbench - "Main menu" for `main` - in the key `/nino/html/navnames` of `config.php`, `[ 'main' => 'Main menu' ]`, a key of its own beside the list of keys in `/nino/html/navs`, which stays a plain list. An entry of it that is no text is read as no name and kept when another navigation is saved. A navigation without a name has no entry and the key is absent while none has one; a template never reads it, `[navigation nav="main"]` asks for the key. `\Nino\Pages::navNames()` answers the names of the registered navigations for a form that lists them, and the Navigations panel keeps the name with the key it renames and removes it with the navigation it deletes.

**Features add their own sections.** A feature that processes personal data names a file in the `elements` key of its install unit (see [Developing a feature](features.md#the-install-unit)). Activating the feature adds the sections of that file with `\Nino\Elements::seed()` - add-only, never replacing an element or a language version that exists. Deactivating the feature does not delete them: the Dashboard and the dialog say that the text stays. A section deleted for good - in every language - is remembered in `/nino/elements/removed` in `config.php` (by the listener on `/nino/elements/committed`), so that the next update of the feature does not bring it back; creating the element again by hand removes the entry. The same list keeps what an editor deleted of the elements of any other type an install unit brings, for a feature that is on and for one that is off: `\Nino\Elements` writes it itself, and `\Nino\Features::unitElementIds()` answers which names the units of the features that have a record bring to a type. A feature that was never switched on has no record, and its unit is not read. Deleting a whole type in the Elements panel leaves `removed[<type>] = []` in the same place; `\Nino\Elements::seed()` does not read that entry, so a deleted section type of the legal texts or of a feature is put in place again by the next seed, unless the caller reads that entry first and leaves a deleted type alone.

**A section can be changed.** `\Nino\Modules\Legal::SECTION`, `/nino/legal/section`, is the callback a section's text goes through before it is drawn: it receives `[ 'type', 'id', 'html' ]` and may add to `html`. The Consent feature puts its settings button into its own section with it. What a listener leaves in `html` is finished html: nobody reads it again, so a call or a fill in it is the text it is, and a listener that has html+ of its own to draw draws it first with `\Nino\Html::renderSource()`.

**Copying a deleted type back.** A type that was deleted is no section, and the Dashboard names the file of the unit to copy back to `private/elements/<type>.php`: `_nino/Nino/Modules/Legal/install/elements/<type>.php`.

**Switching it off.** A project may remove `\Nino\Modules\Legal` from `/nino/modules` by hand. The two shortcodes, the routes and the Dashboard notices are gone then, and the elements stay where they are. Nothing in the kernel needs the module: the Language panel, the Routes panel and the Dashboard ask for the class before they use it.

**What the module stores about visitors.** Nothing: no cookie, no request to a third party. A reader of a section sees its text and nothing else.

---

## Developing a Custom Module

A module is a class with a static `init( array &$appData )` that the kernel calls for every class listed in `/nino/modules`: a feature's in the `Nino\Modules` namespace, a project's in one of its own below `app/`. The [runtime module recipe](recipes/runtime-module.md) writes a complete one - shortcode, endpoint, configuration, tests. A good module adheres to four rules:

1. `init()` registers behavior but does not produce output.
2. HTTP handlers modify the central response or use `Http::ok()`/`Http::fail()`.
3. Templating remains in shortcodes and `.tpl` files; PHP does not output page fragments unplanned via `echo`.
4. Variable files are protected during read-modify-write with `Filesystem::mutate()`.

### Directory and Autoloading

Nino's autoloader maps a class name to a file: the project-owned class `Project\Catalog\Catalog` is `app/Project/Catalog/Catalog/Catalog.php`, and `Nino\Modules\*` is a merged view over `_nino/`, `_admin/`, `features/` and `app/`, in that order. The roots, the rule and what it keeps a project from doing are the [autoload layout](recipes/runtime-module.md#autoload-layout) of the recipe. The kernel follows the same layout: `_nino/Nino.php` holds only the boot functions `\Nino\init()`, `request()` and `output()` plus the autoloader; every kernel class lives in its own file below `_nino/Nino/` - `\Nino\Filesystem` in `_nino/Nino/Filesystem/Filesystem.php`, `\Nino\Auth` in `_nino/Nino/Auth/Auth.php`, and so on - and is loaded on first use.

### Panels of the Workbench

A module can bring its own screen to the workbench. `/_admin` builds its navigation, content panes, bundles and text fills from a panel registry (`\Nino\Admin\Panels`), and a module joins it by answering one question:

```php
public static function adminPanels( array &$appData ): array {
    return [ \Project\Catalog\Admin::class ];
}
```

The kernel asks every active module in `/nino/modules` order (`\Nino\Modules::collect()`), so the screen exists exactly while the module does.

The workbench's own screens are the same thing in a different root: `_admin` holds the shell - the login, the rail, the panes, the registry, the bundles - and nothing else, and every screen in it is a module under `_admin/Nino/Modules/<Name>/`, laid out exactly like the ones above: `Admin/Admin.php` is the panel, `<Tab>/<Tab>.php` a tab of it, `assets/` its scripts and stylesheet, `text/` its words. `\Nino\Admin\Admin::modules()` reads the directory rather than a list, so a screen is added by adding a directory and removed by deleting one; without the directory `/_admin` is a login and an empty rail. A panel is a class with two required and a handful of optional static methods, no interface, no base class. `\Nino\Admin\Panels` lists them in its docblock, and the [panel recipe](recipes/admin-panel.md#the-panel-contract) has the table: what each method returns, and how `nav()`, `tabs()` and `scopes()` are read.

Every action method guards itself with `\Nino\Admin\Admin::guardPerm( $appData, $request, self::MANAGE_PERM )`, which answers `401` without an account and `403` without the permission. The workbench's own modules are merged first, and a uri or action name one of them already owns is never handed to a runtime module. The shipped modules are the reference: `_nino/Nino/Modules/Form/Admin/Admin.php` is one with fills and a Dashboard tile, and the smallest complete panel in the checkout is the fixture `tests/fixtures/features/Sample/Admin/Admin.php` - in the catalogue, `features/Hello/Admin/Admin.php` is the panel of the feature written to be copied, and `features/Builder/Admin/Admin.php` one with its own template and a workspace layout. The [panel recipe](recipes/admin-panel.md) walks through a complete panel including its frontend.

A module that keeps its own files under `data/` registers `'/nino/admin/restore'` in `init()`; the Backups panel calls it with the staged backup and the live data directory, and the module merges what is its own (`Newsletter::callbackRestore()` in the catalogue's Newsletter feature); a callback that throws does not end the restore, and the answer names the feature (`backups_restore_callback`). A feature that keeps a SQLite database restores it in that callback with `\SQLite3::backup()` and takes the staged file out of the staging, since a database that another process has open is not written over by the copy ([Data, backup and restore](features.md#data-backup-and-restore)). A feature that keeps a database there, one that is written in place, registers `'/nino/admin/backup'` as well: before the backup packs its files the Backups module calls it with the live data directory and an empty folder, and the feature writes a copy of its file there (`VACUUM INTO` for SQLite) that is packed where the live file stands ([Data, backup and restore](features.md#data-backup-and-restore)). Finally, an `install/` directory beside the class file - `manifest.php`, `templates/`, `text/` - makes a kernel or project module selectable in the setup wizard; see the [Library Format](setup.md#library-format). A feature carries the same unit, and `\Nino\Features::activate()` applies it - without overwriting anything the project has - when the feature is switched on in the [Features panel](_admin.md#features); the manifest, the settings and the updates are in [Developing a feature](features.md).

### Secure Custom Write Operations

For writing routes, CSRF is active by default. A deliberate `csrf => false` is only useful for endpoints that have another verifiable authentication mechanism, such as signed webhooks. The exception belongs to the route and should be justified in the code.

Additionally, the handler should:

- strictly limit method and expected input format,
- limit input lengths before expensive processing,
- check permissions with `Auth::checkPermission()` (a handler for a signed-in account of the workbench asks `\Nino\Auth::guard()` and has a session and a token; a webhook has neither and proves itself by its signature),
- not return internal error messages or file paths to clients,
- and provide a project-related rate limit for sensitive actions.

---

## Separate Entry Points

The workbench uses the same kernel as the frontend and has its own `index.php`. After `\Nino\init()`, the entry point initializes the workbench and then hands over to the common request/response lifecycle again:

```php
$appData = \Nino\init( true );
\Nino\Admin\Admin::init( $appData );
$request = \Nino\request( $appData, $_SERVER );
\Nino\output( $appData, $request );
```

`init( true )` boots without a `config.php`, because until the setup wizard has run there is none. `Admin::init()` then decides what the route serves: the wizard (`_admin/install/Install.php`) while `Admin::isInstalled()` says no, the login and the panels afterwards. The wizard is not a module from `/nino/modules`; a panel that ships as a module is, and comes through `adminPanels()` like any other.

`_admin/recovery.php` is the third entry point, booting the same way: it verifies the recovery secret (`\Nino\Admin\Recovery`) and offers a restore, setting the password of an account that exists and creating one with full access, nothing else. The workbench itself asks for the secret in one place, the Recovery password tab of Users (`Recovery::change()`).

`_nino/Nino/MailQueue/deliver.php` is the command line's: a cron job's way to deliver the mails of the outbox with no visitor, booted like the others and refused for a webserver (see [Mail](#mail)).

---

## Error Handling and Logs

`Runtime` registers a common handler for PHP errors and exceptions. Deliberately triggered notices, warnings, and deprecation messages can be logged without ending the request, and so can a deprecation the engine raises - it says a future PHP will do something differently, not that this request went wrong. Exceptions, every other engine error, and `\Nino\Runtime::fail( $message )` lead to a `500` response. A month's log keeps its newest 1000 entries: the file is one array, rewritten whole on every entry, so a template raising a notice per view would otherwise grow it with the traffic.

`\Nino\Runtime::fail( string $message ): never` is the one way for code that cannot go on to end the request: it throws `\Nino\Failure`, a final `\Error`, which the handler logs with the file and line of the call of `fail()` and answers with a `500`. Being an `\Error`, it passes a `catch ( \Exception )`. Code that catches `\Throwable` around something that may call a callback, a module's method or a write of `config.php` catches `\Nino\Failure` first and throws it again. Where the handler is not registered yet - `NINO_PRIVATE_DIR` and `NINO_CONFIG_DIR` are checked first - the uncaught `Failure` is php's own fatal error with the message.

The behavior is controlled in `config.php`:

```php
'/nino/mode'          => 'production',
'/nino/error/log'     => true,
'/nino/error/display' => false,
```

`/nino/mode` is `'production'` or `'development'` and `'production'` where `config.php` does not name it. It decides nothing here: the two keys below it are what the runtime reads. The workbench's Config panel writes them, with the cache's two, when the mode is switched, and shows the mode in the rail; a project that edits the file by hand sets what it wants of the four.

With active logging, Nino writes monthly files under `/data/logs.<Y-m>.php` and removes entries outside the three-month retention period. Display should only be activated in a protected development environment. Even there, the backtrace hides function arguments so that passwords, session tokens, and request headers do not accidentally appear on the error page.

Error logging is not a substitute for controlled return values: An expected technical error should be treated as an appropriate `4xx` response. The global handler is intended for unexpected technical conditions.

---

## Security Model for Developers

Security in Nino arises from a few central rules that continue to apply to project code.

### CSRF

Non-reading methods are checked by default. `GET`, `HEAD`, and `OPTIONS` are considered safe. The token can be read from a form field `_csrf`, the header `X-CSRF-Token`, or a JSON body.

The shortcode

```html
[csrf]
```

creates the hidden form field. However, the actual protection belongs to the kernel and remains active even if the optional rendering module is not used.

### Sessions and Login

Nino starts sessions in strict mode. Session cookies are `HttpOnly`, use `SameSite=Lax`, and are set via HTTPS as `Secure`. Behind a TLS-terminating proxy, the Secure flag can be enforced with `/nino/session/force-secure-cookie`. A successful login renews the session ID and the CSRF token. A module that has proven who is asking by other means than a password - a remembered device whose token only the account's owner was given - opens the session with `\Nino\Auth::resumeUser()`, which is the end of a login after the password check: the same rotation, the end of a previous sign-in, a fresh session token, the login callback and the time of the login, for an active account only; it asks for no password, counts no tries and is not held back by the cooldown of failed logins, so the caller has to have checked what lets the account in.

A session is started when something writes to it, not on every request: minting a CSRF token (so: rendering a form, which includes serving one from the page cache), signing in, a visitor picking a language, and opening a page of a route that names a language other than the visitor's own. A page that does none of those answers with no session, no `PHPSESSID` cookie and no session file - a refused post, a language the site does not have and a cookie that names no session included - which matters both for the disk a crawler fills and for what a cookie banner has to declare. `\Nino\Runtime::startSession()` is the call that starts one; every write goes through it, and it answers `false` on the CLI, where there is no session to start. It answers `false` as well where PHP refuses to start one at all - an unusable `session.save_path`, say: the reason PHP gave goes into the error log and the request is answered without a session, rather than becoming a 500 nothing explains.

Authentication is additionally protected by:

- a decoy password hash against measurable differences with unknown users and with a missing recovery secret - `\Nino\Auth::decoyHash()`: the hash of 32 random bytes made by `PASSWORD_DEFAULT` of the php that runs, kept once for the installation in `private/.auth/decoy.json` and made again where the php would make it differently, so that it always costs what a hash stored now costs; a secret or account hash stored at another cost is stored again at the current one after the password was proven,
- failure limits per account and IP - the IP being the one `\Nino\Http::getClientIp()` resolves, so a site behind a reverse proxy needs `/nino/http/proxies` set or the whole internet shares one bucket,
- automatic rehashing of outdated password hashes,
- random session tokens with limited runtime,
- and the ability to revoke all sessions of a user.

### The Visitor's Address

`\Nino\Http::getClientIp( $appData )` answers who the request is from. That is the TCP peer (`REMOTE_ADDR`) - unless the peer is a reverse proxy listed under `/nino/http/proxies`, in which case it is the rightmost `X-Forwarded-For` hop that is not itself one of those proxies.

The key matters because every per-IP rule in the site reads this one value: the login cooldown's IP bucket, `\Nino\Mail`'s send cap (`/nino/mail/cap`: calls an hour, 5 by default, 0 for none), a form's rate limit, and the address a session is listed under in the workbench. (A session is not pinned to an address - its token is the key it lives under.) Behind a proxy without the key set, `REMOTE_ADDR` is the proxy for every single visitor, so all of them share one bucket - five contact-form submissions from anyone then hold up every visitor's mail for the rest of the window. The login cooldown's IP bucket, the mail cap and a form's rate limit count an IPv6 client by its /64 and an IPv4-mapped address as the IPv4 address it carries, through `\Nino\Http::clientBucket( $ip )`, so a visitor who writes any address of their network is one entry; the address a session is listed under stays whole. `\Nino\Feature::count()`, `spent()` and `forget()` apply it to a key that is the bare address, as `getClientIp()` answers it; a key built around an address (`clientBucket( 'visitor|2001:db8::1' )` stays whole) takes `clientBucket()` for its address part first.

```php
'/nino/http/proxies' => [
    '198.51.100.7',       // one proxy
    '10.0.0.0/8',         // or a whole range
    '2001:db8::/32',      // v4 and v6, exact or cidr
],
```

Empty, which is the default, means "no proxy": `X-Forwarded-For` is ignored entirely. Fill it in only with proxies you actually operate or pay for - the header is one any client can write, and an address in this list that is not a proxy hands out exactly that spoof. Everything left of the rightmost untrusted hop is never read, because a forwarding proxy appends to the header rather than verifying what is already in it. The Config panel edits the same list and refuses a line that is neither an address nor a CIDR range.

### Response Headers

Each response starts with central security headers, including:

- `Strict-Transport-Security`,
- `Content-Security-Policy`,
- `X-Frame-Options: SAMEORIGIN`,
- `X-Content-Type-Options: nosniff`,
- `Referrer-Policy: strict-origin-when-cross-origin`,
- `Permissions-Policy: camera=(), microphone=(), geolocation=()`,
- `Cache-Control: no-store`.

The last one is Nino's own answer to whether a response may be stored. PHP used to give it, as a side effect of the session that was started on every request; now that a request without session state starts none, the header is declared in `\Nino\Http` instead - a project that wants its public pages cached by browsers and proxies changes that one value, and accepts that a visitor sees a page one render behind an edit for as long as it says.

Project code may specifically extend these headers. It should not generally replace or weaken them just to get a messy inline integration working.

### Outputs and Uploads

- Element fields are HTML-encoded or sanitized if explicitly allowed HTML.
- `Jstext` transfers the text of a key - its fills filled in, its entities decoded once - JSON-encoded, its brackets escaped so that no shortcode can be typed into it, and CSP-bound into JavaScript, which writes it with `textContent`, never as markup.
- The catalogue's Newsletter feature does not reveal whether an email address already exists.
- Image processing limits uploads to 8 MiB and source files to 20 million pixels before memory-intensive processing begins. `\Nino\Images::limits()` answers all of it for a form to name: the kernel's cap, what php lets a request carry (the smaller of `upload_max_filesize` and `post_max_size`, 0 where there is none) and the pixels. `\Nino\Images::reject( $bytes )` says why the kernel would refuse bytes - `image_too_large`, `image_type` or `image_too_many_pixels`, each with its params - and is what the upload endpoints of the workbench answer with.
- Every derived image is written as webp where gd can write one: lossless where the alternative was png, so nothing is lost and an alpha channel is carried along, and lossy where it was jpeg. Measured on a 1600x1000 source, that is 1 KB against png's 24 KB for line art and 151 KB against jpeg's 199 KB for a photograph. A gd without webp, or `'/nino/images/webp' => false` in `config.php`, writes png and jpeg as before; the shipped `.htaccess` declares the type for a host whose own `mime.types` predates it.
- PHP data files in publicly accessible directories receive protection stubs or only return values.

These precautions do not absolve project code of responsibility. Data from requests, files, or external APIs remains untrusted until it is validated for its specific target context and safely output.

---

## Tests and Change Workflow

Nino uses standalone smoke tests without PHPUnit: each file under `tests/` creates an isolated temporary project and checks one area, and every PHP suite loads `tests/harness.php` for the sandbox, `check()` and the summary. The commands CI runs - every `tests/*-smoke.php`, the JavaScript suites, PHPStan and ESLint - are the one block in [Deployment](deployment.md#tests-before-go-live), and the [agent guide](../AGENTS.md#10-tests-and-validation) says when to run the whole block. A feature's own test, `features/<Name>/tests/<key>-smoke.php`, loads `tests/harness.php` from the checkout three levels up, or from the one `NINO_ROOT` names - which is how the same test runs against another Nino version; the [feature manual](features.md#the-features-own-test) writes one.

For changes to the kernel or a module, the following workflow is recommended:

1. First reproduce or specify the behavior in the appropriate smoke test.
2. Implement the smallest possible change.
3. Run all PHP and JavaScript smoke tests, the syntax checks and the static analysis.
4. For changes to routes, files, or callbacks, also adjust the corresponding documentation.
5. Explicitly justify security-relevant exceptions such as `csrf => false`, unlocked HTML, or additional CSP sources.

Avoid assertions that only fix internal intermediate steps. A good smoke test checks the visible contract: response, saved data, permissions, lock behavior, or generated project structure. It holds structure and function, never content: a changed wording, a changed value of a stylesheet, a rewritten sentence of a manual or one more delivered block needs no edit of a test, because no test holds a literal of them - a test compares with the value the shipped file holds for a key, states a rule over everything a folder holds and draws fixtures of its own where it compares bytes (the [agent guide](../AGENTS.md#10-tests-and-validation) has the rule in full).

---

## Callback Reference

The hooks the kernel and the integrated modules fire are the call sites of `\Nino\Callbacks::doCallbacks()`, each next to the code that fires it and the argument it passes. Callback names are simple strings. Still, treat the established names and argument forms like an API: a rename or changed argument type can affect every registered module. The names under `/nino/*` are the kernel's.

Most hooks say that something happened. `/nino/mail/send` and `/nino/images/render` are the two that replace a kernel action instead: `\Nino\Mail::TRANSPORT` and `\Nino\Images::RENDER` document what a handler receives and what it sets to take the job over. Both are fired after the checks that keep an endpoint safe - the per-address mail cap, the byte cap, the image type and the pixel cap - so that a feature cannot switch them off by registering. A mail of the outbox reaches `/nino/mail/send` the same way, in a later request, and a handler that throws is a mail that is tried again.

### `/nino/navigation/lines`

`\Nino\Modules\Navigation::routeLines()` fires it once per call, after the lines of a menu are collected and ordered and before they are returned - for a menu without lines too, then with `[]`. Every `[navigation nav="..."]` asks for its lines that way, as does `entries()`, so the hook is where a module decides which pages a menu offers to the visitor at hand. `Legal` asks `routeLines()` too, for every language, menu and page it checks in the workbench, so that its check sees the menu a visitor sees.

The argument is `[ 'nav' => 'main', 'lines' => [ '/:Start', '/members:Members' ] ]`: the key of the menu and its lines, `<uri>:<title>`, in menu order. A callback changes `lines` in place, or returns an array that replaces the argument. `routeLines()` answers the strings of `lines`, in their order and numbered from zero; a callback that sets `lines` to anything but an array, removes it or returns a value that is not an array leaves a menu with no lines. The lines an author wrote between the tags of `[navigation]` are not in the argument and are drawn as written; what a callback leaves in `lines` is drawn as text, with a colon or without one. The title in a line is plain text, its quotes and brackets as typed, and is escaped once where the menu draws it.

```php
\Nino\Callbacks::registerCallback( $appData, '/nino/navigation/lines', static function( array &$appData, mixed &$args ): void {
    if( ( $args['nav'] ?? '' ) !== 'main' || \Project\Members::isSignedIn( $appData ) )
        return;

    $args['lines'] = array_values( array_filter( $args['lines'], static fn( mixed $line ): bool => is_string( $line ) === true && str_starts_with( $line, '/members:' ) === false ) );
} );
```

### `/nino/blocks`

`\Nino\Blocks::roots()` fires it each time the blocks are read, with a list that holds the folders of the features and of the project: a callback adds `[ 'dir' => '/absolute/path/to/a/folder/of/blocks', 'origin' => 'theme-name', 'label' => 'Theme name' ]` - an absolute path, an origin of lower case letters, digits and hyphens, and optionally a `label` for people, a text or a locale => text map - and answers the list. A label that is none is said once and the origin is read in its place; the label of Basis and of the other features is the name of the feature, the one of the project is `\Nino\Blocks::PROJECT`. An entry of another shape is said once in the log and left out. What lies below a root is read and checked as the blocks of the project are ([Blocks](#blocks)).

### `/nino/http/request`

`Http::request()` fires it once per request, after the request is composed and the response is seeded with the default headers and before the request is put on the stack that `Http::getRequest()` reads. The argument is the whole `$request`, with `/nino/http/request` and `/nino/http/response` in it. A callback that changes `uri` in both - a module that maps the path of a request by its host, say - changes it for routing and for everything that reads the request later, such as the current page of a navigation and the `return` field of a form, because `getRequest()` answers the copy taken after the last callback ran. A callback therefore reads the request it was given and not `getRequest()`, which has not seen it yet.

### `/nino/html/absolute-url`

`\Nino\Html::absoluteUrl()` fires it once per call, after the address is composed and before it is returned, for a website without an address too. The argument is `[ 'path' => '/page', 'url' => 'https://example.com/page' ]`: the path as it was given and the answer it would otherwise be, `''` where the website has no address. A callback sets `url` to give the path an address of its own, eg. another host for the pages of a module, and leaves `path` as it is; the string in `url` after the last callback is the answer, and anything else is `''`. Without a callback the answer is the one the website has.

### `/nino/elements/<type>/insert` and `/nino/elements/<type>/update`

`\Nino\Elements::insertElement()` and `updateElement()` fire them under the lock of the type file, after the values are placed in the type file and before it is written. The argument is the type file, which a callback may change; a callback returns `false` to refuse the write, and nothing is written. While it runs, `\Nino\Elements::writing( $appData )` answers the write it is called for - operation, type, uri, previous uri, language, the keys written, the element before and as it will stand - and `\Nino\Elements::refuse( $appData, $field, $sentence )` refuses it and names the field, which the Elements panel shows at the field. A write a callback makes has its own `writing()` and its own refusals while it runs, and the callback is told its own once it is over. The two calls, the keys of `writing()` and what the panel answers are in the [element types recipe](recipes/element-types.md#refusing-a-write-and-saying-which-field).

### `/nino/csrf/field`

`\Nino\Modules\Csrf::doShortcode()` fires it each time `[csrf]` draws the token field of a form, with the field as the page gets it - `<input type="hidden" name="_csrf" value="...">`. It says that the page that is drawn holds a form that posts; nothing a callback answers is read and the field is not changed. The module Form registers on it, to link its stylesheet and its script on the page ([Forms](#forms)). A callback runs for every token field of every page and is called more than once in a request, so it keeps to a flag.

### The page cache and the clock

`\Nino\Modules\Cache::limit( array &$appData, int $until ): void` says, while a page renders, that the page is good until a moment - a unix timestamp. A shortcode whose output depends on the clock calls it with the moment its output stops being true, and the page the cache stores gets the earlier of that moment and the configured lifetime (`/nino/cache/ttl`). It never lengthens a lifetime, several calls keep the earliest, and with the cache off or on a page the cache does not store it does nothing. A moment that has passed - or is this very second - means the page is not stored, and its response carries no `X-Nino-Cache` header, as every page the cache does not store. The moment is a runtime value of the request being rendered (`./nino/cache/until`): nothing a visitor sends and nothing the workbench writes reaches it, and it is written to no configuration.

The moment is measured against `time()`, the clock the cache reads to store the page and to judge it fresh. Code that keeps a clock of its own - a zone, a held clock in a test - works out the seconds left on it and passes `time()` plus that, never a moment it took from its own clock:

```php
public static function shortcode( array &$appData, array $args ): string {
    // "Open today" is true until midnight of the project's zone
    $zone     = new \DateTimeZone( 'Europe/Berlin' );
    $now      = new \DateTimeImmutable( 'now', $zone );
    $midnight = $now->modify( 'tomorrow' );
    \Nino\Modules\Cache::limit( $appData, time() + ( $midnight->getTimestamp() - $now->getTimestamp() ) );

    return self::openToday( $appData );
}
```

### Two extension surfaces, one idea

A module reaches the framework in two ways, and the difference is not events
versus methods - it is *reaction* versus *declaration*.

**Reaction** is what callbacks are for. Something happened; whoever cares runs.
The firing side knows no listener, several may run in priority order, and some
of them may refuse (`/nino/elements<type>/insert` and its siblings return
`false` to veto). Every callback name is of this kind.

**Declaration** is what the `/_admin` panel contract is for. A module answers
`adminPanels()` with a class, and that class *states what it is* in the
workbench: uri, label, weight, group, permission, panes, assets, text, tabs
(see `\Nino\Admin\Panels` and [Panels of the Workbench](#panels-of-the-workbench)). The tool reads that into a registry
it can validate (a bad uri, a taken uri, a missing `actions()`/`nav()`, an
asset that is not there - each reported with the class that caused it), sort by
group and weight, and derive the rail, the panes, the asset bundle, the fills
and the permission list from. A callback bus cannot do any of that without
becoming a registry itself, and it has the wrong default for it: with
`doCallbacks()` the last writer wins, while a panel registry must let the
*first* claim of a uri stand so no module can replace a core screen by picking
its name.

So the boundary is: **events across the tool's edge, contract inside it.**
`/_admin` registers its own routes as callbacks like anything else, and
`/nino/admin/action`, `/nino/admin/backup` and `/nino/admin/restore` are the points where a
module reacts to what the workbench does without owning a panel there.
`/nino/admin/dashboard/head` is the third: the one where a module adds an area to
the head of the Dashboard, answered with data the script of a panel of the same
module draws ([The head of the Dashboard](_admin.md#the-head-of-the-dashboard)).
