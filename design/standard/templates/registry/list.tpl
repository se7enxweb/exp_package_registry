{* registry/list: search and browse the public packages, the most downloaded first. *}
<div class="epr-page">
{include uri='design:registry/parts/head.tpl' query=$query}

{if eq( $query, '' )}
<section class="epr-hero">
<h1 class="epr-title">{$registry_name|wash}</h1>
<p class="epr-lead">{'The package repository of Exponential: %n packages, %d downloads in the last 30 days.'|i18n( 'extension/exp_package_registry',, hash( '%n', $package_count, '%d', $totals.monthly ) )}</p>
<p>{'Use it in a project:'|i18n( 'extension/exp_package_registry' )}</p>
<pre class="epr-pre">composer config repositories.exponential composer {$repository_url|wash}</pre>
</section>
{/if}

<section class="epr-section" aria-labelledby="epr-results-title">
<h2 class="epr-h2" id="epr-results-title">{if $query}{'%n packages match "%q"'|i18n( 'extension/exp_package_registry',, hash( '%n', $total, '%q', $query ) )|wash}{elseif $vendor}{$vendor|wash}{else}{'Packages'|i18n( 'extension/exp_package_registry' )}{/if}</h2>
{if $packages|count|eq( 0 )}
<p class="epr-empty">{'No package found.'|i18n( 'extension/exp_package_registry' )}</p>
{else}
<ul class="epr-list">
{foreach $packages as $p}
<li class="epr-item">
<div class="epr-item-main">
<a class="epr-item-name" href={$p.url|ezurl}>{$p.name|wash}</a>
{if $p.abandoned}<span class="epr-badge is-warn">{'abandoned'|i18n( 'extension/exp_package_registry' )}</span>{/if}
<p class="epr-item-desc">{$p.description|wash}</p>
</div>
<dl class="epr-item-meta">
<dt class="epr-sr-only">{'Latest'|i18n( 'extension/exp_package_registry' )}</dt><dd>{$p.latest|wash}</dd>
<dt class="epr-sr-only">{'Downloads'|i18n( 'extension/exp_package_registry' )}</dt><dd>{'%n downloads'|i18n( 'extension/exp_package_registry',, hash( '%n', $p.downloads ) )}</dd>
</dl>
</li>
{/foreach}
</ul>
{include name=navigator uri='design:navigator/google.tpl' page_uri=$page_base item_count=$total view_parameters=hash( 'offset', $offset ) item_limit=$limit}
{/if}
</section>
</div>
