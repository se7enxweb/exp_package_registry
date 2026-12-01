{* A state as a tag: ok, new, failed, disabled (packages); passed, failed, error, pending, running, queued (checks).
   Input: $state *}
{switch match=$state}
{case in=array( 'ok', 'passed' )}<span class="a4-tag is-ok">{$state|wash}</span>{/case}
{case in=array( 'failed', 'error' )}<span class="a4-tag is-bad">{$state|wash}</span>{/case}
{case in=array( 'new', 'pending', 'running', 'queued' )}<span class="a4-tag is-info">{$state|wash}</span>{/case}
{case}<span class="a4-tag">{if $state}{$state|wash}{else}–{/if}</span>{/case}
{/switch}
