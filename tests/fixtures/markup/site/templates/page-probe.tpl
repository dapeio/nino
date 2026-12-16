<!-- nino:template-name Probe -->
[template /templates/html-header]
<section id="intro">
	<h1>[[/template/page-probe/intro/title]]</h1>
	<p>[[/template/page-probe/intro/text]]</p>
	[imagevalues /template/page-probe/intro/picture]<img src="[[src]]" width="[[width]]" height="[[height]]" alt="[[alt]]">[else]<span>[[/project/company/general/name]]</span>[/imagevalues]
	[link /_nino/webpage/probe-two/uri class="next"][[/_nino/webpage/probe-two/name]][/link]
</section>
<section id="list">
	<ul>[elements /probe sort="title"]<li data-u="[[.uri]]"[[.lang]]>[[title]]: [[price]]</li>[/elements]</ul>
</section>
<section id="form">
	<form method="post" action="[[/_nino/webpage/probe/uri]]">[csrf]<button type="submit">[[/template/page-probe/form/send]]</button></form>
</section>
[template /templates/html-footer]
