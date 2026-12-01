{* A state as a badge (public pages). Input: $state *}
{switch match=$state}
{case in=array( 'ok', 'passed' )}<span class="epr-badge is-ok">{$state|wash}</span>{/case}
{case in=array( 'failed', 'error' )}<span class="epr-badge is-bad">{$state|wash}</span>{/case}
{case in=array( 'new', 'pending', 'running', 'queued' )}<span class="epr-badge is-info">{$state|wash}</span>{/case}
{case}<span class="epr-badge">{if $state}{$state|wash}{else}–{/if}</span>{/case}
{/switch}
