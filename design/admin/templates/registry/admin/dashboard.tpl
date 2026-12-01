{* registry/admin: the packages of the registry and its key figures. Controls POST to registry/action. *}
{def $here = '/registry/admin'}
{if $state}{set $here = concat( $here, '/(state)/', $state )}{/if}
{include uri='design:registry/parts/header.tpl' title='Package registry'|i18n( 'extension/exp_package_registry' )}

<ul class="a4-figures" aria-label="{'Key figures'|i18n( 'extension/exp_package_registry' )|wash}">
    <li class="a4-figure"><a href={'/registry/admin'|ezurl}><strong>{$figures.packages}</strong><span>{'Packages'|i18n( 'extension/exp_package_registry' )}</span></a></li>
    <li class="a4-figure"><strong>{$figures.private}</strong><span>{'Private'|i18n( 'extension/exp_package_registry' )}</span></li>
    <li class="a4-figure{if gt( $figures.failed, 0 )} is-bad{/if}"><a href={'/registry/admin/(state)/failed'|ezurl}><strong>{$figures.failed}</strong><span>{'Crawl failed'|i18n( 'extension/exp_package_registry' )}</span></a></li>
    <li class="a4-figure"><strong>{$figures.versions}</strong><span>{'Versions'|i18n( 'extension/exp_package_registry' )}</span></li>
    <li class="a4-figure is-ok"><strong>{$figures.dists}</strong><span>{'Signed dists'|i18n( 'extension/exp_package_registry' )}</span></li>
    <li class="a4-figure{if gt( $figures.blocked, 0 )} is-warn{/if}"><a href={'/registry/scans'|ezurl}><strong>{$figures.blocked}</strong><span>{'Held back by checks'|i18n( 'extension/exp_package_registry' )}</span></a></li>
    <li class="a4-figure"><a href={'/registry/keys'|ezurl}><strong>{$figures.keys}</strong><span>{'License keys'|i18n( 'extension/exp_package_registry' )}</span></a></li>
    <li class="a4-figure"><strong>{$downloads.monthly}</strong><span>{'Downloads, 30 days'|i18n( 'extension/exp_package_registry' )}</span></li>
</ul>

<section class="a4-card" aria-labelledby="registry-settings-title">
<div class="a4-card-head"><h2 class="a4-h2" id="registry-settings-title">{'Registry'|i18n( 'extension/exp_package_registry' )}</h2></div>
<dl class="a4-facts is-rows">
<dt>{'Repository URL'|i18n( 'extension/exp_package_registry' )}</dt><dd><code class="a4-code">{$settings.repository_url|wash}</code></dd>
<dt>{'Mode'|i18n( 'extension/exp_package_registry' )}</dt><dd>{$settings.mode|wash}</dd>
<dt>{'Jobs run'|i18n( 'extension/exp_package_registry' )}</dt><dd>{if eq( $settings.queue, 'expqueue' )}{'through the job queue (expqueue)'|i18n( 'extension/exp_package_registry' )}{else}{'in the request (no job queue)'|i18n( 'extension/exp_package_registry' )}{/if}</dd>
<dt>{'CI runner'|i18n( 'extension/exp_package_registry' )}</dt><dd>{$settings.runner|wash}</dd>
<dt>{'Signing key'|i18n( 'extension/exp_package_registry' )}</dt><dd>{if $settings.key_id}<code class="a4-code">{$settings.key_id|wash}</code>{else}{'made with the first dist'|i18n( 'extension/exp_package_registry' )}{/if}</dd>
</dl>
</section>

