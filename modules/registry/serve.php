<?php
/**
 * registry/serve/<path>: the Composer v2 metadata, the dists and the REST, Packagist and GraphQL APIs
 * (expPackageRegistryServer). The response is sent here and the request ends; no page is rendered.
 */

if ( !expPackageRegistrySchema::installed() )
{
    expPackageRegistryServer::send( expPackageRegistryServer::error( 'The registry is not set up on this site.', 404 ) );
}
$parts = isset( $Params['Parameters'] ) ? (array) $Params['Parameters'] : array();
expPackageRegistryServer::handle( implode( '/', array_map( 'strval', $parts ) ) );
