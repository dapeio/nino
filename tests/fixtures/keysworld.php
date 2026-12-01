<?php
declare(strict_types=1);

/**
 *	Nino
 *	keysworld.php		Test helper of the suites of the Text Keys tab (admin-text-smoke.php, text-race-smoke.php): a project with three
 *									languages, keys of every kind a writer of the tab meets - per language, global, hidden, with a format and a
 *									limit, kept in both shapes, the address of a page as the Routes panel writes it -, the requests the matrix
 *									asks of each writer, and the bytes of the files they leave
 */

const KW_LOC 			= '/project/company/general/motto';
const KW_GLO 			= '/project/company/general/phone';
const KW_RET 			= '/project/company/general/retired';
const KW_NAME 		= '/project/company/general/name';
const KW_GLO2 		= '/project/company/general/fax';
const KW_NATIVE0 	= '/project/company/general/native';
const KW_SOME 		= '/project/company/general/some';
const KW_DUP 			= '/project/company/general/dup';
const KW_FMT 			= '/project/company/general/lines';
const KW_PAGE 		= '/_nino/webpage/site-news/uri';
const KW_LOCALES 	= [ 'de_DE', 'en_US', 'fr_FR' ];
const KW_FILES 		= [ '/text/global.php', '/text/de_DE.php', '/text/en_US.php', '/text/fr_FR.php', '/text/blacklist.php', '/text/meta.php' ];

/**
 *	The project of the matrix, with a signed-in account
 *
 *	@param		string		$name					Name of the sandbox
 *
 *	@return 	array
 */
function kwWorld( string $name ): array {

	$app = ninoSandbox( $name );
	$app['/nino/locales/available'] = KW_LOCALES;
	$app['/nino/locales/native'] = 'de_DE';
	$app['/nino/install/completed'] = true;
	$app['/nino/admin/backups'] = false;
	ninoUser( $app, 'dev@example.com' );

	$texts = [
		'/text/global.php' 		=> [ '[['. KW_GLO. ']]' => '+49 1', '[['. KW_GLO2. ']]' => '', '[['. KW_DUP. ']]' => 'Global' ],
		'/text/de_DE.php' 		=> [ '[['. KW_LOC. ']]' => 'Immer', '[[/template/page-home/hero/title]]' => 'Willkommen', '[['. KW_NAME. ']]' => 'Firma', '[['. KW_NATIVE0. ']]' => '', '[['. KW_SOME. ']]' => 'Teil', '[['. KW_DUP. ']]' => '', '[['. KW_FMT. ']]' => "Eins\nZwei" ],
		'/text/en_US.php' 		=> [ '[['. KW_LOC. ']]' => 'Always', '[[/template/page-home/hero/title]]' => 'Welcome', '[['. KW_NAME. ']]' => 'Company', '[['. KW_NATIVE0. ']]' => 'Native empty', '[['. KW_FMT. ']]' => "One\nTwo" ],
		'/text/fr_FR.php' 		=> [ '[['. KW_LOC. ']]' => 'Toujours', '[[/template/page-home/hero/title]]' => 'Bienvenue', '[['. KW_NAME. ']]' => 'Societe', '[['. KW_NATIVE0. ']]' => 'Vide natif', '[['. KW_SOME. ']]' => '', '[['. KW_FMT. ']]' => "Un\nDeux" ],
		'/text/blacklist.php' => [ KW_LOC, KW_RET ],
		'/text/meta.php' 			=> [ KW_LOC => [ 'format' => 'plain', 'maxlength' => 80 ], KW_RET => [ 'format' => 'lines' ], KW_GLO => [ 'format' => 'plain', 'maxlength' => 40 ] ],
	];

	foreach( $texts as $path => $content )
		\Nino\Filesystem::putFileContent( $app, $path, $content );

	\Nino\Filesystem::putFileContent( $app, '/templates/page-home.tpl', "<h1>[[/template/page-home/hero/title]]</h1>\n<p>[[/template/page-home/hero/missing]]</p>\n<p>[[/template/page-home/hero/other]]</p>\n<p>[[/template/page-home/hero/third]]</p>\n" );

	// The address of a page, as the Routes panel writes it: in global.php and in the file of every language, hidden
	$made = \Nino\Pages::put( $app, [ 'uri' => '/site-news', 'httpUris' => [ 'de_DE' => '/neuigkeiten', '' => '/news' ], 'template' => 'page-news', 'navs' => [],
		'text' => [ 'de_DE' => [ 'name' => 'News', 'title' => 'News de' ], 'en_US' => [ 'name' => 'News', 'title' => 'News en' ], 'fr_FR' => [ 'name' => 'News', 'title' => 'News fr' ] ], 'source' => '<p>[[/template/page-news/a/b]]</p>' ] );

	if( isset( $made['error'] ) === true )
		throw new \RuntimeException( 'the page of the world was not made: '. json_encode( $made ) );

	unset( $app['./nino/filesystem/cache'], $app['./nino/html/filecache'], $app['./nino/locales/text'] );

	return $app;
}

/**
 *	Every request of the matrix
 *
 *	@return 	array											label => [ the method of \Nino\Modules\Text\Keys, the posted data ]
 */
