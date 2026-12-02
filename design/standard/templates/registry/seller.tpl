{* registry/seller: the packages the signed-in user maintains, with their license keys, downloads and checks. *}
<div class="epr-page">
{include uri='design:registry/parts/head.tpl'}
<section class="epr-section" aria-labelledby="epr-seller-title">
<h1 class="epr-title" id="epr-seller-title">{'Your packages'|i18n( 'extension/exp_package_registry' )}</h1>
<p class="epr-lead">{'The packages you maintain here: the license keys that open them (buyers\' keys come from the store), their downloads and the checks of the newest release. Each package\'s page lists its keys.'|i18n( 'extension/exp_package_registry' )}</p>
{if $dashboard}<p><a class="epr-btn" href="{$dashboard|wash}" rel="noopener">{'Sales, payouts, refunds and reviews: the store\'s seller dashboard'|i18n( 'extension/exp_package_registry' )}</a></p>{/if}
{if $rows|count|eq( 0 )}
<p class="epr-empty">{'You maintain no package here yet.'|i18n( 'extension/exp_package_registry' )} <a href={'/registry/submit'|ezurl}>{'Submit one'|i18n( 'extension/exp_package_registry' )}</a></p>
{else}
<table class="epr-table">
<thead><tr><th scope="col">{'Package'|i18n( 'extension/exp_package_registry' )}</th><th scope="col">{'License keys'|i18n( 'extension/exp_package_registry' )}</th><th scope="col">{'Key uses'|i18n( 'extension/exp_package_registry' )}</th><th scope="col">{'Downloads (30 days)'|i18n( 'extension/exp_package_registry' )}</th><th scope="col">{'Checks'|i18n( 'extension/exp_package_registry' )}</th></tr></thead>
<tbody>
{foreach $rows as $r}
<tr>
<td><a href="{concat( '/', $r.package.url )|ezurl( 'no' )}#seller"><strong>{$r.package.name|wash}</strong></a>{if $r.package.is_private} <span class="epr-badge is-warn">{'private'|i18n( 'extension/exp_package_registry' )}</span>{/if}{if $r.package.latest}<br><span class="epr-muted">{$r.package.latest|wash}</span>{/if}</td>
<td><span class="epr-badge is-ok">{'%n active'|i18n( 'extension/exp_package_registry',, hash( '%n', $r.keys.active ) )}</span> <span class="epr-badge">{'%n expired'|i18n( 'extension/exp_package_registry',, hash( '%n', $r.keys.expired ) )}</span> <span class="epr-badge is-bad">{'%n revoked'|i18n( 'extension/exp_package_registry',, hash( '%n', $r.keys.revoked ) )}</span></td>
<td>{$r.keys.uses}</td>
<td>{$r.downloads.monthly} <span class="epr-muted">({'%t total'|i18n( 'extension/exp_package_registry',, hash( '%t', $r.downloads.total ) )})</span></td>
<td>{if $r.scan}{include uri='design:registry/parts/state.tpl' state=$r.scan.state}{else}–{/if}</td>
</tr>
{/foreach}
</tbody>
</table>
{/if}
</section>
</div>
