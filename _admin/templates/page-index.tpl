[template /_admin/templates/html-header]
		[csrf]
		<div id="admin-page-wrap" class="nino-admin nino-admin-shell nino-admin-shell--rail" data-dir="[[/nino/dir]]" data-public="[[/nino/public]]" data-upload-bytes="[[/_admin/upload/bytes]]" data-upload-pixels="[[/_admin/upload/pixels]]" data-mode="[[/_admin/mode]]" data-maintenance="[[/_admin/maintenance]]" data-work-locale="[[/_admin/worklocale/current]]" data-native-locale="[[/_admin/worklocale/native]]" data-locales="[[/_admin/worklocale/locales]]">
			<a class="nino-admin-skip" href="#admin-content-wrap">[[/_admin/label/skip]]</a>
			<aside id="admin-bar-wrap" class="nino-admin-rail" aria-label="[[/_admin/label/rail]]">
				<!-- The head names the project and links to its website. Under it
				     stand the notices of the site, and the account is the last row
				     of the rail, after the list: its button holds the menu of the
				     account. A phone shows the rail as a bar, with the account at
				     its right end (see style.css). The fold button only exists on
				     the desktop: a workspace panel folds the rail to a column of
				     icons, and this is the way to pin it either way (see
				     Nino.admin.rail in script.js) -->
				<div id="admin-bar-head" class="nino-admin-rail-head">
					<div class="admin-brand">
						<span class="nino-admin-brand-mark" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-box-icon lucide-box"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg></span>
						<span class="nino-admin-brand-copy">
							<strong title="[[/_admin/project/name]]">[[/_admin/project/name]]</strong>
							<a id="admin-user-follow" href="[[/nino/dir]]/_admin/?follow" target="nino-follow" rel="opener" title="[[/_admin/follow/hint/open]]"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="20" height="14" x="2" y="3" rx="2"/><path d="M8 21h8"/><path d="M12 17v4"/></svg><span>[[/_admin/follow/label/view]]</span></a>
						</span>
						<button type="button" id="admin-rail-toggle" class="nino-admin-rail-toggle" aria-label="[[/_admin/user/rail]]" title="[[/_admin/user/rail]]" aria-pressed="false"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m11 17-5-5 5-5"/><path d="m18 17-5-5 5-5"/></svg></button>
					</div>
					<!-- Where the Maintenance module puts the notice that the site shows its maintenance page, under the brand: empty, and taking no room, while it does not -->
					<div id="admin-rail-notice"></div>
					<a id="admin-mode-chip" class="nino-admin-mode-chip" href="#config"></a>
				</div>

				<!-- One link and one pane per panel, core and module panels alike,
				     rendered from the registry (see Admin::panels()) - a module's
				     panel appears here without a change to this file, and only the
				     panels this account may use are rendered at all -->
				<nav id="admin-nav-wrap" class="nino-admin-nav" aria-label="[[/_admin/label/nav]]">
					[[/_admin/nav]]
				</nav>
				<div id="admin-user" class="nino-admin-rail-user">
					<div id="admin-nav-ui">
						<button type="button" id="admin-nav-ui-toggle" aria-expanded="false" title="[[/_admin/user/settings]]"><span class="admin-user-initial" aria-hidden="true">[[/_admin/user/initial]]</span><span id="admin-user-email">[[/nino/auth/user]]</span><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="admin-user-chevron" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></button>
						<div id="admin-nav-ui-menu" class="admin-hidden">
							<div id="admin-appearance" class="admin-appearance" role="group" aria-labelledby="admin-appearance-label">
								<span id="admin-appearance-label" class="admin-appearance-label">[[/_admin/user/appearance]]</span>
								<span class="admin-appearance-choices">
									<button type="button" class="nino-admin-chip" data-appearance="light" aria-pressed="false">[[/_admin/user/appearance/light]]</button>
									<button type="button" class="nino-admin-chip" data-appearance="dark" aria-pressed="false">[[/_admin/user/appearance/dark]]</button>
									<button type="button" class="nino-admin-chip" data-appearance="system" aria-pressed="false">[[/_admin/user/appearance/system]]</button>
								</span>
							</div>
							<div class="nino-admin-worklocale nino-admin-worklocale--interface"><label for="admin-localepicker">[[/_admin/label/language]]</label>[[/_admin/localepicker]]</div>
							[[/_admin/worklocale/menu]]
							<button type="button" id="admin-user-commands"><span>[[/_admin/palette/title]]</span><kbd id="admin-user-commands-key"></kbd></button>
							<button type="button" id="admin-user-logout" class="nino-admin-rail-danger"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="lucide lucide-log-out-icon lucide-log-out"><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/></svg><span>[[/_admin/user/logout]]</span></button>
						</div>
					</div>
					[[/_admin/worklocale/rail]]
				</div>
			</aside>
			<main id="admin-content-wrap" class="nino-admin-pane">
				<!-- The page's heading. The shell names itself in the rail and
				     in the browser tab, and every panel opens with its own name
				     a level below, the h2 of its head (see Panels::panesHtml()),
				     so there is nowhere a visible <h1> would belong - and a
				     page without one is a page a screen reader has no way of
				     summarising -->
				<h1 class="nino-admin-sr-only">[[/_admin/label/title]]</h1>
				[[/_admin/panes]]
			</main>
			[jstext]
			[assets /_admin/.cache/script.js]
		</div>
	</body>
</html>
