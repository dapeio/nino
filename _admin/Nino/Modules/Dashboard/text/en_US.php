<?php
// The Dashboard module's own workbench strings, merged into its fills while
// the module is active (see the panel's text()) - same keys and shape the
// workbench's own text/<locale>.php has
return [
	'[[/_admin/nav/dashboard]]'			=> 'Dashboard',
	'[[/_admin/dashboard/error/load]]'			=> 'Couldn\'t load. Try again in a moment.',
	'[[/_admin/dashboard/view/operations]]'	=> 'Operations',
	'[[/_admin/dashboard/empty/view]]'	=> 'This view can\'t be shown right now. Reload the page and try again.',
	'[[/_admin/dashboard/label/lastbackup]]' => 'Latest backup',
	'[[/_admin/dashboard/label/elements]]'	=> 'Elements by type',
	'[[/_admin/dashboard/label/activity]]'	=> 'Recent activity',
	'[[/_admin/dashboard/label/all]]'				=> 'Show all',
	'[[/_admin/dashboard/option/rows]]'			=> 'Number of entries',
	'[[/_admin/dashboard/option/names]]'		=> 'Show senders and text',
	'[[/_admin/dashboard/empty/elements]]'	=> 'No element types yet.',
	'[[/_admin/dashboard/empty/activity]]'	=> 'No entries yet.',
	'[[/_admin/dashboard/notice/feature-missing]]'	=> '"%s" is switched on but not installed. The feature is in the catalogue; install it there. Until then, its components aren\'t shown.',
	'[[/_admin/dashboard/notice/mail]]'	=> 'Sending mail has been failing since %s (failed attempts: %s). Check mail() on the server, the mailer settings or the recipient address.',
	'[[/_admin/dashboard/notice/mail-cron-never]]'	=> 'The outbox cron job has never run. Queued mails wait for the next visit to the website, and bulk mail is only sent by the cron job. Add this line to the crontab of the user the web server runs as: %s',
	'[[/_admin/dashboard/notice/mail-cron]]'	=> 'The outbox cron job last ran on %s. Until it runs again, queued mails wait for the next visit to the website. This is the line for the crontab of the user the web server runs as: %s',
	'[[/_admin/dashboard/notice/untranslated]]'	=> 'Texts without a translation: %s in %s.',
	'[[/_admin/dashboard/notice/legal-unknown]]'	=> 'There’s no value for the detail %s in the section “%s” (%s). Add it under Texts or remove the detail from the section.',
	'[[/_admin/dashboard/notice/legal-empty]]'	=> 'The detail %s in the section “%s” (%s) is empty. Enter a value under Texts.',
	'[[/_admin/dashboard/notice/legal-ignored]]'	=> 'The detail %s in the section “%s” (%s) is never replaced. Only four-part keys below /project/company/ and /project/website/general/ are allowed.',
	'[[/_admin/dashboard/notice/legal-translation]]'	=> 'The section “%s” has neither a heading nor a text in %s. Until it is translated, the page shows the version of the native language.',
	'[[/_admin/dashboard/notice/legal-nothing]]'	=> 'The element type “%s” is missing or has no visible section. If it was deleted, copy the file %s back to private/elements/.',
	'[[/_admin/dashboard/notice/legal-route]]'	=> 'Legal page “%s” (%s): the path %s in /nino/legal/paths is invalid or already belongs to another route. Enter a free path of its own in config.php.',
	'[[/_admin/dashboard/notice/legal-route-derived]]'	=> 'Legal page “%s” (%s): /nino/legal/paths has no path for this language, so the page is reachable at %s. If you want a different one, enter it in config.php.',
	'[[/_admin/dashboard/notice/legal-route-none]]'	=> 'Legal page “%s” (%s): this language has no route, because /nino/legal/paths has no path for it and the derived one (%s) is missing or taken. Enter a free path of its own in config.php.',
	'[[/_admin/dashboard/notice/legal-route-stored]]'	=> 'The stored route %s has the Element URI of the legal page “%s”, which belongs to the module. Give the route an Element URI of its own, or delete it under Routes.',
	'[[/_admin/dashboard/notice/legal-nav]]'	=> '“%s” is missing from every menu of the website in %s. Add the page to the “legal” navigation under Navigations and give it a name in every language under Routes.',
	'[[/_admin/dashboard/notice/legal-feature]]'	=> 'The feature “%s” is switched off, but the privacy policy still describes it: %s. Hide these sections under Elements › Privacy policy if they no longer apply.',
	'[[/_admin/dashboard/notice/legal-undescribed]]'	=> 'The feature “%s” is switched on, but the privacy policy has no visible section about it. Show it again under Elements › Privacy policy, or describe the feature there yourself.',
	'[[/_admin/dashboard/notice/legal-more]]'	=> '… and %s more notices about the legal texts.',
	'[[/_admin/dashboard/notice/open]]'	=> 'Open',

	// The manual the "?" of the panel opens (see \Nino\Admin\Admin::manual()): the line of each handle its manual() names
	'[[/_admin/dashboard/manual/intro]]'	=> 'The overview of your website: what needs your attention, and a few numbers at a glance. Where there are several views, you switch between them at the top.',
	'[[/_admin/dashboard/manual/notice]]'	=> 'What needs attention comes first – texts without a translation, mail that fails, legal texts to complete. Each notice says where to deal with it and leads you there.',
	'[[/_admin/dashboard/manual/tile]]'	=> 'Each tile shows one number – element types, missing texts, submissions, active features, the latest backup. A click opens the panel behind it.',
	'[[/_admin/dashboard/manual/element]]'	=> '“Elements by type” counts the entries of every list.',
	'[[/_admin/dashboard/manual/activity]]'	=> '“Recent activity” lists the latest logins and changes. Show all opens the Log.',
];
