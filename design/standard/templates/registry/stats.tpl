{* registry/stats: downloads of the registry. *}
<div class="epr-page">
{include uri='design:registry/parts/head.tpl'}
<h1 class="epr-title">{'Statistics'|i18n( 'extension/exp_package_registry' )}</h1>
<ul class="epr-figures">
<li><strong>{$package_count}</strong><span>{'packages'|i18n( 'extension/exp_package_registry' )}</span></li>
<li><strong>{$totals.total}</strong><span>{'downloads'|i18n( 'extension/exp_package_registry' )}</span></li>
<li><strong>{$totals.monthly}</strong><span>{'in the last 30 days'|i18n( 'extension/exp_package_registry' )}</span></li>
<li><strong>{$totals.daily}</strong><span>{'today'|i18n( 'extension/exp_package_registry' )}</span></li>
</ul>
<section class="epr-section" aria-labelledby="epr-daily-title">
<h2 class="epr-h2" id="epr-daily-title">{'Downloads per day'|i18n( 'extension/exp_package_registry' )}</h2>
<div class="epr-spark is-large" role="img" aria-label="{'Downloads per day over the last 30 days; the table has the numbers.'|i18n( 'extension/exp_package_registry' )|wash}">
{foreach $daily as $d}<span class="epr-spark-bar epr-pct-{$d.pct|div( 4 )|round|mul( 4 )}" title="{$d.label|wash}: {$d.hits}"></span>{/foreach}
</div>
<details><summary>{'Show as a table'|i18n( 'extension/exp_package_registry' )}</summary>
<table class="epr-table"><thead><tr><th>{'Day'|i18n( 'extension/exp_package_registry' )}</th><th class="epr-num">{'Downloads'|i18n( 'extension/exp_package_registry' )}</th></tr></thead>
<tbody>{foreach $daily as $d}<tr><td>{$d.label|wash}</td><td class="epr-num">{$d.hits}</td></tr>{/foreach}</tbody></table>
</details>
</section>
<section class="epr-section" aria-labelledby="epr-top-title">
<h2 class="epr-h2" id="epr-top-title">{'Most downloaded'|i18n( 'extension/exp_package_registry' )}</h2>
<ol class="epr-top">{foreach $top as $p}<li><a href={$p.url|ezurl}>{$p.name|wash}</a> <span class="epr-muted">{$p.downloads}</span></li>{/foreach}</ol>
</section>
</div>
