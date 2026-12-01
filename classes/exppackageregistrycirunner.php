<?php
/**
 * File containing the expPackageRegistryCiRunner interface.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 */

/**
 * A CI runner of the registry: it runs the checks of one release and reports them. [Scan] Runner picks the class
 * ([Scan] Runners[<id>]=<class>):
 *
 *   local    expPackageRegistryLocalCiRunner: the checks run in the worker that handles the job, in a work
 *            directory below the data directory (php -l on each PHP version, composer audit, the encoded-code and
 *            license/docs checks, the kernel's design rules and code standards, phpcs and phpstan when installed)
 *   cluster  expPackageRegistryClusterCiRunner: hands the release to the cluster's runners (tmpfs, the matrix of
 *            Exponential, PHP and database versions); in this wave a stub that records the request as pending
 *
 * submit() starts the run; a runner that answers later calls expPackageRegistryScanner::complete() with the results
 * (or POSTs them to the registry once the cluster runners exist). A result has this shape:
 *
 *   array( 'checks' => array( array( 'id' => 'php-lint', 'label' => ..., 'status' => passed|failed|skipped|error,
 *                                    'blocking' => bool, 'message' => one line, 'details' => list of lines ) ),
 *          'matrix' => array( array( 'exponential' => '6.0.15', 'php' => '8.5', 'database' => 'sqlite', 'status' => ... ) ) )
 */
interface expPackageRegistryCiRunner
{
    /** @return string the runner's id (stored with the scan) */
    public function id();

    /**
     * Starts the checks of a version whose dist zip (or mirror) is available.
     * @param string $workDir an empty directory with the release unpacked (the local runner) or '' (remote runners)
     * @return array|null the result when the runner finished at once, null when it answers later (state pending)
     */
    public function submit( expPackageRegistryScan $scan, expPackageRegistryPackage $package, expPackageRegistryVersion $version, $workDir );
}
