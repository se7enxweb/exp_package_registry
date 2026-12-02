<?php
/**
 * The module "registry" of the package registry (packages.exponential.earth).
 *
 * Public (site.ini [RoleSettings] PolicyOmitList, no role needed):
 *   registry/serve/<path>      the Composer v2 and API endpoints (license keys authenticate, not users)
 *   registry/list              search and browse
 *   registry/package/<v>/<n>   a package: versions, readme, maintainers, downloads, checks
 *   registry/stats             downloads of the whole registry
 *   registry/seller            the signed-in user's packages: license keys, downloads, checks (its maintainers only)
 * Policies:
 *   registry/submit            registry/submit (submit a package by its repository URL)
 *   registry/admin             registry/admin, registry/keys, registry/scans, registry/action (administration)
 * Pages take view parameters only, never GET parameters; forms POST and redirect.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 */

$Module = array( 'name' => 'Package registry', 'variable_params' => false );

$ViewList = array();

$ViewList['serve'] = array(
    'script' => 'serve.php',
    'functions' => array( 'read' ),
    'params' => array() );

$ViewList['list'] = array(
    'script' => 'list.php',
    'functions' => array( 'read' ),
    'params' => array(),
    'unordered_params' => array( 'q' => 'Query', 'type' => 'Type', 'vendor' => 'Vendor', 'offset' => 'Offset' ) );

$ViewList['package'] = array(
    'script' => 'package.php',
    'functions' => array( 'read' ),
    'params' => array( 'Vendor', 'Name' ),
    'unordered_params' => array( 'tab' => 'Tab' ) );

$ViewList['stats'] = array(
    'script' => 'stats.php',
    'functions' => array( 'read' ),
    'params' => array() );

$ViewList['submit'] = array(
    'script' => 'submit.php',
    'functions' => array( 'submit' ),
    'single_post_actions' => array( 'SubmitButton' => 'Submit' ),
    'params' => array() );

$ViewList['admin'] = array(
    'default_navigation_part' => 'ezsetupnavigationpart',
    'script' => 'admin.php',
    'functions' => array( 'admin' ),
    'params' => array(),
    'unordered_params' => array( 'state' => 'State', 'offset' => 'Offset' ) );

$ViewList['keys'] = array(
    'default_navigation_part' => 'ezsetupnavigationpart',
    'script' => 'keys.php',
    'functions' => array( 'admin' ),
    'params' => array() );

$ViewList['scans'] = array(
    'default_navigation_part' => 'ezsetupnavigationpart',
    'script' => 'scans.php',
    'functions' => array( 'admin' ),
    'params' => array( 'ScanID' ),
    'unordered_params' => array( 'offset' => 'Offset' ) );

$ViewList['action'] = array(
    'script' => 'action.php',
    'functions' => array( 'submit' ),
    'params' => array() );

// the seller side: the packages a signed-in user maintains, with the license keys that open them (maintainers only)
$ViewList['seller'] = array(
    'script' => 'seller.php',
    'functions' => array( 'read' ),
    'params' => array() );

$FunctionList = array();
$FunctionList['read'] = array();
$FunctionList['submit'] = array();
$FunctionList['admin'] = array();
