<?php
// A feature of tests/backup-sweep-smoke.php that is installed and never switched on: it owns a folder below data/, and its class has a callback of the restore that nothing
// registers while it is off, so a restore cannot know it
return [
	'key'					=> 'idle',
	'name'				=> 'Idle',
	'version'			=> '1.0.0',
	'nino'				=> '^2.0',
	'answers'			=> [ \Nino\Backup::RESTORE_HOOK ],
	'data'				=> [ '/data/idle' ],
];
