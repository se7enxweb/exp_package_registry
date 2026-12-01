<?php
/**
 * registry/list/(q)/<words>/(type)/<type>/(vendor)/<vendor>/(offset)/<n>: search and browse. The search form POSTs
 * and is redirected to the view parameters, so every result page has its own address.
 */

$http = eZHTTPTool::instance();
if ( $http->hasPostVariable( 'RegistrySearch' ) )
{
    $words = trim( preg_replace( '{[/()]+}', ' ', (string) $http->postVariable( 'RegistryQuery', '' ) ) );
    return $Params['Module']->redirectTo( '/registry/list' . ( $words !== '' ? '/(q)/' . rawurlencode( $words ) : '' ) );
}
$query = $Params['Query'] !== false ? rawurldecode( (string) $Params['Query'] ) : '';
$type = $Params['Type'] !== false ? (string) $Params['Type'] : '';
$vendor = $Params['Vendor'] !== false ? strtolower( (string) $Params['Vendor'] ) : '';
$offset = max( 0, (int) $Params['Offset'] );
$limit = 20;
list( $packages, $total ) = expPackageRegistryPackage::search( $query, $offset, $limit, false, $type, $vendor );

$tpl = eZTemplate::factory();
$tpl->setVariable( 'packages', $packages );
$tpl->setVariable( 'total', $total );
$tpl->setVariable( 'query', $query );
$tpl->setVariable( 'type', $type );
$tpl->setVariable( 'vendor', $vendor );
$tpl->setVariable( 'offset', $offset );
$tpl->setVariable( 'limit', $limit );
$tpl->setVariable( 'registry_name', expPackageRegistry::name() );
$tpl->setVariable( 'repository_url', expPackageRegistry::composerUrl() );
$tpl->setVariable( 'can_submit', expPackageRegistry::can( 'submit' ) );
$tpl->setVariable( 'totals', expPackageRegistryDownloads::summary( 0 ) );
$tpl->setVariable( 'package_count', expPackageRegistryPackage::countList( array( 'visibility' => 'public', 'state' => 'ok' ) ) );
$base = $query !== '' ? '/registry/list/(q)/' . rawurlencode( $query ) : '/registry/list';
if ( $type !== '' )
    $base .= '/(type)/' . rawurlencode( $type );
if ( $vendor !== '' )
    $base .= '/(vendor)/' . rawurlencode( $vendor );
$tpl->setVariable( 'page_base', $base );

$Result = array();
$Result['content'] = $tpl->fetch( 'design:registry/list.tpl' );
$Result['path'] = array( array( 'url' => 'registry/list', 'text' => expPackageRegistry::name() ) );
if ( $query !== '' )
    $Result['path'][] = array( 'url' => false, 'text' => ezpI18n::tr( 'extension/exp_package_registry', 'Search' ) . ': ' . $query );
