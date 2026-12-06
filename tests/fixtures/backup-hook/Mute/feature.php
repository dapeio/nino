<?php
// A feature of tests/backup-hook-smoke.php that has callbacks for the hooks of the backup and the restore and names none of them in its manifest
return [
	'key'					=> 'mute',
	'name'				=> 'Mute',
	'version'			=> '1.0.0',
	'nino'				=> '^2.0',
	'data'				=> [ '/data/mute.db' ],
];
