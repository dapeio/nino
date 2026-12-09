/**
 *	Nino										A compact filesystembased php framework
 *	locked-text.js					The sentences of the page that stands in place of the setup wizard where
 *													its folder is not part of the delivery (templates/page-locked.tpl), in German and in
 *													English under the same keys - see recovery-text.js for why a page outside the workbench
 *													has a table of its own. German is the default.
 *
 *	@package								Dape/Nino
 *	@author									David Perchermeier <mail@dape.io>
 *	@link										https://github.com/dapeio/nino
 */

( function(wn,dc,dE,bd) {

	Nino.pageText.register( {

		de : {
			'/_admin/page/title'				: 'Admin',
			'/_admin/page/language-other'	: 'English',
			'/_admin/page/error/failed'	: 'Die Anfrage hat nicht geklappt (Status %s).',
			'/_admin/locked/title'			: 'Noch nicht eingerichtet',
			'/_admin/locked/text'				: 'Der Einrichtungsassistent ist in diesem Projekt noch nie gelaufen, und sein Ordner _admin/install/ fehlt in diesem Release. Stelle den Ordner aus dem Nino-Release wieder her, um das Projekt einzurichten.',
		},

		en : {
			'/_admin/page/title'				: 'Admin',
			'/_admin/page/language-other'	: 'Deutsch',
			'/_admin/page/error/failed'	: 'The request failed (status %s).',
			'/_admin/locked/title'			: 'Not set up yet',
			'/_admin/locked/text'				: 'The setup wizard has never run in this project, and its folder _admin/install/ isn’t part of this release. Restore the folder from the Nino release to set up the project.',
		},
	} );

})(window, document, document.documentElement, document.body);
