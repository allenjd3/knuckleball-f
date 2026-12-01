<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A sign-in that can't continue, with a message safe to show the member.
 */
class SocialSignInException extends RuntimeException {}
