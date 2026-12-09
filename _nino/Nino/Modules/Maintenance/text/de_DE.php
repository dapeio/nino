<?php
// The Maintenance module's own workbench strings, merged into its fills
// while the module is active (see the panel's text()) - same keys and
// shape the workbench's own text/<locale>.php has
return [
	'[[/_admin/nav/maintenance]]'						=> 'Wartung',
	'[[/_admin/maintenance/error/fields]]'	=> 'Prüfe das markierte Feld.',
	'[[/_admin/maintenance/error/range]]'	=> '%s ist ungültig: erwartet wird eine ganze Zahl von %d bis %d.',
	'[[/_admin/maintenance/error/int]]'	=> '%s ist ungültig: erwartet wird eine ganze Zahl.',
	'[[/_admin/maintenance/label/status]]'		=> 'Wartungsseite anzeigen',
	'[[/_admin/maintenance/hint/status]]'		=> 'Solange das eingeschaltet ist, bekommt jeder Besucher statt der Website eine 503-Antwort.',
	'[[/_admin/maintenance/label/retry]]'		=> 'Erneuter Versuch nach',
	'[[/_admin/maintenance/hint/retry]]'			=> 'Nach welcher Zeit Besucher es erneut versuchen sollen. Der Wert wird als Retry-After-Header gesendet; Browser und Bots, die sich daran halten, warten so lange.',
	'[[/_admin/maintenance/hint/signedin]]'	=> 'Wer angemeldet ist, sieht die Website weiterhin wie gewohnt. Um zu prüfen, was Besucher sehen, öffne sie in einem anderen Browser oder melde Dich ab.',
	'[[/_admin/dashboard/label/maintenance]]'	=> 'Wartungsmodus aktiv',
	'[[/_admin/maintenance/banner/text]]'	=> 'Der Wartungsmodus ist eingeschaltet. Besucher sehen die Wartungsseite.',
	'[[/_admin/maintenance/banner/short]]'	=> 'Wartungsmodus eingeschaltet',
	'[[/_admin/maintenance/banner/link]]'	=> 'Zur Wartung',

	// The manual the "?" of the panel opens (see \Nino\Admin\Admin::manual()): the line of each handle its manual() names
	'[[/_admin/maintenance/manual/intro]]'	=> 'Hier schaltest Du die ganze Website auf eine Wartungsseite um, solange Du daran arbeitest.',
	'[[/_admin/maintenance/manual/maintenance]]'	=> 'Solange „Wartungsseite anzeigen“ eingeschaltet ist, bekommt jeder Besucher statt der Website eine 503-Antwort. Impressum, Datenschutzerklärung und Anmeldung bleiben erreichbar, und ein Hinweis in der Workbench erinnert Dich daran.',
	'[[/_admin/maintenance/manual/retry]]'	=> '„Erneuter Versuch nach“ wird als Retry-After-Header gesendet. Browser und Suchmaschinen, die sich daran halten, warten so lange, bevor sie es wieder versuchen.',
	'[[/_admin/maintenance/manual/account]]'	=> 'Wer angemeldet ist, sieht die Website weiterhin wie gewohnt. Um zu prüfen, was Besucher sehen, öffne sie in einem anderen Browser oder melde Dich ab.',
];