function kwCases(): array {

	$new = '/project/company/general/';

	return [
		'create in every language with a format' 			=> [ 'apiCreate', [ 'key' => $new. 'fresh', 'value' => 'Neu', 'values' => [ 'de_DE' => 'Neu', 'en_US' => 'New' ], 'format' => 'lines' ] ],
		'create in every language with one value' 					=> [ 'apiCreate', [ 'key' => $new. 'fresh', 'value' => 'Neu' ] ],
		'create one text for all languages with a format' 										=> [ 'apiCreate', [ 'key' => $new. 'gfresh', 'global' => true, 'value' => 'x', 'format' => 'plain' ] ],
		'rename a key that is hidden and has a format' 				=> [ 'apiRename', [ 'key' => KW_LOC, 'newKey' => $new. 'motto-new' ] ],
		'rename a key that is one text for all languages' 											=> [ 'apiRename', [ 'key' => KW_GLO, 'newKey' => $new. 'phone-new' ] ],
		'rename a key that only the blacklist and meta.php hold' 														=> [ 'apiRename', [ 'key' => KW_RET, 'newKey' => $new. 'retired-new' ] ],
		'delete a key that is hidden and has a format' 				=> [ 'apiDelete', [ 'key' => KW_LOC ] ],
		'delete a key that is one text for all languages' 											=> [ 'apiDelete', [ 'key' => KW_GLO ] ],
		'delete a key that only the blacklist and meta.php hold' 													=> [ 'apiDelete', [ 'key' => KW_RET ] ],
		'delete a key that is held in both shapes' 													=> [ 'apiDelete', [ 'key' => KW_DUP ] ],
		'rename a key that is held in both shapes' 													=> [ 'apiRename', [ 'key' => KW_DUP, 'newKey' => $new. 'dup-new' ] ],
		'make a key one text for all languages, hidden, with a format and a limit' 				=> [ 'apiSave', [ 'key' => KW_LOC, 'global' => true, 'blacklisted' => true, 'format' => 'plain', 'maxlength' => 90 ] ],
		'make a key one text for all languages that has no text in the native language' 							=> [ 'apiSave', [ 'key' => KW_NATIVE0, 'global' => true ] ],
		'make a key one text for all languages that one language lacks' 											=> [ 'apiSave', [ 'key' => KW_SOME, 'global' => true ] ],
		'make a key one text for each language' 					=> [ 'apiSave', [ 'key' => KW_GLO, 'global' => false, 'format' => 'plain', 'maxlength' => 40 ] ],
		'make a key with an empty text one text for each language' 				=> [ 'apiSave', [ 'key' => KW_GLO2, 'global' => false ] ],
		'make a key that is held in both shapes one text for each language' 		=> [ 'apiSave', [ 'key' => KW_DUP, 'global' => false ] ],
		'set the limit of a key that is held in both shapes' 							=> [ 'apiSave', [ 'key' => KW_DUP, 'global' => true, 'maxlength' => 50 ] ],
		'show the address of a page' 								=> [ 'apiSave', [ 'key' => KW_PAGE, 'global' => true, 'blacklisted' => false, 'format' => 'plain' ] ],
		'set the limit of the address of a page, hidden' 				=> [ 'apiSave', [ 'key' => KW_PAGE, 'global' => true, 'blacklisted' => true, 'format' => 'plain', 'maxlength' => 120 ] ],
		'set the limit of a key that is one text for all languages' 									=> [ 'apiSave', [ 'key' => KW_GLO, 'global' => true, 'format' => 'plain', 'maxlength' => 45 ] ],
		'change the format of a key' 												=> [ 'apiSave', [ 'key' => KW_FMT, 'global' => false, 'format' => 'lines' ] ],
		'hide a key' 												=> [ 'apiSave', [ 'key' => KW_NAME, 'global' => false, 'blacklisted' => true ] ],
		'set the limit of a key' 												=> [ 'apiSave', [ 'key' => KW_NAME, 'global' => false, 'maxlength' => 100 ] ],
		'scan: create one key and ignore another' 							=> [ 'apiScanApply', [ 'rows' => [ [ 'key' => '/template/page-home/hero/missing', 'value' => 'Fehlt' ], [ 'key' => '/template/page-home/hero/other', 'ignore' => true ] ] ] ],
	];
}

/**
 *	The bytes of every text file of the world: virtual path => bytes, null for no file
 *
 *	@param		array 		&$app
 *
 *	@return 	array
 */
function kwBytes( array &$app ): array {

	$out = [];
	$dir = ninoSandboxDir( $app ). '/private';

	foreach( KW_FILES as $path ) {
		clearstatcache( true, $dir. $path );
		$out[$path] = is_file( $dir. $path ) === true ? (string) file_get_contents( $dir. $path ) : null;
	}

	return $out;
}

/**
 *	private/ copied aside
 *
 *	@param		array 		&$app
 *
 *	@return 	string								The copy
 */
function kwSnapshot( array &$app ): string {

	$to = ninoSandboxDir( $app ). '-snap';
	\Nino\Filesystem::removeDir( $to );
	\Nino\Filesystem::copyDir( ninoSandboxDir( $app ). '/private', $to );

	return $to;
}

/**
 *	private/ given back as the copy has it, and what the request has read of it forgotten
 *
 *	@param		array 		&$app
 *
 *	@param		string		$snap
 *
 *	@return 	void
 */
function kwRestore( array &$app, string $snap ): void {

	\Nino\Filesystem::removeDir( ninoSandboxDir( $app ). '/private' );
	\Nino\Filesystem::copyDir( $snap, ninoSandboxDir( $app ). '/private' );
	unset( $app['./nino/filesystem/cache'], $app['./nino/html/filecache'], $app['./nino/locales/text'], $app['./nino/filesystem/locks'] );
	clearstatcache();
}

