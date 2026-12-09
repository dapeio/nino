<?php return [
	'title' => [ 'de_DE' => 'Regal', 'en_US' => 'Shelf' ],
	'model' => [
		'title' => [ 'type' => 'string', 'locale' => true, 'required' => true ],
		'order' => [ 'type' => 'integer' ],
	],
	'*' => [
		'a' => [ 'order' => 1 ], 'b' => [ 'order' => 2 ], 'c' => [ 'order' => 3 ],
		'd' => [ 'order' => 4 ], 'e' => [ 'order' => 5 ], 'f' => [ 'order' => 6 ],
	],
	'de_DE' => [
		'a' => [ 'title' => 'A' ], 'b' => [ 'title' => 'B' ], 'c' => [ 'title' => 'C' ],
		'd' => [ 'title' => 'D' ], 'e' => [ 'title' => 'E' ], 'f' => [ 'title' => 'F' ],
	],
	'en_US' => [
		'a' => [ 'title' => 'A' ], 'b' => [ 'title' => 'B' ], 'c' => [ 'title' => 'C' ],
		'd' => [ 'title' => 'D' ], 'e' => [ 'title' => 'E' ], 'f' => [ 'title' => 'F' ],
	],
];
