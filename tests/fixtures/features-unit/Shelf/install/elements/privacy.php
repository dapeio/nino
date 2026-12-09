<?php return [
	'title' => [ 'de_DE' => 'Datenschutzerklärung', 'en_US' => 'Privacy policy' ],
	'model' => [
		'title'		=> [ 'type' => 'string', 'locale' => true, 'required' => true ],
		'text'		=> [ 'type' => 'string', 'locale' => true, 'html' => true, 'blocks' => true ],
		'order'		=> [ 'type' => 'integer' ],
		'hidden'	=> [ 'type' => 'boolean' ],
	],
	'*' => [ '*' => [ 'hidden' => false ], 'shelf' => [ 'order' => 470 ] ],
	'de_DE' => [ 'shelf' => [ 'title' => 'Regal', 'text' => '<p>Das Regal speichert nichts.</p>' ] ],
	'en_US' => [ 'shelf' => [ 'title' => 'Shelf', 'text' => '<p>The shelf stores nothing.</p>' ] ],
];