<section class="a4-card a4-registry-gap" aria-labelledby="registry-packages-title">
<div class="a4-card-head a4-row is-between">
<h2 class="a4-h2" id="registry-packages-title">{'Packages'|i18n( 'extension/exp_package_registry' )} <span class="a4-meta">{$total}</span></h2>
<ul class="a4-tabs is-segmented">
<li><a href={'/registry/admin'|ezurl}{if eq( $state, '' )} class="is-current" aria-current="page"{/if}>{'All'|i18n( 'extension/exp_package_registry' )}</a></li>
{foreach array( 'ok', 'new', 'failed', 'disabled' ) as $s}<li><a href={concat( '/registry/admin/(state)/', $s )|ezurl}{if eq( $state, $s )} class="is-current" aria-current="page"{/if}>{$s|wash}</a></li>{/foreach}
</ul>
</div>
{if $packages|count|eq( 0 )}
<p class="a4-empty">{'No packages yet. Submit one by the URL of its git repository.'|i18n( 'extension/exp_package_registry' )}</p>
{else}
<div class="a4-table-wrap" tabindex="0" role="region" aria-labelledby="registry-packages-title">
<table class="a4-table is-compact">
<thead><tr>
<th>{'Package'|i18n( 'extension/exp_package_registry' )}</th>
<th>{'State'|i18n( 'extension/exp_package_registry' )}</th>
<th>{'Visibility'|i18n( 'extension/exp_package_registry' )}</th>
<th>{'Latest'|i18n( 'extension/exp_package_registry' )}</th>
<th class="a4-num">{'Versions'|i18n( 'extension/exp_package_registry' )}</th>
<th class="a4-num">{'Downloads'|i18n( 'extension/exp_package_registry' )}</th>
<th>{'Crawled'|i18n( 'extension/exp_package_registry' )}</th>
<th>{'Actions'|i18n( 'extension/exp_package_registry' )}</th>
</tr></thead>
<tbody>
{foreach $packages as $row}{def $p = $row.package}
<tr>
<td><a href={$p.url|ezurl}>{$p.name|wash}</a>{if $p.last_error}<br><span class="a4-meta a4-registry-error">{$p.last_error|wash|shorten( 140 )}</span>{/if}</td>
<td>{include uri='design:registry/parts/state.tpl' state=$p.state}</td>
<td>{if $p.is_private}<span class="a4-tag is-warn">{'private'|i18n( 'extension/exp_package_registry' )}</span>{else}<span class="a4-tag">{'public'|i18n( 'extension/exp_package_registry' )}</span>{/if}</td>
<td>{$p.latest|wash}</td>
<td class="a4-num">{$row.versions}</td>
<td class="a4-num">{$p.downloads}</td>
<td class="a4-nowrap">{if $row.crawled_ago}{'%ago ago'|i18n( 'extension/exp_package_registry',, hash( '%ago', $row.crawled_ago ) )}{else}–{/if}</td>
<td><div class="a4-row a4-registry-actions">
<form method="post" action={'/registry/action'|ezurl}><input type="hidden" name="RegistryAction" value="crawl"><input type="hidden" name="PackageID" value="{$p.id}"><input type="hidden" name="RedirectURI" value="{$here|wash}"><button class="a4-btn a4-btn-small" type="submit">{'Crawl'|i18n( 'extension/exp_package_registry' )}</button></form>
<form method="post" action={'/registry/action'|ezurl}><input type="hidden" name="RegistryAction" value="visibility"><input type="hidden" name="PackageID" value="{$p.id}"><input type="hidden" name="RedirectURI" value="{$here|wash}"><button class="a4-btn a4-btn-small a4-btn-ghost" type="submit">{if $p.is_private}{'Make public'|i18n( 'extension/exp_package_registry' )}{else}{'Make private'|i18n( 'extension/exp_package_registry' )}{/if}</button></form>
<form method="post" action={'/registry/action'|ezurl}><input type="hidden" name="RegistryAction" value="{if eq( $p.state, 'disabled' )}enable{else}disable{/if}"><input type="hidden" name="PackageID" value="{$p.id}"><input type="hidden" name="RedirectURI" value="{$here|wash}"><button class="a4-btn a4-btn-small {if eq( $p.state, 'disabled' )}a4-btn-ghost{else}a4-btn-outline-danger{/if}" type="submit">{if eq( $p.state, 'disabled' )}{'Enable'|i18n( 'extension/exp_package_registry' )}{else}{'Disable'|i18n( 'extension/exp_package_registry' )}{/if}</button></form>
</div></td>
</tr>
{undef $p}{/foreach}
</tbody>
</table>
</div>
{include name=navigator uri='design:navigator/google.tpl' page_uri=$here item_count=$total view_parameters=hash( 'offset', $offset ) item_limit=$limit}
{/if}
</section>

{include uri='design:registry/parts/footer.tpl'}
