{* The seller side of a package's page (its maintainers and administrators): the license keys that open it, by state,
   with their uses, and the store's seller dashboard. Parameters: keys, counts, dashboard. *}
<section class="epr-section" aria-labelledby="epr-seller-title" id="seller">
<h2 class="epr-h2" id="epr-seller-title">{'Licenses'|i18n( 'extension/exp_package_registry' )}</h2>
<p><span class="epr-badge is-ok">{'%n active'|i18n( 'extension/exp_package_registry',, hash( '%n', $counts.active ) )}</span> <span class="epr-badge">{'%n expired'|i18n( 'extension/exp_package_registry',, hash( '%n', $counts.expired ) )}</span> <span class="epr-badge is-bad">{'%n revoked'|i18n( 'extension/exp_package_registry',, hash( '%n', $counts.revoked ) )}</span> <span class="epr-muted">{'%n uses'|i18n( 'extension/exp_package_registry',, hash( '%n', $counts.uses ) )}</span></p>
{if $dashboard}<p><a class="epr-btn" href="{$dashboard|wash}" rel="noopener">{'Sales, payouts, refunds and reviews: the store\'s seller dashboard'|i18n( 'extension/exp_package_registry' )}</a></p>{/if}
{if $keys|count}
<table class="epr-table">
<thead><tr><th scope="col">{'Key'|i18n( 'extension/exp_package_registry' )}</th><th scope="col">{'State'|i18n( 'extension/exp_package_registry' )}</th><th scope="col">{'Label'|i18n( 'extension/exp_package_registry' )}</th><th scope="col">{'Made'|i18n( 'extension/exp_package_registry' )}</th><th scope="col">{'Expires'|i18n( 'extension/exp_package_registry' )}</th><th scope="col">{'Uses'|i18n( 'extension/exp_package_registry' )}</th><th scope="col">{'Last used'|i18n( 'extension/exp_package_registry' )}</th></tr></thead>
<tbody>
{foreach $keys as $k}
<tr><td><code class="epr-ref">{$k.key_prefix|wash}…</code></td>
<td><span class="epr-badge{if eq( $k.status, 'active' )} is-ok{elseif eq( $k.status, 'revoked' )} is-bad{/if}">{$k.status|wash}</span></td>
<td>{$k.label|wash}</td>
<td>{$k.created|l10n( 'shortdate' )}</td>
<td>{if $k.expires}{$k.expires|l10n( 'shortdate' )}{else}{'never'|i18n( 'extension/exp_package_registry' )}{/if}</td>
<td>{$k.uses}</td>
<td>{if $k.last_used}{$k.last_used|l10n( 'shortdatetime' )}{else}–{/if}</td></tr>
{/foreach}
</tbody>
</table>
{else}
<p class="epr-empty">{'No license key opens this package yet.'|i18n( 'extension/exp_package_registry' )}</p>
{/if}
</section>
