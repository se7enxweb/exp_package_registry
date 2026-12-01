<?php
/**
 * registry/stats: downloads of the whole registry (total, 30 days, today, per day) and the most downloaded packages.
 */

$tpl = eZTemplate::factory();
$tpl->setVariable( 'totals', expPackageRegistryDownloads::summary( 0 ) );
$tpl->setVariable( 'daily', expPackageRegistryDownloads::daily( 0, 30 ) );
$tpl->setVariable( 'top', expPackageRegistryPackage::fetchList( array( 'visibility' => 'public', 'state' => 'ok' ), 0, 10, array( 'downloads' => 'desc' ) ) );
$tpl->setVariable( 'package_count', expPackageRegistryPackage::countList( array( 'visibility' => 'public', 'state' => 'ok' ) ) );
$tpl->setVariable( 'registry_name', expPackageRegistry::name() );
$Result = array();
$Result['content'] = $tpl->fetch( 'design:registry/stats.tpl' );
$Result['path'] = array( array( 'url' => 'registry/list', 'text' => expPackageRegistry::name() ),
                         array( 'url' => false, 'text' => ezpI18n::tr( 'extension/exp_package_registry', 'Statistics' ) ) );
