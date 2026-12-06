# Deployment and Go-Live

This manual guides a fully developed Nino website into production. If you instead want to set up a fresh project, start with the [Quick Start](../README.md#quick-start); technical extensions are covered in the [Developer Manual](development.md).

## Target System Requirements

Nino requires neither a database server nor a Composer installation on the target system. While this simplifies deployment, it makes the project files all the more important: Configuration and editorial data are stored directly in the file system and must be fully considered when transferring, securing, and authorizing.

Besides what the [Quick Start](../README.md#quick-start) names - PHP 8.4 or newer and its extensions - the production system requires a web server that delivers public files directly and forwards dynamic requests to Nino, HTTPS for all publicly accessible management interfaces, and a writable project root before setup so that the setup wizard can create the still missing project directories. A host that restricts the OPcache API (`opcache.restrict_api`) is allowed: every call the kernel makes to drop a file from OPcache (`opcache_invalidate()`, `opcache_reset()`) is silenced, so that a refusal of the host is no error and no line in the log.

Run the environment check of the wizard on an environment that corresponds to the later hosting. A locally successful installation does not yet prove that the web hosting plan provides the same PHP extensions and write permissions.

## Choose Deployment Model

For small projects, there are two sensible approaches:

1. The website is set up in a protected target environment and only then switched to public.
2. The website is fully set up locally and then transferred as a complete project state.

In both cases the setup wizard converts a fresh checkout into a valid project state once ([Quick Start](../README.md#quick-start)); it is not an update tool for running projects. If you transfer an already configured project, the generated project directories must be fully included in the deployment.

**Security:** If the setup is done on the target system, `/_admin` must be protected by a front-end access control, internal network, or a not yet public environment until the wizard is completed - it has no access protection of its own until its first account exists, and asks for the session of that account from then on ([Setup Wizard](setup.md#who-may-do-what-before-and-after-the-first-account)).

## Webroot and Routing

The entry point of the public website is `index.php`. The workbench `/_admin` has its own (`_admin/index.php`), which serves the setup wizard until the project exists; `/_admin/recovery.php` is a third. The web server must deliver existing static files directly and forward all other website requests to Nino.

For local development, `router.php` takes over this behavior when PHP's built-in server runs (see the [Quick Start](../README.md#quick-start)). It is a development server, not a production configuration.

### Apache

The included `.htaccess` sets these baseline rules, provided the server allows `AllowOverride` for the project:

- Requests that resolve to neither a file nor a directory are forwarded to `index.php`, and `DirectoryIndex index.php` is what answers `/` and `/_admin/`. Without the first, every address but the homepage is the server's own 404; without the second, `/` finds no index file on a host whose PHP configuration does not add one to Apache's list, falls through to the directory listing, and is refused by the rule below. `DirectoryIndex` needs `AllowOverride Indexes`, one class more than the rest of the file - a server that grants the others but not that one answers every request with a 500, so remove that line there and set the directive in the vhost.
- Files with a leading dot are not delivered directly.
- What no page loads is not delivered either: the kernel's classes with their templates and texts (`_nino/Nino/`), the workbench's templates, texts and panels (`_admin/templates/`, `_admin/text/`, `_admin/Nino/`), the setup wizard but for its `assets/` (`_admin/install/`), and the checkout's `docs/` and `history/` each carry a `.htaccess` that denies them, as `app/`, `features/` and `tests/` do; the checkout's `*.md`, `*.neon` and `*.mjs` at the root are refused by a rule of the root file, where they are files. What stays delivered of the tool folders is their public part: `_nino/Nino.css` and `Nino.js`, `_admin/assets/`, `_admin/.cache/` and `_admin/install/assets/`.
- Directories without an index file do not show a file list.
- The HTTP `Authorization` header reaches PHP so that the `/_admin` login can read its Basic credentials. Apache normally hides this header from CGI/FastCGI scripts. Two rules cover that, and the file ships both: `CGIPassAuth On`, and - for where that is not enough - a `RewriteRule` that copies the header into an environment variable. The directive needs Apache 2.4.13 or newer; an older one answers every request with a 500 because it does not know it, so remove that one line there and rely on the rewrite.
- `SetEnv NINO_HTACCESS 1`. A `1` in `$_SERVER` proves the file is applied. Its absence proves nothing: some FastCGI setups and PHP wrappers never pass `SetEnv` through to the script, and leave the variable empty while every rule above is in force. The probe below settles that direction from outside.

#### Every address but `/` and `/_admin/` answers 500

The two that work are the two that need no forwarding: the webroot and `_admin/` are real directories, and `mod_dir` answers them through `DirectoryIndex`. Everything else goes through the rewrite - so a `500` rather than a `404` means the forwarding is running and failing, not that it is missing.

It is an internal redirect loop, and the host's error log says so in as many words: *Request exceeded the limit of 10 internal redirects*. Two things cause it, and the first is one character.

**The rewrite target has to be an absolute URL path** - `RewriteRule . /index.php [L]`, not `RewriteRule . index.php [L]`. The relative form looks like the portable one, since Apache is meant to resolve it against the directory the file sits in, and on some hosts the per-directory prefix `mod_rewrite` strips is not the one it puts back. The substitution then resolves to nothing, Apache retries, and every address that needs forwarding answers `500` while `/` and `/_admin/` keep working. Measured on an IONOS host; the shipped file has the absolute form.

A project served from a subdirectory edits that one line - `/shop/index.php`. No form is both absolute and location-independent, `RewriteBase` included, so the file takes the one that works everywhere and names the edit. That line is the whole of the edit: the kernel reads the directory off the entry script's own address (`/shop/_admin/index.php` for the file `_admin/index.php` is a site at `/shop`), routes the request without it and writes it in front of every address of its own. A site whose path a proxy rewrites, so that the script's address is not the visitor's, names the directory itself - `'/nino/dir' => '/shop'` in `config.php`.

**And the catch-all must not be able to fire on its own result.** `mod_rewrite` runs per-directory *before* the URL is fully mapped, and where `%{REQUEST_FILENAME}` does not hold the mapped filesystem path there, `!-f` stays true for `index.php` itself. `RewriteRule ^index\.php$ - [L]` ahead of the catch-all ends the second pass whatever that variable says; the shipped file carries it too. An `.htaccess` written before these lines existed has neither - add both.

Where `mod_rewrite` misbehaves beyond that, `FallbackResource` does the same job without it and cannot loop by construction:

```apache
FallbackResource /index.php
```

It takes an absolute URL path, so a subdirectory install writes `/subdir/index.php`. Apache 2.2.16 and newer. Use one or the other, not both.

A `500` that survives both never reached the rewrite or never left PHP, and one header tells you which: every Nino response carries a `Content-Security-Policy`, an Apache error page carries none. Without it, read the host's error log; with it, `private/data/logs.<YYYY-MM>.php`.

#### The login form is refused and the password is right

The login form names the status it received, and that status is the first thing to read - only one of the four is about the password:

| | |
| --- | --- |
| `401` | the pair was read and refused. Either it is wrong, or - the case this section is about - it never arrived and PHP saw none |
| `403` | the request did not get through. Either Nino's CSRF guard refused it, or the address is refused before PHP: the endpoint is `POST /.nino/auth/login`, and anything that blocks a path with a dot segment blocks it along with `/.form`, `/.newsletter` and `/.protected`. Up to 1.2.0-beta the shipped `.htaccess` was that anything - see the note below the probe |
| `404` | nothing forwards an unmatched address to `index.php` - see [Webroot and Routing](#webroot-and-routing) |
| `500` | PHP died on the request. The reason is in `private/data/logs.<YYYY-MM>.php` as long as `/nino/error/log` is on, which is the default |

One request tells the two `403`s apart, and it needs no account:

```bash
curl -sS -i -X POST https://…/.nino/auth/login | head -20
```

A `403` carrying a `Content-Security-Policy` header is Nino's own CSRF guard - the request reached the kernel. A `403` without one never did, and the address is being refused before PHP: the dot segment is the usual reason.

The login form reads the same header and says which of the two it got, so the person in front of it is told either to reload the page or that this is a server setting - the `curl` above is how you confirm it from outside, not how you find out.

**On a checkout older than this fix, that reason is the shipped `.htaccess` itself.** Its dotfile deny was written as a bare `<FilesMatch "^\.">`, and Apache stops its directory walk at the first component that does not exist and tests that one: `/.nino/auth/login` was denied as `.nino`, `/.form` as `.form`. Both answered `403` before PHP saw them, on every Apache install the file applies to, while every ordinary address reached `index.php` normally - which is exactly what makes it look like a host rule. The deny is conditioned on the path resolving on disk now, the same line `router.php` and the nginx block below already drew. Replacing the `.htaccess` is the whole fix; nothing in the project or the host has to change.

The `401` is the rest of this section. The symptom is always the same: `/_admin` answers `401` for credentials that are correct. The cause is that the credential pair never reached PHP. This probe says which of the three places it did not arrive in:

```php
<?php
// Drop next to index.php, call it as `curl -u test:secret https://…/probe.php`,
// and delete it again afterwards.
header( 'Content-Type: text/plain' );
echo 'SAPI:                        ', PHP_SAPI, "\n";
echo 'NINO_HTACCESS:               ', var_export( $_SERVER['NINO_HTACCESS'] ?? null, true ), "\n";
echo 'PHP_AUTH_USER:               ', var_export( $_SERVER['PHP_AUTH_USER'] ?? null, true ), "\n";
echo 'HTTP_AUTHORIZATION:          ', var_export( $_SERVER['HTTP_AUTHORIZATION'] ?? null, true ), "\n";
echo 'REDIRECT_HTTP_AUTHORIZATION: ', var_export( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null, true ), "\n";
```

Read it like this:

| | |
| --- | --- |
| `NINO_HTACCESS` is `1` | the `.htaccess` is applied. The rest of this table is then about the header alone |
| `NINO_HTACCESS` is `NULL` | undecided, not negative. A FastCGI setup or a PHP wrapper that drops `SetEnv` leaves it empty although every rule in the file is in force - so settle it from outside instead, with an address that certainly does not exist: `curl -sSI https://…/definitely-not-a-page-12345`. Nino's own 404 page carries a `Content-Security-Policy` header and Apache's own carries none, so a policy means the forwarding rule ran and the file applies. No policy means it does not, and `AllowOverride` is what to fix first: the same file is what keeps dotfiles, `.git/` and the whole `private/` tree from being served, so this is a disclosure question before it is a login question |
| `PHP_AUTH_USER` is set | nothing to do - this is `mod_php`, and the login works |
| `HTTP_AUTHORIZATION` is set | `CGIPassAuth` did its job; the login works |
| `REDIRECT_HTTP_AUTHORIZATION` is set | the rewrite fallback did its job, and `\Nino\Http` reads that variable - the login works |
| all three are `NULL`, SAPI is `cgi` or `cgi-fcgi` | neither rule reached the script. Either the `.htaccess` is not applied (settle that with the two rows above), or `mod_rewrite` is off, or the host runs PHP through a wrapper that drops the header before Apache's own rules apply - ask the host to pass `Authorization` through, or set `CGIPassAuth On` in the vhost |


A separate protection rule lives in `private/.htaccess` and denies that directory outright. It is the one that matters most: `private/` holds `config.php`, the templates, the text and elements they render from, the data your visitors produce, and the stylesheet and script sources the asset bundle is built out of. Without it, a request for `private/templates/page-home.tpl` returns the template source as plain text.

Additionally, check in the hosting configuration how non-existent paths are passed to `index.php`. An `.htaccess` ignored by the server has no protective effect — and for `private/` that is not a hardening detail but a disclosure. If you cannot rely on `.htaccess`, point `NINO_PRIVATE_DIR` in `index.php` at a directory outside the webroot instead; then no server rule is needed at all.

#### The homepage is refused while `/index.php` answers

`/` returns `403` and `/index.php` returns Nino's `404` page. Neither is Nino refusing anything, and together they say exactly where the request stops.

`/index.php` is not a registered route, so the project answers it with its own 404 page - which is the proof that PHP runs and the project boots. The `403` never reached PHP at all: Apache looked for an index file in the directory, found none, and refused to list the directory instead.

Nino answers no `GET` with a `403`. The CSRF guard leaves the safe methods alone, and an address it does not know is a `404`. A `403` on a plain page request is therefore the server's, not the project's, and one look at the headers settles it - every Nino response carries a `Content-Security-Policy`, an Apache error page carries none:

```bash
curl -sSI https://…/ | grep -i 'content-security-policy\|content-type'
```

`DirectoryIndex index.php` is the fix and the shipped `.htaccess` carries it. If adding it changes nothing, the file is not being applied at all - check that first with the probe above, because the same file is what keeps `private/` from being delivered.

**nginx answers the same `403` for the same reason**, and `.htaccess` is never read there at all. So if the probe above says `NINO_HTACCESS` is `NULL` on a host that shows this symptom, the first question is not `AllowOverride` but whether this is Apache: `curl -sSI https://…/` names the server, and `$_SERVER['SERVER_SOFTWARE']` does too. On nginx a directory with no `index` match is a `403` because `autoindex` is off by default, and nothing in the project's own files can change that - the whole configuration is the server's, and the next section is the one that applies.

### Nginx and Other Web Servers

Transfer the same behavior explicitly to the server configuration:

- deliver existing public assets directly;
- forward normal website routes to `index.php`;
- route `/_admin` to `_admin/index.php` and leave `/_admin/recovery.php` to its own file;
- deny access to dotfiles and dot directories;
- **deny `private/` entirely** — it is never requested by a browser, only read by PHP;
- **deny `app/`, `features/` and `tests/` entirely** — the project's own classes and the installed features are server-side source, never requested by a browser, and the suites are run from a shell; each ships its own `.htaccess` for Apache;
- **deny `_admin/install/library/` entirely** — it is what the wizard copies a project out of, server-side source with nothing public in it; the same goes for the install units and libraries a feature brings below `features/`;
- **deny the parts of the tool folders that no page loads** — the kernel's classes with their templates and texts (`_nino/Nino/`) and the workbench's templates, texts and panels (`_admin/templates/`, `_admin/text/`, `_admin/Nino/`) are read by PHP and rendered, never requested by a browser, and a template is no PHP: delivered as it stands it is markup meant to be filled. The setup wizard (`_admin/install/`) is denied but for its `assets/`, which its page loads. What stays delivered of the tool folders is their public part: `_nino/Nino.css` and `Nino.js`, `_admin/assets/`, `_admin/.cache/` and `_admin/install/assets/`. Each denied tree ships its own `.htaccess` for Apache;
- **deny `docs/` and `history/` entirely** — the checkout's manuals and its frozen changelog, nothing a page loads. A project with a page of its own at `/docs` or `/history` deletes the directory and, on nginx, its location;
- **deny the checkout's metadata at the root** — `README.md`, `AGENTS.md`, `SECURITY.md`, `THIRD-PARTY-NOTICES.md`, `phpstan.neon`, `eslint.config.mjs` and every other `*.md`, `*.neon` and `*.mjs` there, where it exists as a file, like the dotfiles - an address of that shape that is no file is a route. `LICENSE` stays delivered;
- disable directory listing;
- forward the HTTP `Authorization` header to PHP. With nginx/PHP-FPM this normally requires `fastcgi_param HTTP_AUTHORIZATION $http_authorization;` in the PHP location;
- do not deliver PHP source and data files as text;
- serve `.webp` as `image/webp` - the kernel writes every derived image as one wherever gd can, and nginx has carried the type in its own `mime.types` since 1.11.

For nginx that is one `server` block. Only the PHP-FPM socket is yours to fill in - everything else is the same on every host:

```nginx
# What answers "/" - and "/_admin/", a directory with an index.php of its own.
# Without it nginx has no index to serve, autoindex is off by default, and "/"
# answers 403 while /index.php answers normally.
index index.php;

# Denied before routed: ^~ short-circuits the regex locations below, so
# nothing under these trees is ever handed to PHP.
location ^~ /private/                { deny all; return 404; }
location ^~ /app/                    { deny all; return 404; }
location ^~ /features/               { deny all; return 404; }
location ^~ /tests/                  { deny all; return 404; }
location ^~ /docs/                   { deny all; return 404; }
location ^~ /history/                { deny all; return 404; }
location ^~ /_nino/Nino/             { deny all; return 404; }
location ^~ /_admin/templates/       { deny all; return 404; }
location ^~ /_admin/text/            { deny all; return 404; }
location ^~ /_admin/Nino/            { deny all; return 404; }
location ^~ /_admin/install/         { deny all; return 404; }
location ^~ /_admin/install/library/ { deny all; return 404; }

# ...but for what the wizard's page loads: the longer prefix wins
location ^~ /_admin/install/assets/  { try_files $uri =404; }

# Dotfiles and dot directories, with .cache/ (the generated bundles), .demo/
# (the demo images) and .well-known/ as the exceptions. Only for paths that
# resolve on disk: /.form and /.newsletter are routes rather than files and
# have to keep falling through - the same line router.php draws.
location ~ /\.(?!cache/|demo/|well-known/) {
	if ( -e $request_filename ) { return 403; }
	try_files $uri $uri/ /index.php$is_args$args;
}

# The checkout's metadata at the root - README.md, AGENTS.md, phpstan.neon,
# eslint.config.mjs and the like - again only for paths that resolve on disk: an address of that
# shape that is no file is a route.
location ~ ^/[^/]+\.(?:md|neon|mjs)$ {
	if ( -e $request_filename ) { return 404; }
	try_files $uri $uri/ /index.php$is_args$args;
}

# An existing file is delivered; everything else is a route and belongs to Nino.
location / {
	try_files $uri $uri/ /index.php$is_args$args;
}

location ~ \.php$ {
	try_files     $uri =404;
	include       fastcgi_params;
	fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
	# The workbench login sends its credentials as an HTTP Basic header
	fastcgi_param HTTP_AUTHORIZATION $http_authorization;
	fastcgi_pass  unix:/run/php/php8.4-fpm.sock;   # yours
}
```

Or avoid the question for `private/` by moving the directory out of the webroot with `NINO_PRIVATE_DIR`; `NINO_APP_DIR` and `NINO_FEATURES_DIR` do the same for the other two - then each of those three blocks protects a directory that is not there any more, which is the stronger arrangement.

The paths and PHP-FPM settings of a specific hosting cannot be guessed reliably, and a panel-generated configuration usually already has a PHP location of its own to merge this into rather than to paste beside. So after setup, check both the routes you want and the direct accesses you do not: the section [Test Forbidden Direct Access](#test-forbidden-direct-access) is that list.

## Write Permissions

Before initial setup, PHP must be able to create directories and files in the project root. The still missing project paths are created by the wizard or, if needed, by the kernel and are not a manually required prerequisite.

During operation, Nino only needs write permissions for actually changeable content. Depending on usage, this includes `private/config.php`, `private/text/`, `private/elements/`, `private/data/`, `private/.logs/`, `private/.backups/`, `private/assets/`, `public/images/`, and `public/.cache/`. The Builder panel (where the feature is installed) additionally needs `private/templates/`; on save it creates the text keys and image slots its sections name. The installer library under `_admin/install/library/` itself remains read-only, as does `_admin/.cache/`'s content once built - the workbench writes its bundles there, so that one directory inside the tool folder needs write access. The project root and PHP source can otherwise remain read-only after installation. Installing a feature from the catalogue in the Features panel is the one exception: it writes `features/` and stages the download below `private/data/.features/`. Without write access to `features/` the panel offers the archive for a manual copy instead, so the directory can stay read-only where features are deployed with the project.

A link that an operator put in a folder that Nino empties - the cache folder pointing at another disk, say - is removed when the folder is cleared and the target of the link is left as it is; Nino makes a folder of its own there when it writes the next time. Grant these permissions to the user under which PHP is executed. World-writable permissions such as `0777` are not a suitable permanent solution. After deployment, the kernel and other PHP source code should not be generally writable.

## Configuration and Application Source Outside the Webroot

By default, the complete private tree including `config.php` lives in `private/`. `NINO_PRIVATE_DIR` moves that complete tree to an existing, writable directory outside the webroot. `NINO_CONFIG_DIR` can additionally point only `config.php` at a different existing, writable directory. `NINO_CONTENT_DIR`, the name `NINO_PRIVATE_DIR` had before 1.1, is refused at boot with a message naming its successor rather than ignored — a deployment written against the old name would otherwise leave the private tree where it is while looking as though it had been moved.

```php
define('NINO_PRIVATE_DIR', '/path/outside/the/webroot/nino-private');
// Or, to move config.php alone:
// define('NINO_CONFIG_DIR', '/path/outside/the/webroot');
```

Enter either definition before loading `_nino/Nino.php` - in every entry point. `index.php`, `_admin/index.php` and `_admin/recovery.php` each boot the kernel on their own, and a constant defined in one of them is not in force for the others: with it in the site's `index.php` alone, the workbench looks for `config.php` under the default path, finds none, and offers the setup wizard on a live site. The three files carry the lines commented out. An invalid explicit path stops boot; Nino never silently falls back to an in-project directory. Moving the complete tree with `NINO_PRIVATE_DIR` removes the need to protect `private/` through the webserver. Moving only `config.php` does not: the remaining private files must still not be delivered directly.

Separately, project-owned PHP classes load from `app/` by default and the
installed features from `features/`. `NINO_APP_DIR` and `NINO_FEATURES_DIR`
point the autoloader at other absolute source directories and must also be
defined before loading the kernel - in every entry point, like the two above.
Each replaces its directory as a whole: a project that points the features
root elsewhere moves its features along, or the kernel skips a module it can
no longer load without a word:

```php
define('NINO_APP_DIR', '/path/outside/the/webroot/nino-app');
define('NINO_FEATURES_DIR', '/path/outside/the/webroot/nino-features');
```

These source overrides do not move configuration or runtime data and do not
need write access in production - a feature's settings live in `config.php`,
its data under `data/`. A project-owned class is looked for in the app root
and nowhere else, a feature's class in the features root - `_nino/` is not a
second location for either. Classes in the kernel-owned `Nino\` namespace,
Nino's own modules among them, continue to load exclusively from `_nino/`.

## Settings for Production

Check in `config.php` or via the workbench's Config panel at least the following keys:

| Key | Production Value | Effect |
|---|---|---|
| `/nino/mode` | `production` | says which of the two modes the project is in; the workbench asks before every deletion and every larger change, and the Config panel writes the four keys below with it when the mode is switched - nothing reads it at runtime, so the keys below are what decides |
| `/nino/error/display` | `false` | suppresses technical error details in the browser |
| `/nino/error/log` | `true` | writes errors for later diagnosis to the log |
| `/nino/session/force-secure-cookie` | `true` if TLS terminates before PHP | enforces secure session cookies behind an HTTPS proxy |
| `/nino/http/proxies` | the proxy's addresses where one sits in front of the site, otherwise empty | decides which address a visitor is counted as, and with it every per-ip limit |
| `/nino/mail/cap` | the default `5`, or higher where the site sends more; `0` only where every sender is trusted | how many calls of `\Nino\Mail::send()` and `sendAll()` one client address may make in an hour - `0` switches the cap off, so a public form sends as often as anyone submits it; the mails an operator sends from the workbench are counted like any other |
| `/nino/form/month-cap`, `/nino/form/hour-cap` | the defaults (`1000` entries in a month's file, `300` submissions an hour for the whole site), the month cap lower where retention times it would not fit the memory limit | the month cap bounds the file: a submission over it is mailed and not recorded; the hour cap bounds the mail the owner can be sent whatever the addresses: a submission over it is refused with a 429; the Submissions panel says which is reached |
| `/nino/admin/backups` | according to operational decision | controls the workbench's daily encrypted backup |
| `/nino/admin/backups-daily`, `/nino/admin/backups-manual` | `3` and `3`; more where the editors need older states | how many daily archives and how many archives made with Back up now the workbench keeps, 1 to 30; the oldest are deleted after the next backup that succeeded |
| `/nino/admin/logs` | according to operational decision | controls the workbench's activity log |
| `/nino/catalogue/url` | the default, or `''` where nothing is to be installed from the catalogue | where the Features panel loads the feature catalogue from - on request only, never on its own; empty switches the catalogue off |

**Behind a reverse proxy** (Cloudflare, a load balancer, an ingress) both proxy keys belong together: `/nino/session/force-secure-cookie` because PHP itself sees no HTTPS, and `/nino/http/proxies` because otherwise `REMOTE_ADDR` is the proxy for every single visitor. Without the second, the site counts all of them as one client - the login cooldown, the per-address mail cap (`/nino/mail/cap`) and a form's rate limit then apply to the whole internet at once. The mail cap does it silently, since a rate-limit refusal is not surfaced as an error; the cooldown does it loudly, and a stranger can trigger it on purpose with wrong logins against account names that need not exist. List the addresses or CIDR ranges of the proxies you operate or pay for, one per line in the Config panel; the visitor is then the rightmost `X-Forwarded-For` hop that is not one of them. Leave the key empty where no proxy is in front of the site: the header is one any client can write, and an entry that is not actually a proxy is what makes it believable.

Error messages should not expose file paths, configuration values, or stack traces in the browser. After switching, check that errors still arrive in a protected log and remain accessible to the operator.

That log is `private/data/logs.<YYYY-MM>.php`, one file per month, with entries older than three months dropped. Read it with a file manager or a shell - the workbench's **Log** panel shows the activity log, not this one. It is where the reason for a bare `500` is, which on a production host is the only place it is: `/nino/error/display` is off, so the browser gets nothing but the status.

**The address mails go out as** is the textfill `/project/mail/address/owner`, which the base unit ships as `[[/project/company/contact/email]]` - so by default every mail this site sends carries the mailbox the project already named, in the `From` header and as the envelope sender. Change it in the Text panel where replies should reach somewhere else; the company address stays what it is.

That address has to be one the sending host may send for. SPF and DMARC are checked against the envelope sender, so a mailbox on a domain this server does not send for is what turns a delivered mail into a rejected or a filtered one - and nothing on the site reports that, because the refusal happens at the receiving end. Where the two differ, the textfill `/project/mail/address/envelope` - shipped empty by the base unit, set in the Text panel like the other one - is the envelope sender, and `/project/mail/address/owner` stays the mailbox replies reach.

Left empty, both are the owner address. Set to something that is not an address, the owner address answers instead and the log says so; where neither is one, the mail goes out with no `From` at all, which is the most reliable way there is to land in a spam folder.

**The outbox of the mail.** A feature may keep a mail in the outbox (`\Nino\Mail::queue()`, see [Mail](development.md#mail)), which every request of the site delivers from after its response. A site that is not visited delivers nothing, and a mail that must not wait for the next visitor is delivered by a cron job, as the user the webserver runs as (the files of the outbox are `0600`: another user cannot read them. The command refuses to run as another user than the owner of `private/data`, with a sentence on its error stream and a code that is not 0; a file that belongs to another user stays unreadable and is neither read nor written over - the mails wait, the log says so once an hour, and only `chown` or removal by that user or root gives it back), that runs `php /path/to/site/_nino/Nino/MailQueue/deliver.php` every minute - with `NINO_PRIVATE_DIR=/path/to/private` (and `NINO_CONFIG_DIR`, `NINO_APP_DIR`, `NINO_FEATURES_DIR`) in its environment where `index.php` defines them. The mails wait in `private/data/mail-queue.php` and are never in a backup, and never brought back by a restore: a restore sends no mail that went out before. The workbench's dashboard shows a mail that was given up on, as it shows one that `send()` could not deliver, and - to an account that may change the configuration, once a mail was queued - says that the cron job has not run yet or has stayed away for more than 15 minutes, with the line for the crontab. The command notes the time of each run in `private/data/.mail-cron.txt`, which is in no backup.

## Secure the Workbench

Before go-live, the accounts must work and have strong passwords:

- `/_admin` is the one management interface - developers and editors sign in with their own accounts. A **Developer** account holds `/*`, an **Editor** account the Content permissions only; the [`/_admin` manual](_admin.md#login-accounts-and-roles) lists every permission.
- `/_admin/recovery.php` asks for the recovery password set in the wizard's last step and offers a restore, setting the password of an account and creating one with full access. The Recovery password tab of Users changes it. Keep that password where the developer accounts' passwords are not.

Grant editor permissions as narrowly as practically possible; the accounts the wizard creates are developers, and additional accounts usually do not need that scope. Keep the number of developer accounts small.

HTTPS protects not only login data but also session cookies and all editorially transmitted content. Permanently redirect HTTP requests to HTTPS and only test login via the final public address.

Additional web server protection for `/_admin` - such as IP allowances or HTTP authentication - can form a useful second barrier under suitable operating conditions. It does not replace the accounts. The Builder is a feature, so its whole directory can go from `features/` - which is the point of it being one; the workbench itself stays, because the editors work in it.

## Backups and Restoration

With activated backups, the workbench automatically creates an encrypted backup on the first authenticated request of the day. The backup is an emergency tool, not a version history: it keeps the newest **three** daily archives, stored under `private/.backups/`, and the newest **three** archives that **Back up now** in the Backups panel adds, each named by date and time and marked `-manual` (`2026-11-15-120000-manual.php`; an archive made before the mark existed has the name without it, is listed and counted as made by hand all the same and is renamed by nothing). Both numbers are the project's: `/nino/admin/backups-daily` and `/nino/admin/backups-manual` in `config.php` or in the Config panel, a number from 1 to 30 (a larger one counts as 30, a text that is a number as that number, anything that is none or less than one as three). Older archives are deleted only after a backup that succeeded, so a run that fails never costs the last usable archive, and the archive that was just written is never among them (a name later than the new one's, left by a clock that was ahead, counts as the oldest); the safety snapshots a restore makes are counted apart (the newest three); the snapshot of a restore that removed files carries a mark and is not counted among the three, and the newest `max( 3, daily archives kept )` of the marked ones stay. A project that had more archives loses the ones over the new limit at its first successful backup after the update. The archives are encrypted with AES-256-GCM, the key lives under `private/.auth/`.

The name of an archive made by hand and of the safety snapshot of a restore is the second it was made in (`pre-restore-2026-11-15-120000`), and a name is taken once: where an archive of that second is there, a second one waits for the next second - at most two seconds, after which the answer is that the archives carry a later time than the clock of the server (`backups_clock`: nothing was made, a restore has not begun) - so that two clicks in one second are two archives and the safety snapshots of two restores are two snapshots. The restore takes the name of its snapshot, with that wait, before it takes the locks of the writers. An archive is put in its place by a link that fails where the name exists, and never over another.

To keep a copy outside the server, **Download** on a row of the Backups panel saves that archive as it lies - encrypted, named after the host, the date and the kind, such as `backup-example.com-2026-11-15-120000-manual.php` - then keep the **recovery key** apart from the archives. The setup wizard shows the recovery key once, at the end of the installation, and goes on only after it was confirmed as saved: a button copies it, another saves it as a text file made in the browser, and nothing shows it again - not the workbench, not a later visit to the wizard, which is locked. It is the key the archives are encrypted with: the value of `/nino/backup/key` in `config.php`, which the wizard makes at that moment so that the key it shows is the one that is used, and its copy in `private/.auth/backup-key.php`. A text in `config.php` that is no key (not base64 of 32 bytes) is not copied: the copy keeps the key it holds, the Backups panel restores with it, and no backup is made until `config.php` holds a key (`backups_key_config`). Where the entry is missing or is no text and the copy holds a key, the workbench and the setup wizard alike write the key of the copy to `config.php`, so that the archives made before still open; only where there is no copy (the file or its folder is not there, or the file is empty) a new key is made, written to `config.php` and copied. A copy that cannot be read, or whose content is no key, makes no new key: the backup fails (`backups_key_copy`), the wizard shows no key, and nothing is written over the copy. An archive cannot be opened without it, and it is in the archive's own `config.php` as well, which is of no use there. A project that was installed before the wizard showed it has no screen for it: its key is the value in `private/.auth/backup-key.php` between the quotes, which is `/nino/backup/key` in `config.php`, and it is to be kept apart from the archives the same way. To get an archive back into the same project, **Upload an archive** below the list, or put the file into `private/.backups/` by SFTP under the name of the date and the kind (`2026-11-15-120000-manual.php`, without the `backup-<host>-` in front), where the list picks it up like any other.

Download and upload need full access (`/*`, in the default roles the Developer), on top of the permission of the Backups panel: a download is every datum of the project in one file, and an upload with a restore brings back any state with the rights the accounts held then. An account with the panel's permission alone sees the list without the two buttons and is answered 403 by the actions; **Back up now** and a restore of an existing archive need the panel's permission as before.

A download is sent in pieces, so that an archive of any size costs the memory of a piece, and is allowed while a backup or a restore runs: an archive is written whole under another name and put into its place by a link, which fails where the name is there, so that an archive is never replaced by another. The upload takes only a file named with the date of a backup (a daily one, or with the time, with or without `-manual`, a host in front of it as the download puts it; a snapshot of a restore is not uploaded), refuses a name that exists, writes the stub of the archive itself after reading what was uploaded as nothing but base64 between its two constants - so that php never runs what was uploaded - and keeps the file only if the key of the project opens it (an archive of another project, or one changed since the download, is refused - the answer sends the person to `recovery.php`, where the key of that archive can be typed) and it holds a gzip; while a backup or a restore runs it is turned away. It is as large as `upload_max_filesize` and `post_max_size` allow, which the panel says; opening takes a chunk of memory of the file whatever its size (an archive of an older Nino, format 1, is read whole and needs about one and a half times its size, which the panel says where the memory limit does not carry it). Above the limit of the upload, SFTP is the way. An upload deletes nothing, and the archive counts in its kind: the next backup that succeeds deletes it if it is not among the newest of its kind the project keeps, which the panel says after the upload. The archive holds `config.php`, `text/*.php`, `elements/*.php` and the directories named above; a file of another kind in `elements/` is not part of an archive.

To restore on a new installation - a project that takes the place of a lost one - the emergency needs no SFTP:

1. Install the project anew and keep its own recovery key as well; it is shown in the last step. The wizard sets the recovery password there too.
2. Open `/_admin/recovery.php` and enter that recovery password.
3. Under **An archive from a file** choose the archive that was downloaded earlier and type the **recovery key of that archive** - the one of the project it came from, not the new one - into the field above it. The key is typed once, is not stored and not written to the activity log, and is hidden unless the box beside it is ticked.
4. **Restore from the file**. The file and the key go in one request; the file is held for this restore alone and is deleted when it ends. Nino takes a snapshot of the new project first.
5. Sign in with the credentials of the old project, which the archive brought back: its accounts, its texts, its key. The recovery password stays the one of the new project, as it is no part of an archive.

An archive over what the server takes in an upload (`upload_max_filesize` and `post_max_size`, which the page names) is put into `private/.backups/` by SFTP, under its date as the name, as above; it is then restored from the list on the same page, with its key typed into the same field. That is the only step that needs SFTP.

The key is typed on `recovery.php` and nowhere else. The Backups panel takes no key and opens an archive with the key of the project alone: an account with full access can upload an archive only if the project's own key opens it, and it can restore only what the project itself made. Typing a key is a different thing than holding the account: the recovery password is a second secret, set in the wizard, changed only with the old one and locked after five wrong tries for an hour. Ten tries of a typed key an hour, counted for the page as a whole (`data/recovery-key.php`), are allowed - a key is 256 bits and is not guessed, but each try reads an archive to its end, and the door is open to whoever knows the recovery password - and one that opens its archive lets the count go. A key of the wrong shape (it is 44 characters of base64 ending in `=`; spaces and line breaks are ignored) is refused before it counts.

An archive that is opened with a typed key is not taken on trust. The project's own key proves that the project made the archive; a typed key proves nothing about what is in it, and what a restore puts into the project is run by php (`config.php` at every request, the texts, the elements and the data files, `nino.php` the moment the restore reads it) or served by the webserver as it lies (`images/`). So before anything is read or copied, and before the snapshot, every `.php` file of the archive must be what Nino writes - `<?php`, comments and one `declare(strict_types=1);` where there are any, `return` and an array (`array (` or `[`) of single-quoted strings, numbers, `true`, `false` and `null`, with comments between its tokens, and nothing else: no name, no variable, no call, no other statement - and a file below `images/` must be a picture (`jpg`, `jpeg`, `png`, `webp`, `gif`, `avif`, `ico` or `svg`) with no `.php` in its name and no dot at the start; an `svg`, which a browser runs as a document when it is opened by its address, must be a drawing: no script, no embedded or fetched document, no event attribute, no reference but to the file itself, no document type, and no css that fetches (`@import`, a `url(` that is not `url(#…)`, a font face) in a `style` element or a `style` attribute. An archive that holds anything else is refused with a 422 that names the file, and the project is as it was. The rule is a check of the text, strict where it is a grammar (the data files) and a judgement for the `svg`. The accounts, the texts and the settings of the archive are data like any other: whoever restores an archive brings back the accounts it held with the rights they had, which is what the restore is for.

A run, the automatic one or one by hand, and a restore of the Backups panel, which takes a safety copy first, end with their reason before they write or remove anything while a feature that is switched on has a manifest the kernel refuses: the data that feature owns cannot be named, and an archive without it would be missing it without a word. The answer is `backups_feature_refused` with the directory of the feature, which the Backups panel words in the interface language - and for the daily run in the notice of the day - and the Features panel says why the manifest is refused; mending the manifest lets the next run through. A directory named like a module of the kernel or of the workbench is no such feature, and `recovery.php` asks nothing of the kind. A feature that is switched on and whose folder is not there has no manifest either, and what it keeps below `data/` cannot be named: a backup by hand and a restore of the panel go through, and their answer carries the note `backups_feature_missing` with the directories as `features/<name>`, which the panel says after what was done.

The automatic backup makes one attempt a day. It writes a note of the attempt into `private/.backups/` before it starts, and while that note is from today and today's archive is missing, no later request tries again: a request that ends inside the backup - the server's memory or time limit - therefore costs that one request and not every request after it. A run, the automatic one or one by hand, keeps a record of itself in `private/.backups/` while it lives, with the time it began and the number and size of the files it has to pack; a run that ends by itself removes it. When php ends a run - the time limit, the memory limit - the record stays and says which of the two it was, and the Backups panel shows it at its next call, with the limit, the time the run began and what it had to pack; a run that the server killed without a word is shown as one that did not end. The files are packed in one pass, each read in pieces, so the time grows with the amount of data and not with the square of the number of files, and a single large file is no problem for the memory limit; the compressed archive is sealed and written in chunks of 256 KiB, and opened, checked, restored and sent the same way, so no size of the data is a size of the memory: a project of 500 MB of files is archived, uploaded and restored with the memory of a few megabytes above what php holds anyway, at any `memory_limit`. What a run needs is room on the disk, and more than the size of the files: packing holds the tar and what it copies from, so the temporary directory of php takes twice the bytes of the files (measured with a small tmpfs: 82 MB for 41 MB of files that do not compress), and where the archive is written to the same disk the compressed archive and the sealed one lie together once the tar is gone, which makes it 7/3 of the bytes. Nino asks the disk that before it packs anything, with 512 bytes for each file and a reserve of 4 MB, and refuses at once - with the sizes in the message and a sentence of the panel's own - where it has less; a system that does not say how much is free is not asked again. The check is the worst case for files that do not compress, so a disk that is nearly full may refuse a site of text that would have fitted. A disk that fills up all the same, because something else writes to it, ends the run with the notice of a write that failed, the record of the run says that the disk ended it, and no half archive stays. A restore asks the same before it opens the archive: twice the plain archive, which is three quarters of the file where it does not compress, and the room a backup of the project needs on top, for the safety snapshot; an upload asks for the room of the file in the directory of the archives. The disks the files are copied back to are asked as well, once the archive is unpacked and the exact sizes are known: for each disk what its files grow by, less the files they replace, and the reserve - where the pictures lie on a disk of their own, that disk is asked. A write that fails while the files are copied back, or a file that is shorter than its source afterwards, is never answered with success: the answer is a 500 that says the restore is done in part and names the archive of the list that holds the state before (the safety snapshot, `pre-restore-…`), which restores that state when there is room again, and the activity log says so. A disk that fills while the tar of a backup or of that snapshot is made - PharData reports it as a notice, which the error handler of the kernel would answer by ending the request - is caught by a handler of the step itself and ends the run as any write that failed: a code of the panel's, the record of the run says `disk`, nothing half stays. The archives may lie on a disk of their own, which is asked for a third more than the bytes of the files before anything is packed. A restore that php or the server ends leaves no plain archive behind: what it made in the temporary directory is removed when the request ends, and an upload takes its copy with it. When the attempt did not happen the Backups panel says so, with the reason where there is one, and **Back up now** is the way out: an archive made by hand lifts the stop, and the next request may try the daily one again. A run that the time limit ends leaves no half archive: the file it was writing is removed when php ends the request, and one that a kill left is swept by the next run when it is a day old. **Back up now** takes the lock of the daily run and of a restore: a second click at the same moment, or a click during a restore, is answered with a message that a backup or a restore is running.

The one exception to the single attempt is a run that ended because a file of the project could not be read or changed while it was packed (`backups_source`, see [Data, backup and restore](features.md#data-backup-and-restore)): that is a moment of the project and not of the request, and the next request makes one more attempt the same day, the last of that day. Its note is written before it starts like the first one's, so a retry that ends in the server's limit or fails is the last of the day. A file whose name the archive cannot carry (a question mark, which PharData cuts) is no `backups_source`: it is left out, the stamp names it under `unfit`, **Back up now** answers 200 with the notice `backups_unfit`, and a restore never removes it.

A daily archive that is made and lacks files - files that the request held open, or files whose names the archive cannot carry (a `?` in a name, for example) - leaves a note of the day in `private/.backups/` with the code `held` or `unfit` (both in one note where both apply). That note is no failed attempt and causes no second attempt; the Backups panel names the files, and the note ends with the archive of the day or with the day.

An archive is a file of chunks, each sealed by itself with AES-256-GCM (`\Nino\Backup\Seal`): a header of 24 bytes - the magic `NinoBak` and the version 2, the size of a chunk, a nonce of 12 random bytes - and then the chunks of the compressed archive, each followed by its tag of 16 bytes, all of it base64 between the two constants of the stub. The nonce of a chunk is the nonce of the header plus its number, and what a tag covers besides the chunk is the whole header, the number of the chunk and a byte that says whether it is the last one. A chunk that is moved, repeated or left out, an end that is cut off or a byte that is added, a chunk of another archive made with the same key and a changed header each fail the tag of the chunk they touch, and a restore uses nothing of an archive before every tag of it has held: the plain archive is written to a temporary file as the chunks are read and looked at only once the file has been read to its end. The construction is the usual one for a stream and uses `openssl_*()` alone. An archive made by an older Nino - one tag over the whole of it - is read and restored as before and no longer written.

The temporary files of a backup, of the safety snapshot and of a restore are made in the temp directory of php, under names that carry the project's own mark (`ninobackup-<mark>-…`, `ninosnapshot-<mark>-…`, `ninorestore-<mark>-…`), and are removed as soon as they are not needed any more. What a run that php or the server ended leaves there, the next backup or restore of the same project removes: only files with that project's mark, never what other sites or other programs keep in the same directory, and never the files of a run that is going on - each run holds a lock on its main file for as long as it lives, and the system takes it away with the process. Files of the older names, `ninobackup…` without a mark, belong to no project that can be told and stay; they can be deleted by hand.

What the built-in backup carries is what the project writes - texts, elements, pages, the pictures, and the data a feature owns under `data/`, however large: a feature that keeps its members, its receipts and their attachments there has them in every archive, and the archive is as large as they are. It is the editors' undo for the content of a site and no backup of a server, and what the size changes is the time (about 15 seconds for 500 MB that do not compress on the machine it was measured on, and the time limit of the request ends a run that takes longer, which the Backups panel names) and the room on the disk, not the memory. A project that wants more than that - a copy of the whole project directory, the keys under `private/.auth/` among it, taken by the host or by a script that does not run inside php - needs a backup at the level of the server or the hosting.

A feature that keeps a database under `data/` that is written in place - SQLite in write-ahead mode - hands the run a copy of it that is whole before anything is packed, by a callback of `'/nino/admin/backup'` (see [Data, backup and restore](features.md#data-backup-and-restore)); the same copy is made for the safety snapshot of a restore. A run is refused with the feature named when a callback throws or hands over what is not its own, and it counts the room the copies take. A feature without the callback has its file packed as it lies, which is whole for a file that is replaced by a rename and not for a database that is written to.

An archive holds what the workbench writes: `config.php`, the texts, the elements, the pictures of the image slots and of the elements, the pages and the frames in `templates/` (the Builder writes the `page-*.tpl`), the look in `assets/` (`style.css`, and a `theme.css` where the project has one) the blocks the project wrote itself (`private/blocks/`, in the archive `blocks/`; not the themes of `private/packages/`, which come from the catalogue again, and not a folder `private/themes/`: an archive that has a `themes/` is refused as a whole), the fonts that are installed (`public/fonts/`, in the archive `fonts/`) and the `data/` a project accumulates - the submissions of its forms, its error log and the files a feature names as its own. Of the blocks the files of a block are in - `*.json`, `*.tpl` and the pictures of its slots (`*.svg`, `*.webp`, `*.png`, `*.jpg`) - and of the fonts the font files (`woff`, `woff2`, `ttf`, `otf`), the `font.json` and the licence as text (`.txt`) - a `.css`, `.eot` or `.svg` that somebody put into a font folder of their own is not carried -, none of them in a hidden folder or with a script extension anywhere in its name (`x.php.woff2`): the work folder an install of a font makes (`public/fonts/.work-…`) is not. A restore puts them back where they were and removes the blocks and fonts made after the archive where the archive names the tree whole (its folder was there and could be read, or was certainly not there, when it was made); an archive that does not name it leaves them. Every `*.tpl` in `templates/` is in it, whatever its depth - the templates a module or a feature keeps in a folder of its own, `templates/crm-portal/list.tpl`, as well as the pages and frames directly in it - a developer's own among them, which git versions as well: a restore puts it back as it was archived and makes the folder where it is missing. Only templates: a directory that is called `x.tpl`, a link and a file with another extension are none, at any depth. Neither the code nor the project's own PHP is in it - `_nino/` and `_admin/` come from the release, `app/` and `features/` from git or the catalogue - and neither is the activity log. An archive also names the state it comes from, in a note of its own, `nino.php`: the version of Nino and of each feature that is switched on. A restore from another version of Nino says so in the Backups panel, which also writes it to the activity log, and on the recovery page.

On a website with the Theme feature the working theme, the themes of the project's own stock, the states and what the website reads of them lie below `private/data/theme/`, which the feature names as its own `data/` folder, so that it is in every archive. The way back after a change of the look is a state of the Theme panel, which the feature saves before every hard change, and not a backup: a restore puts back the content, the accounts and the data of the other features with it. A restore does put `private/data/theme/` back as a whole - the files the archive has replace those on disk, the states come back with it, and a file made there after the archive is removed, since the manifest of the feature answers neither the backup nor the restore - whether the feature is switched on or off; where the archive was made while the folder was not there, the folder is removed. Whatever has a dot at the start of its name is in no archive and is never touched by a restore: a `.git` in `private/data/theme/`, beside `current/`, stays where it is on the disk and does not travel with a backup to another server.

Restoration is done in the Backups panel, or - when no account works any more, or the archive is one of another project - on `/_admin/recovery.php`. Before restoring, Nino creates an additional backup of the current state so that an accidentally incorrect restoration does not immediately destroy the previous state. A restore puts each file of the archive over the one on disk, except a database of a feature that another process holds a lock on, which it leaves as it is and names in its answer (`backups_restore_inuse`; see [Data, backup and restore](features.md#data-backup-and-restore)), and removes a file the archive does not have where the archive names the tree whole (texts, elements, templates, assets, pictures, blocks, fonts, and folders below `data/` named by a feature whose manifest does not name `/nino/admin/backup` or `/nino/admin/restore` under `answers`, switched on or off). The folders of a feature whose manifest answers one of the two are not swept: where such a feature is switched off and the archive switches it on while the folder holds files the archive does not have, the notice `backups_restore_switched` names the folder, and the files stay until somebody removes them by hand. Where a callback of a feature failed, only the `data/` folders of the features without a callback are swept and no tree; where a failed callback had taken a file out of the staging, one that no feature owns failed, or a file was left, nothing is. It leaves hidden files, links, trees or folders that are links or lie below one, files no backup carries, files written in the second the list was made or later, names the archive cannot carry, and everything for an archive without the `whole` note in `nino.php` (made before this change) or of another project. It removes nothing when the restore was done in part. Each removed file is in the safety snapshot, which is marked and kept; the notice carries `removed`, `kept` (files left, also `backups_restore_stale`), `unfit`, `switched` and `snapshot`. The accounts' sessions are part of an archive, and a restore ends the session of whoever made it either way, whether the archive still has that session or not: the Backups panel says so before it asks, and afterwards shows a dialog with the date and one choice, to the login. A restore writes its line to the activity log - the account that made it and the archive - and the line of one that failed, with the status; the activity log is no part of an archive, so the line is there after the files were put back. A restore reads the names of the archive's entries before it unpacks anything, and refuses the whole archive, with a 422 and without a snapshot, when one is a link, an absolute path, a path with `..`, a name with a NUL byte, a path that starts anywhere but at `config.php`, `nino.php` or one of the directories an archive holds, or - below `templates/` - a file that is no template or a directory called like one: the answer is `backups_archive_entry` with the entry as the one param (printable ascii, cut), which the recovery page names after its sentence. It reads the headers of the tar and, once the archive is unpacked into the staging directory and before the snapshot, the files that really came out of it, with the same rule; only somebody who holds the archive key can make such an archive. Only one restore runs at a time, and not while the automatic backup is being made: a second one, in the panel or on the recovery page, is answered with a 409 and copies nothing, the panel keeps its buttons off while one runs, and the automatic backup leaves its turn to the next request. A link that points out of the folders `open_basedir` allows is never followed, by a backup or by a restore: the backup leaves it out, and a restore does not put a file back below it and names it with the entries whose copy is not whole (`cut`, answer `backups_restore_partial`).

A file whose name the archive cannot carry - a control character below 0x1a, `*`, `?`, a backslash, bytes that are not UTF-8, or a name or path too long for a tar header (the name part over 100 bytes, or the whole path over 256) - is left out of the backup and of the safety snapshot of a restore, and the backup is made all the same. The Backups panel and the recovery page name the files in a sentence (ten at most, cut), the error log has one entry for each run that names them whole up to about 4 KiB and says how many more there are, and the stamp of the archive holds every name. A restore never removes such a file and never overwrites it, also where the archive itself holds an entry of such a name (an archive of another version or one put together by hand): that entry is not put back, whether or not the project has a file of that name, and is named. A restore puts the month's log of errors (`data/logs.<year>-<month>.php`) back from the archive without taking a lock of it, so a line that was recorded after the archive was made can be lost. Rename a file to have it backed up.

These backups protect against many editorial errors but are not a complete hosting backup. A reliable backup strategy additionally copies the entire project, including configuration, texts, elements, templates, assets, images, and the keys necessary for restoration, to a separate location regularly. Test the restoration before it is needed in an emergency.

## Tests Before Go-Live

This is what CI (`.github/workflows/ci.yml`) runs, in its order: PHP 8.4, Node 22, PHPStan 2.2.13 and ESLint 9.39.0. Run it with the same PHP major version that will later run in production:

```bash
find . -name "*.php" -not -path "./.git/*" -print0 | xargs -0 -n1 php -l
find . -name "*.js" -not -path "./.git/*" -print0 | xargs -0 -n1 node --check
for dir in app features; do [ -f "$dir/.htaccess" ] || { echo "$dir/.htaccess is missing"; exit 1; }; done
phpstan analyse --no-progress --memory-limit=1G
npx --yes eslint@9.39.0 .
for test in tests/*-smoke.php; do php "$test" || exit 1; done
for test in features/*/tests/*-smoke.php; do [ -e "$test" ] || continue; php "$test" || exit 1; done
for test in tests/*-js-smoke.js; do node "$test" || exit 1; done
```

Every file under `tests/` is a standalone script that creates an isolated sandbox directory; every PHP suite loads `tests/harness.php` for it, and so does a feature's own test, from the checkout it sits in or the one `NINO_ROOT` names. A PHP suite is named for its module or panel - `auth-smoke.php`, `http-smoke.php`, `admin-text-smoke.php` - and the first loop runs every `tests/*-smoke.php` in alphabetical order, so a suite added needs no edit here or in `ci.yml`. The `.htaccess` loop is a guard rather than a test: a checkout holds nothing in `app/` and `features/` but that file, which keeps the directories and denies them to a browser. The loops end with `|| exit 1` because a bare loop answers with the last file's status alone. `[ -e "$test" ] || continue` is for a checkout that ships no feature: `features/*/tests/` then matches nothing. PHPStan reads `phpstan.neon` (level 5: the kernel, the workbench, `app/` and `features/`, without a feature's own tests); `phpstan-baseline.neon` lists the findings that were open when the check arrived, so only a new finding fails - fixing one means removing its entry, and a new finding is never added to silence it. ESLint reads `eslint.config.mjs` and checks the browser scripts for undefined names, unused code and `==`. Neither is a dependency of the product: there is no `composer.json` and no `package.json`.

A second CI job, `features`, clones the catalogue [dapeio/nino-features](https://github.com/dapeio/nino-features), copies every feature of it that this kernel can run into the checkout, validates their manifests and runs their own tests and PHPStan against it - the gate against a kernel change that breaks a published feature. The catalogue's CI does the reverse, against Nino's `main` and its latest tag.

The smoke tests do not replace project-specific acceptance testing. Additionally, check in the browser:

- all public routes and the error page;
- every active language and language switching;
- responsive display and used images;
- forms including validation, sending, and error messages;
- login, logout, and the permissions of an editor account in `/_admin`;
- a developer account's access to the Structure and System panels;
- access and unchanged round-trip in the Builder, where the feature is installed;
- writing and reloading editorial content;
- behavior behind CDN, proxy, or cache, if used.

## Test Forbidden Direct Access

A successful call to the homepage does not yet prove that sensitive files are protected. Check with unauthenticated requests that the following categories, in particular, are not accessible as source code or directory content:

- dotfiles and dot directories;
- `config.php` and PHP data files;
- hidden log and backup directories;
- internal files from `_nino/Nino/`, `_admin/templates/`, `_admin/text/`, `_admin/Nino/`, `app/`, `features/` and `tests/` that are not intended as public assets - a template such as `/_admin/templates/page-login.tpl`, a module's mail body and a feature's install unit among them;
- any file below `_admin/install/` but its `assets/`, and below `_admin/install/library/`;
- `docs/`, `history/` and the metadata at the root, `/README.md` and `/phpstan.neon` among it;
- `_admin/install/`, after it has been removed.

The expected response may be `403` or `404` depending on the server. The decisive factor is that neither content nor directory list is delivered. The other direction is as much a part of the test: `/_nino/Nino.js`, `/_admin/assets/style.css` and, until the wizard is removed, `/_admin/install/assets/script.js` still answer `200`.

## Updates and Rollback

Treat a Nino update like a change to the specific website project, not like blindly updating an interchangeable CMS core.

1. Secure the current production state outside the webroot. A backup archive is a part of that and not the whole: it holds what the workbench writes - the configuration, the texts and elements, the pictures of the image slots and of the elements, the pages and frames in `templates/`, the look in `assets/`, the project's own blocks and the installed fonts, and the data the project accumulates - and none of the code (see [Backups and Restoration](#backups-and-restoration)), so what is secured here has to be the whole project: the code a rollback puts back and the project's own directories.
2. First transfer the change to a development or staging environment.
3. Keep project-owned PHP classes in `app/` (or `NINO_APP_DIR`) and compare only deliberate kernel changes with the new state. Code is everything but the project's own state: everything except `private/`, `public/`, `app/`, `features/` and the directories that `NINO_*` moved elsewhere. That is `_nino/` - Nino's optional modules under `_nino/Nino/Modules/` included, since a project switches them on or off in `/nino/modules` rather than editing them - and `_admin/`, `tests/`, `docs/`, `history/` and the files at the root: `index.php`, `router.php`, `.htaccess` and the metadata. They are replaced together, wholesale; the workbench holds no project state - the accounts live in `config.php`, the recovery secret in `private/.auth/pw.php`. A release that changes `.htaccess` - [the refused login form](#the-login-form-is-refused-and-the-password-is-right) describes such a fix - arrives only this way. The exceptions are the deny rules an update does not replace: `app/.htaccess` and `features/.htaccess`, and `private/.htaccess`, which the wizard copied from `_admin/install/library/base/private/`; a release that changes one of them is taken over by hand. The new `_admin/` brings `_admin/install/` with it: remove it again once the update is in place and an account has signed in to the workbench once - the [Go-Live Checklist](#go-live-checklist) wants it gone. That first request is the one place an update reaches the project's texts: once for every kernel version (`/nino/install/texts` in `config.php` holds the version it ran for, and is absent on a site that was set up before it), the words of the base unit in `_admin/install/library/base/text/` are merged add-only into the project's `private/text/` files for every language the site serves - a key the project has stays as it is, a language the unit has no words of gets its keys empty - and the activity log says how many keys were added, when any were. Templates and files of the unit are not touched. A feature is updated on its own: press **Update** on the Available tab of the workbench's Features panel, or replace its directory under `features/` with the new release by hand and press **Update** on the feature's own screen on the Active tab - a feature that is switched off takes the update when it is activated. The feature's install unit adds what is new and overwrites nothing the project has, and the feature migrates its own data before the new version is recorded; see [the upgrade hook](features.md#updates-and-the-upgrade-hook).
4. Run the smoke tests of the new state - the `tests/` of the release that was just put in place: the suites of the old one are written for the old kernel and run red against a new one by design - and project-specific acceptance.
5. Transfer the tested state and keep the previous version for rollback.

For an update that cannot happen invisibly, switch the System panel's Maintenance on beforehand and back off once step 4 has passed on the live state - a signed-in account still sees the site throughout, so the check itself does not need the switch off first. A backup taken while the mode is on holds it: restoring that backup puts the site into maintenance.

The look of a site is the project's from the day the wizard ran. The three files of [the look](setup.md#the-look) - `private/assets/style.css` and the two frames `private/templates/frame-header.tpl` and `frame-footer.tpl` - were copied by the wizard, so an update leaves them as they are, and a release that changes the delivery changes it for the installations that are set up from then on. The delivery is the same three files in the release, in `_admin/install/library/base/assets/` and `_admin/install/library/frame/templates/`. Where the files on disk are still the delivered ones they can be taken over by hand - before `_admin/install/` is removed again - and a project that changed them merges what it wants from the release's files. `Nino.css` and, where it is switched on, the standard parts of the feature Basis are code, `_nino/` and replaced with it: a project that wants another look turns the tokens in its own `assets/style.css`, which an update never touches.

Rolling back the code alone - `_nino/`, `_admin/` and the rest of what is code put back, the project's state left as it is - is clean as long as no page uses what the new kernel brought. A component the old kernel does not know is not run by it and stands on the page as text. An attribute it does not know is ignored and a value outside the options it has is read as the default, so the section renders, but without what is new. Either way the Builder cannot read the section it is in. The Builder's page list is the check: it marks a page it cannot read as sections and says why. Where a page uses something new, the project state secured in step 1 belongs to the rollback, and what was written since the update is gone with it - unless the pages are taken back to what the old kernel knows first.

Nino uses one project layout: private files belong in `private/`, browser-facing
files in `public/`, project-owned PHP source in `app/`, and installed features
in `features/`. It does not migrate alternative directory layouts during a
request. `NINO_PRIVATE_DIR` can move the complete private tree, `NINO_APP_DIR`
can replace the project application root and `NINO_FEATURES_DIR` the features
root. A non-`Nino\` class resolves against the app root and nowhere else -
`_nino/` holds the kernel and nothing of the project's own.

Security fixes appear on `main`; there is currently no separate LTS line. Therefore, plan updates as active project maintenance and check `SECURITY.md` and the commits since your version before an update (`git log --oneline <your tag>..`; up to 1.7.0 the changes are in `history/CHANGELOG.md`).

## Go-Live Checklist

- [ ] PHP version and extensions meet the requirements.
- [ ] Public routes are correctly forwarded to Nino.
- [ ] Dotfiles, dot directories, and PHP data files are not directly accessible.
- [ ] On Apache: the `.htaccess` is actually applied — `$_SERVER['NINO_HTACCESS']` is `1`, or, on a host that drops `SetEnv`, an address that does not exist answers with Nino's own 404 rather than the server's. Everything below that relies on `.htaccess` is worth nothing if it is not.
- [ ] `app/`, `features/` and `tests/` are not served — each carries its own `.htaccess`; `/tests/http-smoke.php` must answer `403` or `404`, never a list of checks; verify with a request for a file of an installed feature, e.g. `/features/Newsletter/install/templates/mail-header.tpl` once the catalogue's Newsletter feature is in place - a checkout ships no feature, so there has to be one to ask for.
- [ ] The kernel's classes, templates and texts (`_nino/Nino/`), the workbench's templates, texts and panels (`_admin/templates/`, `_admin/text/`, `_admin/Nino/`), `docs/`, `history/` and the metadata at the root are not served — each tree carries its own `.htaccess`, and the root file refuses `*.md`, `*.neon` and `*.mjs`. `/_admin/templates/page-login.tpl`, `/_nino/Nino/Http/Http.php`, `/docs/deployment.md` and `/README.md` must each answer `403` or `404`, while `/_nino/Nino.js` and `/_admin/assets/style.css` still answer `200`.
- [ ] `private/` is not served — its own `.htaccess` denies it, and each PHP file inside carries a 403 stub; verify both apply on your webserver, or move the directory out of the webroot with `NINO_PRIVATE_DIR`. The templates and the asset sources are not PHP and have only the server rule.
- [ ] Directory listing is disabled.
- [ ] The setup wizard was able to create the project directories from the writable project root itself — a checkout ships neither `private/` nor `public/`, so the first step of the wizard is where that is confirmed.
- [ ] Write permissions are limited to the required paths after setup.
- [ ] The setup wizard was fully completed and `_admin/install/` subsequently removed from production.
- [ ] Developer and editor accounts are tested, and the recovery password is stored safely.
- [ ] The Builder is either removed from `features/` or consciously kept, and each role has the step of it that it needs and no more: content, design or development, beside the door to the panel.
- [ ] Editor accounts only have the necessary permissions.
- [ ] HTTPS and secure session cookies work at the final address.
- [ ] Error display is disabled and error logging is checked.
- [ ] Smoke tests and browser acceptance are successful.
- [ ] Backups are running, additionally stored externally, and can be restored.
- [ ] Every feature the site needs is activated in the Features panel and shows no pending update; every feature it does not need is deactivated.
- [ ] The previous project state is available for rollback.
