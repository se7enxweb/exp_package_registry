{* registry/package/<vendor>/<name>: one package. *}
<div class="epr-page">
{include uri='design:registry/parts/head.tpl'}

<section class="epr-package-head">
<h1 class="epr-title">{$package.name|wash}</h1>
{if $package.is_private}<span class="epr-badge is-warn">{'private: installs need a license key'|i18n( 'extension/exp_package_registry' )}</span>{/if}
{if $package.abandoned}<span class="epr-badge is-warn">{if $package.replacement}{'abandoned, use %r'|i18n( 'extension/exp_package_registry',, hash( '%r', $package.replacement ) )|wash}{else}{'abandoned'|i18n( 'extension/exp_package_registry' )}{/if}</span>{/if}
<p class="epr-lead">{$package.description|wash}</p>
<pre class="epr-pre">composer require {$package.name|wash}</pre>
{if $package.is_private}<pre class="epr-pre">composer config http-basic.{$registry_host|wash} &lt;account&gt; &lt;license key&gt;</pre>{/if}
</section>

<div class="epr-columns">
<div class="epr-main">
{if $readme_html}
<section class="epr-section epr-readme" aria-label="README">{$readme_html}</section>
{/if}

<section class="epr-section" aria-labelledby="epr-versions-title">
<h2 class="epr-h2" id="epr-versions-title">{'Versions'|i18n( 'extension/exp_package_registry' )}</h2>
{if $rows|count|eq( 0 )}
<p class="epr-empty">{'No version yet: the first crawl is queued.'|i18n( 'extension/exp_package_registry' )}</p>
{else}
<table class="epr-table">
<thead><tr><th>{'Version'|i18n( 'extension/exp_package_registry' )}</th><th>{'Released'|i18n( 'extension/exp_package_registry' )}</th><th>{'Requires'|i18n( 'extension/exp_package_registry' )}</th><th>{'Checks'|i18n( 'extension/exp_package_registry' )}</th><th class="epr-num">{'Downloads'|i18n( 'extension/exp_package_registry' )}</th></tr></thead>
<tbody>
{foreach $rows as $r}{def $v = $r.version}
<tr{if $r.published|not} class="is-held"{/if}>
<td><strong>{$v.version|wash}</strong>{if ne( $r.stability, 'stable' )} <span class="epr-badge">{$r.stability|wash}</span>{/if}{if $v.blocked} <span class="epr-badge is-bad">{'held back'|i18n( 'extension/exp_package_registry' )}</span>{/if}<br><code class="epr-ref">{$v.reference|shorten( 12, '' )}</code></td>
<td class="epr-nowrap">{$v.released_text|wash}</td>
<td>{foreach $v.requires as $name => $constraint}<span class="epr-req">{$name|wash} {$constraint|wash}</span> {/foreach}</td>
<td>{if $v.scan_state}{include uri='design:registry/parts/state.tpl' state=$v.scan_state}{else}–{/if}</td>
<td class="epr-num">{$r.downloads}</td>
</tr>
{undef $v}{/foreach}
</tbody>
</table>
{/if}
</section>

{if $scan}
<section class="epr-section" aria-labelledby="epr-checks-title">
<h2 class="epr-h2" id="epr-checks-title">{'Checks of %v'|i18n( 'extension/exp_package_registry',, hash( '%v', $selected.version ) )|wash}</h2>
<p>{include uri='design:registry/parts/state.tpl' state=$scan.state} {$scan.summary|wash} <span class="epr-muted">{$scan.runner|wash} · {$scan.finished_text|wash}</span></p>
{include uri='design:registry/parts/checks.tpl' checks=$scan.checks}
{include uri='design:registry/parts/matrix.tpl' matrix=$scan.matrix}
</section>
{/if}
{if $can_maintain}{include uri='design:registry/parts/seller.tpl' keys=$seller_keys counts=$seller_counts dashboard=$seller_dashboard}{/if}
</div>

<aside class="epr-side">
<dl class="epr-facts">
<dt>{'Downloads'|i18n( 'extension/exp_package_registry' )}</dt><dd>{'%t total · %m in 30 days · %d today'|i18n( 'extension/exp_package_registry',, hash( '%t', $downloads.total, '%m', $downloads.monthly, '%d', $downloads.daily ) )}</dd>
{if $package.latest}<dt>{'Latest'|i18n( 'extension/exp_package_registry' )}</dt><dd>{$package.latest|wash}</dd>{/if}
<dt>{'Type'|i18n( 'extension/exp_package_registry' )}</dt><dd>{$package.type|wash}</dd>
{if $package.license}<dt>{'License'|i18n( 'extension/exp_package_registry' )}</dt><dd>{$package.license|wash}</dd>{/if}
{if $show_repository}<dt>{'Repository'|i18n( 'extension/exp_package_registry' )}</dt><dd><a href="{$package.repository|wash}" rel="nofollow noopener">{$package.repository|wash}</a></dd>{/if}
{if $package.homepage}<dt>{'Homepage'|i18n( 'extension/exp_package_registry' )}</dt><dd><a href="{$package.homepage|wash}" rel="nofollow noopener">{$package.homepage|wash}</a></dd>{/if}
<dt>{'Maintainers'|i18n( 'extension/exp_package_registry' )}</dt><dd>{foreach $maintainers as $m}{$m.user_name|wash}{delimiter}, {/delimiter}{/foreach}</dd>
{if $package.keyword_list|count}<dt>{'Keywords'|i18n( 'extension/exp_package_registry' )}</dt><dd>{foreach $package.keyword_list as $k}<a class="epr-badge" href={concat( '/registry/list/(q)/', $k )|ezurl}>{$k|wash}</a> {/foreach}</dd>{/if}
<dt>{'Crawled'|i18n( 'extension/exp_package_registry' )}</dt><dd>{if $package.crawled}{$package.crawled|l10n( 'shortdatetime' )}{else}–{/if} {include uri='design:registry/parts/state.tpl' state=$package.state}</dd>
</dl>
<div class="epr-spark" role="img" aria-label="{'Downloads per day over the last 30 days'|i18n( 'extension/exp_package_registry' )|wash}">
{foreach $daily as $d}<span class="epr-spark-bar epr-pct-{$d.pct|div( 4 )|round|mul( 4 )}" title="{$d.label|wash}: {$d.hits}"></span>{/foreach}
</div>
{if $can_maintain}
<form method="post" action={'/registry/action'|ezurl}>
<input type="hidden" name="RegistryAction" value="crawl"><input type="hidden" name="PackageID" value="{$package.id}"><input type="hidden" name="RedirectURI" value="{concat( '/', $package.url )|wash}">
<button class="epr-btn" type="submit">{'Crawl now'|i18n( 'extension/exp_package_registry' )}</button>
</form>
{/if}
</aside>
</div>
</div>
