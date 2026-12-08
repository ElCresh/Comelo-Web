<?php

namespace App\Domain\Admin;

use RuntimeException;

/**
 * Thrown when removing the administrator role would leave the instance without administrators.
 */
class LastAdmin extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('This instance would have no administrators.');
    }
}
