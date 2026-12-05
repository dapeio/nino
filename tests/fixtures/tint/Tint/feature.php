<?php
// tests/fixtures/tint/Tint/feature.php - a feature of the kernel's suites that has one group with a token of the kind colour: the suite of the
// style bundle reads it with \Nino\Features::readComponents() and registers it, to see what the bundle does for a colour token
return [
	'key'					=> 'tint',
	'name'				=> [ 'en_US' => 'Tint', 'de_DE' => 'Tönung' ],
	'description'	=> [ 'en_US' => 'A group with a colour token.', 'de_DE' => 'Eine Gruppe mit einem Farb-Token.' ],
	'category'		=> 'content',
	'version'			=> '1.0.0',
];
