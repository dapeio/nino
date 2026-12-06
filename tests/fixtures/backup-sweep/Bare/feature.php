<?php
// A feature of tests/backup-sweep-smoke.php that owns a folder below data/ and answers no hook of the backup or of the restore, like the theme: a restore sweeps its folder whether it is switched on or off
return [
	'key'					=> 'bare',
	'name'				=> 'Bare',
	'version'			=> '1.0.0',
	'nino'				=> '^2.0',
	'answers'			=> [],
	'data'				=> [ '/data/bare' ],
];
