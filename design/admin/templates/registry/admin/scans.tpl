{* registry/scans: the checks of the releases, newest first. *}
{include uri='design:registry/parts/header.tpl' title='Checks'|i18n( 'extension/exp_package_registry' )}
<section class="a4-card" aria-labelledby="registry-scans-title">
<div class="a4-card-head"><h2 class="a4-h2" id="registry-scans-title">{'Checks of the releases'|i18n( 'extension/exp_package_registry' )}</h2></div>
{if $scans|count|eq( 0 )}
<p class="a4-empty">{'No release has been checked yet.'|i18n( 'extension/exp_package_registry' )}</p>
{else}
<div class="a4-table-wrap" tabindex="0" role="region" aria-labelledby="registry-scans-title">
<table class="a4-table is-compact">
<thead><tr><th class="a4-num">#</th><th>{'Package'|i18n( 'extension/exp_package_registry' )}</th><th>{'Version'|i18n( 'extension/exp_package_registry' )}</th><th>{'Runner'|i18n( 'extension/exp_package_registry' )}</th><th>{'State'|i18n( 'extension/exp_package_registry' )}</th><th>{'Summary'|i18n( 'extension/exp_package_registry' )}</th><th>{'Finished'|i18n( 'extension/exp_package_registry' )}</th></tr></thead>
<tbody>
{foreach $scans as $s}
<tr>
<td class="a4-num"><a href={concat( '/registry/scans/', $s.id )|ezurl}>{$s.id}</a></td>
<td>{$s.package_name|wash}</td>
<td>{$s.version_text|wash}</td>
<td>{$s.runner|wash}</td>
<td>{include uri='design:registry/parts/state.tpl' state=$s.state}{if $s.blocking} <span class="a4-tag is-warn">{'held back'|i18n( 'extension/exp_package_registry' )}</span>{/if}</td>
<td>{$s.summary|wash}</td>
<td class="a4-nowrap">{$s.finished_text|wash}</td>
</tr>
{/foreach}
</tbody>
</table>
</div>
{/if}
</section>
{include uri='design:registry/parts/footer.tpl'}
