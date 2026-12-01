{* Opening of every Setup > Package registry page: the title, the tabs and the message of the last action. The look
   comes from the shared components and design/admin/stylesheets/exp-package-registry-admin.css.
   Input: $view (admin, keys, scans), $title, $flash (optional). Closed by registry/parts/footer.tpl. *}
<div class="context-block a4-page a4-registry">

<div class="box-header"><div class="box-ml">
<h1 class="context-title">{$title|wash}</h1>
</div></div>

<div class="box-bc"><div class="box-ml"><div class="box-content">

<div class="a4-row is-between a4-registry-top">
<nav aria-label="{'Package registry'|i18n( 'extension/exp_package_registry' )|wash}">
<ul class="a4-tabs">
    <li><a href={'/registry/admin'|ezurl}{if eq( $view, 'admin' )} class="is-current" aria-current="page"{/if}>{'Packages'|i18n( 'extension/exp_package_registry' )}</a></li>
    <li><a href={'/registry/keys'|ezurl}{if eq( $view, 'keys' )} class="is-current" aria-current="page"{/if}>{'License keys'|i18n( 'extension/exp_package_registry' )}</a></li>
    <li><a href={'/registry/scans'|ezurl}{if eq( $view, 'scans' )} class="is-current" aria-current="page"{/if}>{'Checks'|i18n( 'extension/exp_package_registry' )}</a></li>
</ul>
</nav>
<div class="a4-actions"><a class="a4-btn" href={'/registry/submit'|ezurl}>{'Submit a package'|i18n( 'extension/exp_package_registry' )}</a></div>
</div>

{if and( is_set( $flash ), $flash )}
<p class="a4-notice is-{if eq( $flash.kind, 'ok' )}ok{else}bad{/if}" role="status">{$flash.message|wash}</p>
{/if}
