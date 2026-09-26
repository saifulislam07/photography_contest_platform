<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A social login that must be refused; the message is safe to show the user.
 */
class SocialLoginException extends RuntimeException
{
    //
}
