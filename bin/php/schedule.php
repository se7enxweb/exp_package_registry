#!/usr/bin/env php
<?php
/**
 * ./console ext:exp_package_registry:schedule — Queue the crawls that are due (run by the systemd timer)
 * The code is in classes/exppackageregistrycommand.php; run with --help for the options.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 * @description Queue the crawls that are due (run by the systemd timer)
 */

$root = dirname( __DIR__, 4 );
// an extension linked into the installation from elsewhere (extension/<name> is a symbolic link): __DIR__ is the
// link's target, so the installation is the folder the command runs in
if ( !is_file( $root . '/autoload.php' ) && is_file( getcwd() . '/autoload.php' ) )
    $root = getcwd();
chdir( $root );
require_once $root . '/autoload.php';
expPackageRegistryCommand::main( 'schedule' );
