{* The compatibility matrix of a release (the cluster runner): one row per cell, Exponential, PHP and database, its
   state and what was checked. Parameter: matrix (expPackageRegistryScan::matrix()). *}
{if $matrix|count}
<h3 class="epr-h3">{'Compatibility matrix'|i18n( 'extension/exp_package_registry' )}</h3>
<table class="epr-table">
<thead><tr><th scope="col">{'Exponential'|i18n( 'extension/exp_package_registry' )}</th><th scope="col">{'PHP'|i18n( 'extension/exp_package_registry' )}</th><th scope="col">{'Database'|i18n( 'extension/exp_package_registry' )}</th><th scope="col">{'State'|i18n( 'extension/exp_package_registry' )}</th><th scope="col">{'Checked'|i18n( 'extension/exp_package_registry' )}</th></tr></thead>
<tbody>
{foreach $matrix as $cell}
<tr><td>{$cell.exponential|wash}</td><td>{$cell.php|wash}</td><td>{$cell.database|wash}</td><td>{include uri='design:registry/parts/state.tpl' state=$cell.status}</td><td class="epr-muted">{$cell.notes|wash}</td></tr>
{/foreach}
</tbody>
</table>
{/if}
