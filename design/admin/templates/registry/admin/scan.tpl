{* registry/scans/<id>: every check of one release; a held-back release can be released here with a reason. *}
{include uri='design:registry/parts/header.tpl' title=concat( $scan.package_name, ' ', $scan.version_text )}
<section class="a4-card" aria-labelledby="registry-scan-title">
<div class="a4-card-head a4-row is-between"><h2 class="a4-h2" id="registry-scan-title">{'Checks'|i18n( 'extension/exp_package_registry' )} #{$scan.id}</h2>
<span>{include uri='design:registry/parts/state.tpl' state=$scan.state}</span></div>
<p>{$scan.summary|wash} <span class="a4-meta">{$scan.runner|wash} · {$scan.finished_text|wash}</span></p>
{include uri='design:registry/parts/checks.tpl' checks=$scan.checks}
{if and( $version, $version.blocked )}
<form class="a4-form a4-registry-gap" method="post" action={'/registry/action'|ezurl}>
<input type="hidden" name="RegistryAction" value="release"><input type="hidden" name="VersionID" value="{$version.id}"><input type="hidden" name="RedirectURI" value="{concat( '/registry/scans/', $scan.id )|wash}">
<div class="a4-field"><label class="a4-label" for="registry-reason">{'Release it anyway: why?'|i18n( 'extension/exp_package_registry' )}</label>
<input class="a4-input" id="registry-reason" name="Reason" type="text" required maxlength="300"></div>
<div class="a4-actions"><button class="a4-btn a4-btn-outline-danger" type="submit">{'Release this version'|i18n( 'extension/exp_package_registry' )}</button></div>
</form>
{/if}
{if $version}
<form class="a4-registry-gap" method="post" action={'/registry/action'|ezurl}><input type="hidden" name="RegistryAction" value="scan"><input type="hidden" name="VersionID" value="{$version.id}"><input type="hidden" name="RedirectURI" value="{concat( '/registry/scans/', $scan.id )|wash}"><button class="a4-btn" type="submit">{'Run the checks again'|i18n( 'extension/exp_package_registry' )}</button></form>
{/if}
</section>
{include uri='design:registry/parts/footer.tpl'}
