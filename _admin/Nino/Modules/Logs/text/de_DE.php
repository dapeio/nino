<?php
// Die eigenen Workbench-Texte des Logs-Moduls, in seine Fills gemischt,
// solange das Modul aktiv ist (siehe text() des Panels) - dieselben
// Schlüssel und dieselbe Form wie text/<locale>.php der Workbench
return [
	'[[/_admin/nav/logs]]'					=> 'Log',
	'[[/_admin/logs/error/load]]'					=> 'Laden hat nicht geklappt. Versuch es gleich noch einmal.',
	'[[/_admin/logs/empty]]'							=> 'Noch keine Einträge.',
	'[[/_admin/logs/nomatch]]'			=> 'Keine Einträge gefunden.',
	'[[/_admin/logs/label/when]]'		=> 'Zeit',
	'[[/_admin/logs/label/actor]]'		=> 'Konto',
	'[[/_admin/logs/label/text]]'		=> 'Eintrag',
	'[[/_admin/logs/label/search]]'		=> 'Einträge suchen',
	'[[/_admin/logs/loading]]'	=> 'Einträge werden geladen ...',
	'[[/_admin/logs/row/open]]'	=> 'Eintrag vom %s anzeigen',
	'[[/_admin/logs/row/open-plain]]'	=> 'Eintrag anzeigen',
	'[[/_admin/logs/record/title-plain]]'	=> 'Eintrag',
	'[[/_admin/logs/record/missing]]'	=> 'Dieser Eintrag wurde nicht gefunden. Vielleicht wurde er gelöscht.',

	// The manual the "?" of the panel opens (see \Nino\Admin\Admin::manual()): the line of each handle its manual() names
	'[[/_admin/logs/manual/intro]]'	=> 'Wer wann was geändert hat: jede Anmeldung und jede Änderung in der Workbench, mit Zeit und Konto.',
	'[[/_admin/logs/manual/list]]'	=> 'Die neueste Zeile steht oben. Du kannst die Tabelle durchsuchen und nach Zeit, Konto oder Eintrag sortieren; ein Klick auf eine Zeile zeigt sie vollständig. Hier wird nichts von Hand geschrieben oder verändert.',
	'[[/_admin/logs/manual/day]]'	=> 'Die Zeilen werden vierzehn Tage lang aufbewahrt. Ob sie überhaupt geschrieben werden, stellst Du unter Konfiguration ein.',
];
