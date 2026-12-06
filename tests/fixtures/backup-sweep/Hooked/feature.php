<?php
// A feature of tests/backup-sweep-smoke.php that owns a folder below data/ and answers '/nino/admin/backup': a restore does not take away what it finds there
return [
	'key'					=> 'hooked',
	'name'				=> 'Hooked',
	'version'			=> '1.0.0',
	'nino'				=> '^2.0',
	'answers'			=> [ \Nino\Backup::HOOK ],
	'data'				=> [ '/data/hooked' ],
];
