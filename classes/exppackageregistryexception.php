<?php
/**
 * File containing the expPackageRegistryException class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 */

/**
 * An error whose message may be shown to the person who caused it (a submitter, a Composer client): it never
 * carries a path of the data directory, a credential or a command line.
 */
class expPackageRegistryException extends RuntimeException
{
    /** @var int the HTTP status for the Composer and API endpoints */
    public $status = 400;

    public function __construct( $message, $status = 400 )
    {
        parent::__construct( $message );
        $this->status = (int) $status;
    }
}
