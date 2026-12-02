<?php
// A feature of tests/backup-sweep-smoke.php that owns a folder and a file below data/ and has no callback of the backup or of the restore: a restore owns its files
return [
	'key'					=> 'sweep',
	'name'				=> 'Sweep',
	'version'			=> '1.0.0',
	'nino'				=> '^2.0',
	'data'				=> [ '/data/sweep', '/data/sweep-one.php', '/data/nest/deep' ],
];
