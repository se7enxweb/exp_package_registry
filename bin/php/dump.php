#!/usr/bin/env php
<?php
/**
 * ./console ext:exp_package_registry:dump — Rewrite the Composer metadata of every package
 * The code is in classes/exppackageregistrycommand.php; run with --help for the options.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 * @description Rewrite the Composer metadata of every package
 */

$root = dirname( __DIR__, 4 );
chdir( $root );
require_once $root . '/autoload.php';
expPackageRegistryCommand::main( 'dump' );
