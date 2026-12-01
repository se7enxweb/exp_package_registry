{* The checks of a scan as a table. Input: $checks (list of hash id, label, status, blocking, message, details). *}
<div class="a4-table-wrap" tabindex="0" role="region">
<table class="a4-table is-compact">
<thead><tr><th>{'Check'|i18n( 'extension/exp_package_registry' )}</th><th>{'Result'|i18n( 'extension/exp_package_registry' )}</th><th>{'Details'|i18n( 'extension/exp_package_registry' )}</th></tr></thead>
<tbody>
{foreach $checks as $c}
<tr>
<td>{$c.label|wash}</td>
<td class="a4-nowrap">{include uri='design:registry/parts/state.tpl' state=$c.status}{if $c.blocking} <span class="a4-tag is-warn">{'blocks'|i18n( 'extension/exp_package_registry' )}</span>{/if}</td>
<td>{$c.message|wash}{if $c.details|count} <details><summary>{$c.details|count}</summary><ul class="a4-registry-details">{foreach $c.details as $d}<li><code class="a4-code">{$d|wash}</code></li>{/foreach}</ul></details>{/if}</td>
</tr>
{/foreach}
</tbody>
</table>
</div>
