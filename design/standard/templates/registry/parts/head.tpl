{* The head of the public registry pages: the name, the search form (POST, redirected to view parameters) and the
   links. Input: $query (optional). Styled by stylesheets/exp-package-registry.css (.epr-*). *}
<header class="epr-head">
<a class="epr-brand" href={'/registry/list'|ezurl}>{ezini( 'Registry', 'Name', 'exppackageregistry.ini' )|wash}</a>
<form class="epr-search" method="post" action={'/registry/list'|ezurl} role="search">
<label class="epr-sr-only" for="epr-q">{'Search packages'|i18n( 'extension/exp_package_registry' )}</label>
<input class="epr-input" id="epr-q" type="search" name="RegistryQuery" value="{if is_set( $query )}{$query|wash}{/if}" placeholder="{'Search packages'|i18n( 'extension/exp_package_registry' )|wash}">
<button class="epr-btn epr-btn-primary" type="submit" name="RegistrySearch" value="1">{'Search'|i18n( 'extension/exp_package_registry' )}</button>
</form>
<nav class="epr-nav" aria-label="{'Registry'|i18n( 'extension/exp_package_registry' )|wash}">
<a href={'/registry/list'|ezurl}>{'Browse'|i18n( 'extension/exp_package_registry' )}</a>
<a href={'/registry/stats'|ezurl}>{'Statistics'|i18n( 'extension/exp_package_registry' )}</a>
<a href={'/registry/submit'|ezurl}>{'Submit'|i18n( 'extension/exp_package_registry' )}</a>
<a href={'/registry/seller'|ezurl}>{'Your packages'|i18n( 'extension/exp_package_registry' )}</a>
</nav>
</header>
