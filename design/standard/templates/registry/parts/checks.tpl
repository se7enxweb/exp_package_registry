{* The checks of a scan (public pages). Input: $checks *}
<table class="epr-table">
<thead><tr><th>{'Check'|i18n( 'extension/exp_package_registry' )}</th><th>{'Result'|i18n( 'extension/exp_package_registry' )}</th><th>{'Details'|i18n( 'extension/exp_package_registry' )}</th></tr></thead>
<tbody>
{foreach $checks as $c}
<tr><td>{$c.label|wash}</td><td>{include uri='design:registry/parts/state.tpl' state=$c.status}{if $c.blocking} <span class="epr-badge is-warn">{'blocks'|i18n( 'extension/exp_package_registry' )}</span>{/if}</td>
<td>{$c.message|wash}{if $c.details|count} <details><summary>{$c.details|count}</summary><ul class="epr-details">{foreach $c.details as $d}<li><code>{$d|wash}</code></li>{/foreach}</ul></details>{/if}</td></tr>
{/foreach}
</tbody>
</table>
