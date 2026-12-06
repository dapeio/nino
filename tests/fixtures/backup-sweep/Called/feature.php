<?php
// A feature of tests/backup-sweep-smoke.php that owns a folder below data/ and answers '/nino/admin/restore': it puts its data back itself
return [
	'key'					=> 'called',
	'name'				=> 'Called',
	'version'			=> '1.0.0',
	'nino'				=> '^2.0',
	'answers'			=> [ \Nino\Backup::RESTORE_HOOK ],
	'data'				=> [ '/data/called' ],
];
