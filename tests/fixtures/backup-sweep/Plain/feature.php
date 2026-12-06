<?php
// A feature of tests/backup-sweep-smoke.php that owns a folder below data/ and answers '/nino/admin/backup' in its manifest without registering a callback, and that the tests switch on and off: what a restore does with its folder depends on whether the config.php of the archive switches it on
return [
	'key'					=> 'plain',
	'name'				=> 'Plain',
	'version'			=> '1.0.0',
	'nino'				=> '^2.0',
	'answers'			=> [ \Nino\Backup::HOOK ],
	'data'				=> [ '/data/plain' ],
];
