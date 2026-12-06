<?php
// A feature of tests/backup-hook-smoke.php that names the hook of the backup in its manifest and not the one of the restore
return [
	'key'					=> 'half',
	'name'				=> 'Half',
	'version'			=> '1.0.0',
	'nino'				=> '^2.0',
	'answers'			=> [ \Nino\Backup::HOOK ],
	'data'				=> [ '/data/half.db' ],
];