/**
 *	What the writers of the Text Keys tab answered and wrote for every request of kwCases() before a step of them could fail half way:
 *	the answer, and the bytes of every text file the request changed. A request that works does the same
 *
 *	@return 	array										label => [ 'status', 'body', 'changed' => virtual path => bytes ]
 */
function kwBase(): array {

	return [
		"create in every language with a format" => [
			"status" => 200,
			"body" => [
				"ok" => true,
				"key" => "/project/company/general/fresh",
			],
			"changed" => [
				"/text/de_DE.php" => "<?php return array (\n  '[[/project/company/general/motto]]' => 'Immer',\n  '[[/template/page-home/hero/title]]' => 'Willkommen',\n  '[[/project/company/general/name]]' => 'Firma',\n  '[[/project/company/general/native]]' => '',\n  '[[/project/company/general/some]]' => 'Teil',\n  '[[/project/company/general/dup]]' => '',\n  '[[/project/company/general/lines]]' => 'Eins\nZwei',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News de',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/neuigkeiten',\n  '[[/project/company/general/fresh]]' => 'Neu',\n);",
				"/text/en_US.php" => "<?php return array (\n  '[[/project/company/general/motto]]' => 'Always',\n  '[[/template/page-home/hero/title]]' => 'Welcome',\n  '[[/project/company/general/name]]' => 'Company',\n  '[[/project/company/general/native]]' => 'Native empty',\n  '[[/project/company/general/lines]]' => 'One\nTwo',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News en',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n  '[[/project/company/general/fresh]]' => 'New',\n);",
				"/text/fr_FR.php" => "<?php return array (\n  '[[/project/company/general/motto]]' => 'Toujours',\n  '[[/template/page-home/hero/title]]' => 'Bienvenue',\n  '[[/project/company/general/name]]' => 'Societe',\n  '[[/project/company/general/native]]' => 'Vide natif',\n  '[[/project/company/general/some]]' => '',\n  '[[/project/company/general/lines]]' => 'Un\nDeux',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News fr',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n  '[[/project/company/general/fresh]]' => '',\n);",
				"/text/meta.php" => "<?php return array (\n  '/project/company/general/motto' => \n  array (\n    'format' => 'plain',\n    'maxlength' => 80,\n  ),\n  '/project/company/general/retired' => \n  array (\n    'format' => 'lines',\n  ),\n  '/project/company/general/phone' => \n  array (\n    'format' => 'plain',\n    'maxlength' => 40,\n  ),\n  '/project/company/general/fresh' => \n  array (\n    'format' => 'lines',\n  ),\n);",
			],
		],
		"create in every language with one value" => [
			"status" => 200,
			"body" => [
				"ok" => true,
				"key" => "/project/company/general/fresh",
			],
			"changed" => [
				"/text/de_DE.php" => "<?php return array (\n  '[[/project/company/general/motto]]' => 'Immer',\n  '[[/template/page-home/hero/title]]' => 'Willkommen',\n  '[[/project/company/general/name]]' => 'Firma',\n  '[[/project/company/general/native]]' => '',\n  '[[/project/company/general/some]]' => 'Teil',\n  '[[/project/company/general/dup]]' => '',\n  '[[/project/company/general/lines]]' => 'Eins\nZwei',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News de',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/neuigkeiten',\n  '[[/project/company/general/fresh]]' => 'Neu',\n);",
				"/text/en_US.php" => "<?php return array (\n  '[[/project/company/general/motto]]' => 'Always',\n  '[[/template/page-home/hero/title]]' => 'Welcome',\n  '[[/project/company/general/name]]' => 'Company',\n  '[[/project/company/general/native]]' => 'Native empty',\n  '[[/project/company/general/lines]]' => 'One\nTwo',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News en',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n  '[[/project/company/general/fresh]]' => '',\n);",
				"/text/fr_FR.php" => "<?php return array (\n  '[[/project/company/general/motto]]' => 'Toujours',\n  '[[/template/page-home/hero/title]]' => 'Bienvenue',\n  '[[/project/company/general/name]]' => 'Societe',\n  '[[/project/company/general/native]]' => 'Vide natif',\n  '[[/project/company/general/some]]' => '',\n  '[[/project/company/general/lines]]' => 'Un\nDeux',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News fr',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n  '[[/project/company/general/fresh]]' => '',\n);",
			],
		],
		"create one text for all languages with a format" => [
			"status" => 200,
			"body" => [
				"ok" => true,
				"key" => "/project/company/general/gfresh",
			],
			"changed" => [
				"/text/global.php" => "<?php return array (\n  '[[/project/company/general/phone]]' => '+49 1',\n  '[[/project/company/general/fax]]' => '',\n  '[[/project/company/general/dup]]' => 'Global',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n  '[[/project/company/general/gfresh]]' => 'x',\n);",
				"/text/meta.php" => "<?php return array (\n  '/project/company/general/motto' => \n  array (\n    'format' => 'plain',\n    'maxlength' => 80,\n  ),\n  '/project/company/general/retired' => \n  array (\n    'format' => 'lines',\n  ),\n  '/project/company/general/phone' => \n  array (\n    'format' => 'plain',\n    'maxlength' => 40,\n  ),\n  '/project/company/general/gfresh' => \n  array (\n    'format' => 'plain',\n  ),\n);",
			],
		],
		"rename a key that is hidden and has a format" => [
			"status" => 200,
			"body" => [
				"ok" => true,
				"key" => "/project/company/general/motto-new",
			],
			"changed" => [
				"/text/de_DE.php" => "<?php return array (\n  '[[/template/page-home/hero/title]]' => 'Willkommen',\n  '[[/project/company/general/name]]' => 'Firma',\n  '[[/project/company/general/native]]' => '',\n  '[[/project/company/general/some]]' => 'Teil',\n  '[[/project/company/general/dup]]' => '',\n  '[[/project/company/general/lines]]' => 'Eins\nZwei',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News de',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/neuigkeiten',\n  '[[/project/company/general/motto-new]]' => 'Immer',\n);",
				"/text/en_US.php" => "<?php return array (\n  '[[/template/page-home/hero/title]]' => 'Welcome',\n  '[[/project/company/general/name]]' => 'Company',\n  '[[/project/company/general/native]]' => 'Native empty',\n  '[[/project/company/general/lines]]' => 'One\nTwo',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News en',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n  '[[/project/company/general/motto-new]]' => 'Always',\n);",
				"/text/fr_FR.php" => "<?php return array (\n  '[[/template/page-home/hero/title]]' => 'Bienvenue',\n  '[[/project/company/general/name]]' => 'Societe',\n  '[[/project/company/general/native]]' => 'Vide natif',\n  '[[/project/company/general/some]]' => '',\n  '[[/project/company/general/lines]]' => 'Un\nDeux',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News fr',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n  '[[/project/company/general/motto-new]]' => 'Toujours',\n);",
				"/text/blacklist.php" => "<?php return array (\n  0 => '/project/company/general/retired',\n  1 => '/_nino/webpage/site-news/uri',\n  2 => '/project/company/general/motto-new',\n);",
				"/text/meta.php" => "<?php return array (\n  '/project/company/general/retired' => \n  array (\n    'format' => 'lines',\n  ),\n  '/project/company/general/phone' => \n  array (\n    'format' => 'plain',\n    'maxlength' => 40,\n  ),\n  '/project/company/general/motto-new' => \n  array (\n    'format' => 'plain',\n    'maxlength' => 80,\n  ),\n);",
			],
		],
		"rename a key that is one text for all languages" => [
			"status" => 200,
			"body" => [
				"ok" => true,
				"key" => "/project/company/general/phone-new",
			],
			"changed" => [
				"/text/global.php" => "<?php return array (\n  '[[/project/company/general/fax]]' => '',\n  '[[/project/company/general/dup]]' => 'Global',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n  '[[/project/company/general/phone-new]]' => '+49 1',\n);",
				"/text/meta.php" => "<?php return array (\n  '/project/company/general/motto' => \n  array (\n    'format' => 'plain',\n    'maxlength' => 80,\n  ),\n  '/project/company/general/retired' => \n  array (\n    'format' => 'lines',\n  ),\n  '/project/company/general/phone-new' => \n  array (\n    'format' => 'plain',\n    'maxlength' => 40,\n  ),\n);",
			],
		],
		"rename a key that only the blacklist and meta.php hold" => [
			"status" => 200,
			"body" => [
				"ok" => true,
				"key" => "/project/company/general/retired-new",
			],
			"changed" => [
				"/text/blacklist.php" => "<?php return array (\n  0 => '/project/company/general/motto',\n  1 => '/_nino/webpage/site-news/uri',\n  2 => '/project/company/general/retired-new',\n);",
				"/text/meta.php" => "<?php return array (\n  '/project/company/general/motto' => \n  array (\n    'format' => 'plain',\n    'maxlength' => 80,\n  ),\n  '/project/company/general/phone' => \n  array (\n    'format' => 'plain',\n    'maxlength' => 40,\n  ),\n  '/project/company/general/retired-new' => \n  array (\n    'format' => 'lines',\n  ),\n);",
			],
		],
		"delete a key that is hidden and has a format" => [
			"status" => 200,
			"body" => [
				"ok" => true,
			],
			"changed" => [
				"/text/de_DE.php" => "<?php return array (\n  '[[/template/page-home/hero/title]]' => 'Willkommen',\n  '[[/project/company/general/name]]' => 'Firma',\n  '[[/project/company/general/native]]' => '',\n  '[[/project/company/general/some]]' => 'Teil',\n  '[[/project/company/general/dup]]' => '',\n  '[[/project/company/general/lines]]' => 'Eins\nZwei',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News de',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/neuigkeiten',\n);",
				"/text/en_US.php" => "<?php return array (\n  '[[/template/page-home/hero/title]]' => 'Welcome',\n  '[[/project/company/general/name]]' => 'Company',\n  '[[/project/company/general/native]]' => 'Native empty',\n  '[[/project/company/general/lines]]' => 'One\nTwo',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News en',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n);",
				"/text/fr_FR.php" => "<?php return array (\n  '[[/template/page-home/hero/title]]' => 'Bienvenue',\n  '[[/project/company/general/name]]' => 'Societe',\n  '[[/project/company/general/native]]' => 'Vide natif',\n  '[[/project/company/general/some]]' => '',\n  '[[/project/company/general/lines]]' => 'Un\nDeux',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News fr',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n);",
				"/text/blacklist.php" => "<?php return array (\n  0 => '/project/company/general/retired',\n  1 => '/_nino/webpage/site-news/uri',\n);",
				"/text/meta.php" => "<?php return array (\n  '/project/company/general/retired' => \n  array (\n    'format' => 'lines',\n  ),\n  '/project/company/general/phone' => \n  array (\n    'format' => 'plain',\n    'maxlength' => 40,\n  ),\n);",
			],
		],
		"delete a key that is one text for all languages" => [
			"status" => 200,
			"body" => [
				"ok" => true,
			],
			"changed" => [
				"/text/global.php" => "<?php return array (\n  '[[/project/company/general/fax]]' => '',\n  '[[/project/company/general/dup]]' => 'Global',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n);",
				"/text/meta.php" => "<?php return array (\n  '/project/company/general/motto' => \n  array (\n    'format' => 'plain',\n    'maxlength' => 80,\n  ),\n  '/project/company/general/retired' => \n  array (\n    'format' => 'lines',\n  ),\n);",
			],
		],
		"delete a key that only the blacklist and meta.php hold" => [
			"status" => 200,
			"body" => [
				"ok" => true,
			],
			"changed" => [
				"/text/blacklist.php" => "<?php return array (\n  0 => '/project/company/general/motto',\n  1 => '/_nino/webpage/site-news/uri',\n);",
				"/text/meta.php" => "<?php return array (\n  '/project/company/general/motto' => \n  array (\n    'format' => 'plain',\n    'maxlength' => 80,\n  ),\n  '/project/company/general/phone' => \n  array (\n    'format' => 'plain',\n    'maxlength' => 40,\n  ),\n);",
			],
		],
		"make a key one text for all languages, hidden, with a format and a limit" => [
			"status" => 200,
			"body" => [
				"ok" => true,
			],
			"changed" => [
				"/text/global.php" => "<?php return array (\n  '[[/project/company/general/phone]]' => '+49 1',\n  '[[/project/company/general/fax]]' => '',\n  '[[/project/company/general/dup]]' => 'Global',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n  '[[/project/company/general/motto]]' => 'Immer',\n);",
				"/text/de_DE.php" => "<?php return array (\n  '[[/template/page-home/hero/title]]' => 'Willkommen',\n  '[[/project/company/general/name]]' => 'Firma',\n  '[[/project/company/general/native]]' => '',\n  '[[/project/company/general/some]]' => 'Teil',\n  '[[/project/company/general/dup]]' => '',\n  '[[/project/company/general/lines]]' => 'Eins\nZwei',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News de',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/neuigkeiten',\n);",
				"/text/en_US.php" => "<?php return array (\n  '[[/template/page-home/hero/title]]' => 'Welcome',\n  '[[/project/company/general/name]]' => 'Company',\n  '[[/project/company/general/native]]' => 'Native empty',\n  '[[/project/company/general/lines]]' => 'One\nTwo',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News en',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n);",
				"/text/fr_FR.php" => "<?php return array (\n  '[[/template/page-home/hero/title]]' => 'Bienvenue',\n  '[[/project/company/general/name]]' => 'Societe',\n  '[[/project/company/general/native]]' => 'Vide natif',\n  '[[/project/company/general/some]]' => '',\n  '[[/project/company/general/lines]]' => 'Un\nDeux',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News fr',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n);",
				"/text/meta.php" => "<?php return array (\n  '/project/company/general/motto' => \n  array (\n    'format' => 'plain',\n    'maxlength' => 90,\n  ),\n  '/project/company/general/retired' => \n  array (\n    'format' => 'lines',\n  ),\n  '/project/company/general/phone' => \n  array (\n    'format' => 'plain',\n    'maxlength' => 40,\n  ),\n);",
			],
		],
		"make a key one text for all languages that has no text in the native language" => [
			"status" => 200,
			"body" => [
				"ok" => true,
			],
			"changed" => [
				"/text/global.php" => "<?php return array (\n  '[[/project/company/general/phone]]' => '+49 1',\n  '[[/project/company/general/fax]]' => '',\n  '[[/project/company/general/dup]]' => 'Global',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n  '[[/project/company/general/native]]' => 'Native empty',\n);",
				"/text/de_DE.php" => "<?php return array (\n  '[[/project/company/general/motto]]' => 'Immer',\n  '[[/template/page-home/hero/title]]' => 'Willkommen',\n  '[[/project/company/general/name]]' => 'Firma',\n  '[[/project/company/general/some]]' => 'Teil',\n  '[[/project/company/general/dup]]' => '',\n  '[[/project/company/general/lines]]' => 'Eins\nZwei',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News de',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/neuigkeiten',\n);",
				"/text/en_US.php" => "<?php return array (\n  '[[/project/company/general/motto]]' => 'Always',\n  '[[/template/page-home/hero/title]]' => 'Welcome',\n  '[[/project/company/general/name]]' => 'Company',\n  '[[/project/company/general/lines]]' => 'One\nTwo',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News en',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n);",
				"/text/fr_FR.php" => "<?php return array (\n  '[[/project/company/general/motto]]' => 'Toujours',\n  '[[/template/page-home/hero/title]]' => 'Bienvenue',\n  '[[/project/company/general/name]]' => 'Societe',\n  '[[/project/company/general/some]]' => '',\n  '[[/project/company/general/lines]]' => 'Un\nDeux',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News fr',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n);",
			],
		],
		"make a key one text for all languages that one language lacks" => [
			"status" => 200,
			"body" => [
				"ok" => true,
			],
			"changed" => [
				"/text/global.php" => "<?php return array (\n  '[[/project/company/general/phone]]' => '+49 1',\n  '[[/project/company/general/fax]]' => '',\n  '[[/project/company/general/dup]]' => 'Global',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n  '[[/project/company/general/some]]' => 'Teil',\n);",
				"/text/de_DE.php" => "<?php return array (\n  '[[/project/company/general/motto]]' => 'Immer',\n  '[[/template/page-home/hero/title]]' => 'Willkommen',\n  '[[/project/company/general/name]]' => 'Firma',\n  '[[/project/company/general/native]]' => '',\n  '[[/project/company/general/dup]]' => '',\n  '[[/project/company/general/lines]]' => 'Eins\nZwei',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News de',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/neuigkeiten',\n);",
				"/text/fr_FR.php" => "<?php return array (\n  '[[/project/company/general/motto]]' => 'Toujours',\n  '[[/template/page-home/hero/title]]' => 'Bienvenue',\n  '[[/project/company/general/name]]' => 'Societe',\n  '[[/project/company/general/native]]' => 'Vide natif',\n  '[[/project/company/general/lines]]' => 'Un\nDeux',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News fr',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n);",
			],
		],
		"make a key one text for each language" => [
			"status" => 200,
			"body" => [
				"ok" => true,
			],
			"changed" => [
				"/text/global.php" => "<?php return array (\n  '[[/project/company/general/fax]]' => '',\n  '[[/project/company/general/dup]]' => 'Global',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n);",
				"/text/de_DE.php" => "<?php return array (\n  '[[/project/company/general/motto]]' => 'Immer',\n  '[[/template/page-home/hero/title]]' => 'Willkommen',\n  '[[/project/company/general/name]]' => 'Firma',\n  '[[/project/company/general/native]]' => '',\n  '[[/project/company/general/some]]' => 'Teil',\n  '[[/project/company/general/dup]]' => '',\n  '[[/project/company/general/lines]]' => 'Eins\nZwei',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News de',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/neuigkeiten',\n  '[[/project/company/general/phone]]' => '+49 1',\n);",
				"/text/en_US.php" => "<?php return array (\n  '[[/project/company/general/motto]]' => 'Always',\n  '[[/template/page-home/hero/title]]' => 'Welcome',\n  '[[/project/company/general/name]]' => 'Company',\n  '[[/project/company/general/native]]' => 'Native empty',\n  '[[/project/company/general/lines]]' => 'One\nTwo',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News en',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n  '[[/project/company/general/phone]]' => '+49 1',\n);",
				"/text/fr_FR.php" => "<?php return array (\n  '[[/project/company/general/motto]]' => 'Toujours',\n  '[[/template/page-home/hero/title]]' => 'Bienvenue',\n  '[[/project/company/general/name]]' => 'Societe',\n  '[[/project/company/general/native]]' => 'Vide natif',\n  '[[/project/company/general/some]]' => '',\n  '[[/project/company/general/lines]]' => 'Un\nDeux',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News fr',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n  '[[/project/company/general/phone]]' => '+49 1',\n);",
			],
		],
		"make a key with an empty text one text for each language" => [
			"status" => 200,
			"body" => [
				"ok" => true,
			],
			"changed" => [
				"/text/global.php" => "<?php return array (\n  '[[/project/company/general/phone]]' => '+49 1',\n  '[[/project/company/general/dup]]' => 'Global',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n);",
				"/text/de_DE.php" => "<?php return array (\n  '[[/project/company/general/motto]]' => 'Immer',\n  '[[/template/page-home/hero/title]]' => 'Willkommen',\n  '[[/project/company/general/name]]' => 'Firma',\n  '[[/project/company/general/native]]' => '',\n  '[[/project/company/general/some]]' => 'Teil',\n  '[[/project/company/general/dup]]' => '',\n  '[[/project/company/general/lines]]' => 'Eins\nZwei',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News de',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/neuigkeiten',\n  '[[/project/company/general/fax]]' => '',\n);",
				"/text/en_US.php" => "<?php return array (\n  '[[/project/company/general/motto]]' => 'Always',\n  '[[/template/page-home/hero/title]]' => 'Welcome',\n  '[[/project/company/general/name]]' => 'Company',\n  '[[/project/company/general/native]]' => 'Native empty',\n  '[[/project/company/general/lines]]' => 'One\nTwo',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News en',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n  '[[/project/company/general/fax]]' => '',\n);",
				"/text/fr_FR.php" => "<?php return array (\n  '[[/project/company/general/motto]]' => 'Toujours',\n  '[[/template/page-home/hero/title]]' => 'Bienvenue',\n  '[[/project/company/general/name]]' => 'Societe',\n  '[[/project/company/general/native]]' => 'Vide natif',\n  '[[/project/company/general/some]]' => '',\n  '[[/project/company/general/lines]]' => 'Un\nDeux',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News fr',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n  '[[/project/company/general/fax]]' => '',\n);",
			],
		],
		"make a key that is held in both shapes one text for each language" => [
			"status" => 200,
			"body" => [
				"ok" => true,
			],
			"changed" => [
				"/text/global.php" => "<?php return array (\n  '[[/project/company/general/phone]]' => '+49 1',\n  '[[/project/company/general/fax]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n);",
				"/text/de_DE.php" => "<?php return array (\n  '[[/project/company/general/motto]]' => 'Immer',\n  '[[/template/page-home/hero/title]]' => 'Willkommen',\n  '[[/project/company/general/name]]' => 'Firma',\n  '[[/project/company/general/native]]' => '',\n  '[[/project/company/general/some]]' => 'Teil',\n  '[[/project/company/general/dup]]' => 'Global',\n  '[[/project/company/general/lines]]' => 'Eins\nZwei',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News de',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/neuigkeiten',\n);",
				"/text/en_US.php" => "<?php return array (\n  '[[/project/company/general/motto]]' => 'Always',\n  '[[/template/page-home/hero/title]]' => 'Welcome',\n  '[[/project/company/general/name]]' => 'Company',\n  '[[/project/company/general/native]]' => 'Native empty',\n  '[[/project/company/general/lines]]' => 'One\nTwo',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News en',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n  '[[/project/company/general/dup]]' => 'Global',\n);",
				"/text/fr_FR.php" => "<?php return array (\n  '[[/project/company/general/motto]]' => 'Toujours',\n  '[[/template/page-home/hero/title]]' => 'Bienvenue',\n  '[[/project/company/general/name]]' => 'Societe',\n  '[[/project/company/general/native]]' => 'Vide natif',\n  '[[/project/company/general/some]]' => '',\n  '[[/project/company/general/lines]]' => 'Un\nDeux',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News fr',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n  '[[/project/company/general/dup]]' => 'Global',\n);",
			],
		],
		"set the limit of a key that is held in both shapes" => [
			"status" => 200,
			"body" => [
				"ok" => true,
			],
			"changed" => [
				"/text/meta.php" => "<?php return array (\n  '/project/company/general/motto' => \n  array (\n    'format' => 'plain',\n    'maxlength' => 80,\n  ),\n  '/project/company/general/retired' => \n  array (\n    'format' => 'lines',\n  ),\n  '/project/company/general/phone' => \n  array (\n    'format' => 'plain',\n    'maxlength' => 40,\n  ),\n  '/project/company/general/dup' => \n  array (\n    'maxlength' => 50,\n  ),\n);",
			],
		],
		"show the address of a page" => [
			"status" => 200,
			"body" => [
				"ok" => true,
			],
			"changed" => [
				"/text/blacklist.php" => "<?php return array (\n  0 => '/project/company/general/motto',\n  1 => '/project/company/general/retired',\n);",
				"/text/meta.php" => "<?php return array (\n  '/project/company/general/motto' => \n  array (\n    'format' => 'plain',\n    'maxlength' => 80,\n  ),\n  '/project/company/general/retired' => \n  array (\n    'format' => 'lines',\n  ),\n  '/project/company/general/phone' => \n  array (\n    'format' => 'plain',\n    'maxlength' => 40,\n  ),\n  '/_nino/webpage/site-news/uri' => \n  array (\n    'format' => 'plain',\n  ),\n);",
			],
		],
		"set the limit of the address of a page, hidden" => [
			"status" => 200,
			"body" => [
				"ok" => true,
			],
			"changed" => [
				"/text/meta.php" => "<?php return array (\n  '/project/company/general/motto' => \n  array (\n    'format' => 'plain',\n    'maxlength' => 80,\n  ),\n  '/project/company/general/retired' => \n  array (\n    'format' => 'lines',\n  ),\n  '/project/company/general/phone' => \n  array (\n    'format' => 'plain',\n    'maxlength' => 40,\n  ),\n  '/_nino/webpage/site-news/uri' => \n  array (\n    'format' => 'plain',\n    'maxlength' => 120,\n  ),\n);",
			],
		],
		"set the limit of a key that is one text for all languages" => [
			"status" => 200,
			"body" => [
				"ok" => true,
			],
			"changed" => [
				"/text/meta.php" => "<?php return array (\n  '/project/company/general/motto' => \n  array (\n    'format' => 'plain',\n    'maxlength' => 80,\n  ),\n  '/project/company/general/retired' => \n  array (\n    'format' => 'lines',\n  ),\n  '/project/company/general/phone' => \n  array (\n    'format' => 'plain',\n    'maxlength' => 45,\n  ),\n);",
			],
		],
		"change the format of a key" => [
			"status" => 200,
			"body" => [
				"ok" => true,
			],
			"changed" => [
				"/text/de_DE.php" => "<?php return array (\n  '[[/project/company/general/motto]]' => 'Immer',\n  '[[/template/page-home/hero/title]]' => 'Willkommen',\n  '[[/project/company/general/name]]' => 'Firma',\n  '[[/project/company/general/native]]' => '',\n  '[[/project/company/general/some]]' => 'Teil',\n  '[[/project/company/general/dup]]' => '',\n  '[[/project/company/general/lines]]' => 'Eins<br>Zwei',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News de',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/neuigkeiten',\n);",
				"/text/en_US.php" => "<?php return array (\n  '[[/project/company/general/motto]]' => 'Always',\n  '[[/template/page-home/hero/title]]' => 'Welcome',\n  '[[/project/company/general/name]]' => 'Company',\n  '[[/project/company/general/native]]' => 'Native empty',\n  '[[/project/company/general/lines]]' => 'One<br>Two',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News en',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n);",
				"/text/fr_FR.php" => "<?php return array (\n  '[[/project/company/general/motto]]' => 'Toujours',\n  '[[/template/page-home/hero/title]]' => 'Bienvenue',\n  '[[/project/company/general/name]]' => 'Societe',\n  '[[/project/company/general/native]]' => 'Vide natif',\n  '[[/project/company/general/some]]' => '',\n  '[[/project/company/general/lines]]' => 'Un<br>Deux',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News fr',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n);",
				"/text/meta.php" => "<?php return array (\n  '/project/company/general/motto' => \n  array (\n    'format' => 'plain',\n    'maxlength' => 80,\n  ),\n  '/project/company/general/retired' => \n  array (\n    'format' => 'lines',\n  ),\n  '/project/company/general/phone' => \n  array (\n    'format' => 'plain',\n    'maxlength' => 40,\n  ),\n  '/project/company/general/lines' => \n  array (\n    'format' => 'lines',\n  ),\n);",
			],
		],
		"hide a key" => [
			"status" => 200,
			"body" => [
				"ok" => true,
			],
			"changed" => [
				"/text/blacklist.php" => "<?php return array (\n  0 => '/project/company/general/motto',\n  1 => '/project/company/general/retired',\n  2 => '/_nino/webpage/site-news/uri',\n  3 => '/project/company/general/name',\n);",
			],
		],
		"set the limit of a key" => [
			"status" => 200,
			"body" => [
				"ok" => true,
			],
			"changed" => [
				"/text/meta.php" => "<?php return array (\n  '/project/company/general/motto' => \n  array (\n    'format' => 'plain',\n    'maxlength' => 80,\n  ),\n  '/project/company/general/retired' => \n  array (\n    'format' => 'lines',\n  ),\n  '/project/company/general/phone' => \n  array (\n    'format' => 'plain',\n    'maxlength' => 40,\n  ),\n  '/project/company/general/name' => \n  array (\n    'maxlength' => 100,\n  ),\n);",
			],
		],
		"scan: create one key and ignore another" => [
			"status" => 200,
			"body" => [
				"created" => 1,
				"ignored" => 1,
				"skipped" => 0,
			],
			"changed" => [
				"/text/de_DE.php" => "<?php return array (\n  '[[/project/company/general/motto]]' => 'Immer',\n  '[[/template/page-home/hero/title]]' => 'Willkommen',\n  '[[/project/company/general/name]]' => 'Firma',\n  '[[/project/company/general/native]]' => '',\n  '[[/project/company/general/some]]' => 'Teil',\n  '[[/project/company/general/dup]]' => '',\n  '[[/project/company/general/lines]]' => 'Eins\nZwei',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News de',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/neuigkeiten',\n  '[[/template/page-home/hero/missing]]' => 'Fehlt',\n);",
				"/text/en_US.php" => "<?php return array (\n  '[[/project/company/general/motto]]' => 'Always',\n  '[[/template/page-home/hero/title]]' => 'Welcome',\n  '[[/project/company/general/name]]' => 'Company',\n  '[[/project/company/general/native]]' => 'Native empty',\n  '[[/project/company/general/lines]]' => 'One\nTwo',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News en',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n  '[[/template/page-home/hero/missing]]' => '',\n);",
				"/text/fr_FR.php" => "<?php return array (\n  '[[/project/company/general/motto]]' => 'Toujours',\n  '[[/template/page-home/hero/title]]' => 'Bienvenue',\n  '[[/project/company/general/name]]' => 'Societe',\n  '[[/project/company/general/native]]' => 'Vide natif',\n  '[[/project/company/general/some]]' => '',\n  '[[/project/company/general/lines]]' => 'Un\nDeux',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News fr',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n  '[[/template/page-home/hero/missing]]' => '',\n);",
				"/text/blacklist.php" => "<?php return array (\n  0 => '/project/company/general/motto',\n  1 => '/project/company/general/retired',\n  2 => '/_nino/webpage/site-news/uri',\n  3 => '/template/page-home/hero/other',\n);",
			],
		],
		"delete a key that is held in both shapes" => [
			"status" => 200,
			"body" => [
				"ok" => true,
			],
			"changed" => [
				"/text/global.php" => "<?php return array (\n  '[[/project/company/general/phone]]' => '+49 1',\n  '[[/project/company/general/fax]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n);",
				"/text/de_DE.php" => "<?php return array (\n  '[[/project/company/general/motto]]' => 'Immer',\n  '[[/template/page-home/hero/title]]' => 'Willkommen',\n  '[[/project/company/general/name]]' => 'Firma',\n  '[[/project/company/general/native]]' => '',\n  '[[/project/company/general/some]]' => 'Teil',\n  '[[/project/company/general/lines]]' => 'Eins\nZwei',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News de',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/neuigkeiten',\n);",
			],
		],
		"rename a key that is held in both shapes" => [
			"status" => 200,
			"body" => [
				"ok" => true,
				"key" => "/project/company/general/dup-new",
			],
			"changed" => [
				"/text/global.php" => "<?php return array (\n  '[[/project/company/general/phone]]' => '+49 1',\n  '[[/project/company/general/fax]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/news',\n  '[[/project/company/general/dup-new]]' => 'Global',\n);",
				"/text/de_DE.php" => "<?php return array (\n  '[[/project/company/general/motto]]' => 'Immer',\n  '[[/template/page-home/hero/title]]' => 'Willkommen',\n  '[[/project/company/general/name]]' => 'Firma',\n  '[[/project/company/general/native]]' => '',\n  '[[/project/company/general/some]]' => 'Teil',\n  '[[/project/company/general/lines]]' => 'Eins\nZwei',\n  '[[/_nino/webpage/site-news/name]]' => 'News',\n  '[[/_nino/webpage/site-news/title]]' => 'News de',\n  '[[/_nino/webpage/site-news/description]]' => '',\n  '[[/_nino/webpage/site-news/uri]]' => '/neuigkeiten',\n  '[[/project/company/general/dup-new]]' => '',\n);",
			],
		],
	];
}
