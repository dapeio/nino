<?php
// The Maintenance module's own workbench strings, merged into its fills
// while the module is active (see the panel's text()) - same keys and
// shape the workbench's own text/<locale>.php has
return [
	'[[/_admin/nav/maintenance]]'						=> 'Maintenance',
	'[[/_admin/maintenance/error/fields]]'	=> 'Check the marked field.',
	'[[/_admin/maintenance/error/range]]'	=> '%s isn’t valid: enter a whole number from %d to %d.',
	'[[/_admin/maintenance/error/int]]'	=> '%s isn’t valid: enter a whole number.',
	'[[/_admin/maintenance/label/status]]'		=> 'Show the maintenance page',
	'[[/_admin/maintenance/hint/status]]'		=> 'While this is on, every visitor gets a 503 response instead of the site.',
	'[[/_admin/maintenance/label/retry]]'		=> 'Retry after',
	'[[/_admin/maintenance/hint/retry]]'			=> 'How long visitors should wait before trying again. It’s sent as the Retry-After header, so browsers and bots that respect it wait this long.',
	'[[/_admin/maintenance/hint/signedin]]'	=> 'While you’re signed in, you still see the site as usual. To check what visitors see, open it in another browser or log out.',
	'[[/_admin/dashboard/label/maintenance]]'	=> 'Maintenance on',
	'[[/_admin/maintenance/banner/text]]'	=> 'Maintenance is on – visitors see the maintenance page.',
	'[[/_admin/maintenance/banner/short]]'	=> 'Maintenance is on',
	'[[/_admin/maintenance/banner/link]]'	=> 'Go to Maintenance',

	// The manual the "?" of the panel opens (see \Nino\Admin\Admin::manual()): the line of each handle its manual() names
	'[[/_admin/maintenance/manual/intro]]'	=> 'Switches the whole website to a maintenance page while you work on it.',
	'[[/_admin/maintenance/manual/maintenance]]'	=> 'While Show the maintenance page is on, every visitor gets a 503 response instead of the site. The imprint, the privacy policy and the login stay reachable, and a notice in the workbench reminds you.',
	'[[/_admin/maintenance/manual/retry]]'	=> 'Retry after is sent as the Retry-After header: browsers and search engines that respect it wait that long before trying again.',
	'[[/_admin/maintenance/manual/account]]'	=> 'While you’re signed in, you still see the site as usual. To check what visitors see, open it in another browser or log out.',
];
