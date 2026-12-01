{* registry/submit: submit a package by its repository URL. *}
<div class="epr-page">
{include uri='design:registry/parts/head.tpl'}
<h1 class="epr-title">{'Submit a package'|i18n( 'extension/exp_package_registry' )}</h1>
<p class="epr-lead">{'Enter the URL of a public git repository (GitHub, GitLab, any git host). Its default branch needs a composer.json with a "name"; every tag that is a version becomes a release, and the registry reads the repository again every few hours.'|i18n( 'extension/exp_package_registry' )}</p>
{if $error}<p class="epr-notice is-bad" role="alert">{$error|wash}</p>{/if}
<form class="epr-form" method="post" action={'/registry/submit'|ezurl}>
<label class="epr-label" for="epr-url">{'Repository URL'|i18n( 'extension/exp_package_registry' )}</label>
<input class="epr-input" id="epr-url" type="url" name="RepositoryURL" value="{$url|wash}" required placeholder="https://github.com/vendor/package">
{if $is_admin}
<fieldset class="epr-fieldset"><legend>{'Visibility'|i18n( 'extension/exp_package_registry' )}</legend>
<label><input type="radio" name="Visibility" value="public" checked> {'Public'|i18n( 'extension/exp_package_registry' )}</label>
<label><input type="radio" name="Visibility" value="private"> {'Private: served only with a license key; the zips are built here from the private repository'|i18n( 'extension/exp_package_registry' )}</label>
</fieldset>
<label class="epr-label" for="epr-credential">{'Credential of a private repository (name of a [Credential_<name>] block)'|i18n( 'extension/exp_package_registry' )|wash}</label>
<input class="epr-input" id="epr-credential" type="text" name="Credential" pattern="[A-Za-z0-9_.\-]*">
{/if}
<button class="epr-btn epr-btn-primary" type="submit" name="SubmitButton" value="1">{'Submit'|i18n( 'extension/exp_package_registry' )}</button>
</form>
</div>
