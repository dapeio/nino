<?php
// The Logs module's own workbench strings, merged into its fills while
// the module is active (see the panel's text()) - same keys and shape the
// workbench's own text/<locale>.php has
return [
	'[[/_admin/nav/logs]]'					=> 'Log',
	'[[/_admin/logs/error/load]]'					=> 'Couldn\'t load. Try again in a moment.',
	'[[/_admin/logs/empty]]'							=> 'No entries yet.',
	'[[/_admin/logs/nomatch]]'			=> 'No entries found.',
	'[[/_admin/logs/label/when]]'		=> 'Time',
	'[[/_admin/logs/label/actor]]'		=> 'Account',
	'[[/_admin/logs/label/text]]'		=> 'Entry',
	'[[/_admin/logs/label/search]]'		=> 'Search entries',
	'[[/_admin/logs/loading]]'	=> 'Loading entries ...',
	'[[/_admin/logs/row/open]]'	=> 'Show entry from %s',
	'[[/_admin/logs/row/open-plain]]'	=> 'Show entry',
	'[[/_admin/logs/record/title-plain]]'	=> 'Entry',
	'[[/_admin/logs/record/missing]]'	=> 'This entry wasn\'t found. It may have been deleted.',

	// The manual the "?" of the panel opens (see \Nino\Admin\Admin::manual()): the line of each handle its manual() names
	'[[/_admin/logs/manual/intro]]'	=> 'Who changed what, and when: every login and every change made in the workbench, with the time and the account.',
	'[[/_admin/logs/manual/list]]'	=> 'The newest line is at the top. You can search the table and sort it by time, account or entry; open a line to see all of it. Nothing here is written by hand or can be changed.',
	'[[/_admin/logs/manual/day]]'	=> 'Lines are kept for fourteen days. Whether they\'re written at all is set in Config.',
];
