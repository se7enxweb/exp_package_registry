{* registry/keys: license keys for private packages. The key itself is shown once, right after it is made. *}
{include uri='design:registry/parts/header.tpl' title='License keys'|i18n( 'extension/exp_package_registry' )}

{if $new_key}
<section class="a4-card is-ok" aria-labelledby="registry-newkey-title">
<div class="a4-card-head"><h2 class="a4-h2" id="registry-newkey-title">{'Key %id: copy it now'|i18n( 'extension/exp_package_registry',, hash( '%id', $new_key.id ) )}</h2></div>
<p><code class="a4-code a4-registry-key">{$new_key.key|wash}</code></p>
<p class="a4-help">{'Only its SHA-256 is stored, so it cannot be shown again. The buyer adds it to Composer:'|i18n( 'extension/exp_package_registry' )}</p>
<pre class="a4-pre">composer config http-basic.{$host|wash} &lt;account&gt; {$new_key.key|wash}</pre>
</section>
{/if}

<section class="a4-card a4-registry-gap" aria-labelledby="registry-createkey-title">
<div class="a4-card-head"><h2 class="a4-h2" id="registry-createkey-title">{'Create a key'|i18n( 'extension/exp_package_registry' )}</h2></div>
<form class="a4-form" method="post" action={'/registry/action'|ezurl}>
<input type="hidden" name="RegistryAction" value="key_create"><input type="hidden" name="RedirectURI" value="/registry/keys">
<div class="a4-field"><label class="a4-label" for="registry-scope">{'Packages'|i18n( 'extension/exp_package_registry' )}</label>
<input class="a4-input" id="registry-scope" name="Scope" type="text" required placeholder="vendor/package, vendor/*" list="registry-private-packages">
<datalist id="registry-private-packages">{foreach $private_packages as $p}<option value="{$p.name|wash}"></option>{/foreach}</datalist>
<p class="a4-help">{'Package names or vendor/* patterns, separated by commas; * opens every private package.'|i18n( 'extension/exp_package_registry' )}</p></div>
<div class="a4-field"><label class="a4-label" for="registry-label">{'Label'|i18n( 'extension/exp_package_registry' )}</label>
<input class="a4-input" id="registry-label" name="Label" type="text" maxlength="255"></div>
<div class="a4-field"><label class="a4-label" for="registry-days">{'Valid for (days, 0: no end)'|i18n( 'extension/exp_package_registry' )}</label>
<input class="a4-input is-auto" id="registry-days" name="Days" type="number" min="0" value="0"></div>
<div class="a4-actions"><button class="a4-btn a4-btn-primary" type="submit">{'Create the key'|i18n( 'extension/exp_package_registry' )}</button></div>
</form>
</section>

<section class="a4-card a4-registry-gap" aria-labelledby="registry-keys-title">
<div class="a4-card-head"><h2 class="a4-h2" id="registry-keys-title">{'Keys'|i18n( 'extension/exp_package_registry' )} <span class="a4-meta">{$keys|count}</span></h2></div>
{if $keys|count|eq( 0 )}
<p class="a4-empty">{'No license keys yet.'|i18n( 'extension/exp_package_registry' )}</p>
{else}
<div class="a4-table-wrap" tabindex="0" role="region" aria-labelledby="registry-keys-title">
<table class="a4-table is-compact">
<thead><tr><th class="a4-num">#</th><th>{'Key'|i18n( 'extension/exp_package_registry' )}</th><th>{'Packages'|i18n( 'extension/exp_package_registry' )}</th><th>{'Label'|i18n( 'extension/exp_package_registry' )}</th><th>{'State'|i18n( 'extension/exp_package_registry' )}</th><th class="a4-num">{'Uses'|i18n( 'extension/exp_package_registry' )}</th><th>{'Expires'|i18n( 'extension/exp_package_registry' )}</th><th></th></tr></thead>
<tbody>
{foreach $keys as $k}
<tr>
<td class="a4-num">{$k.id}</td>
<td><code class="a4-code">{$k.key_prefix|wash}…</code></td>
<td>{foreach $k.scope_list as $s}<span class="a4-tag is-mono">{$s|wash}</span> {/foreach}</td>
<td>{$k.label|wash}</td>
<td>{if eq( $k.status, 'active' )}<span class="a4-tag is-ok">{'active'|i18n( 'extension/exp_package_registry' )}</span>{else}<span class="a4-tag is-bad">{$k.status|wash}</span>{/if}</td>
<td class="a4-num">{$k.uses}</td>
<td class="a4-nowrap">{if $k.expires}{$k.expires|l10n( 'shortdate' )}{else}–{/if}</td>
<td>{if eq( $k.status, 'active' )}<form method="post" action={'/registry/action'|ezurl}><input type="hidden" name="RegistryAction" value="key_revoke"><input type="hidden" name="KeyID" value="{$k.id}"><input type="hidden" name="RedirectURI" value="/registry/keys"><button class="a4-btn a4-btn-small a4-btn-outline-danger" type="submit" data-a4-confirm="{'Revoke this key? Composer installs with it stop at once.'|i18n( 'extension/exp_package_registry' )|wash}">{'Revoke'|i18n( 'extension/exp_package_registry' )}</button></form>{/if}</td>
</tr>
{/foreach}
</tbody>
</table>
</div>
{/if}
</section>

{include uri='design:registry/parts/footer.tpl'}
