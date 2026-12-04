<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The AI provider could not answer; the message is safe to show to the admin.
 */
class AiException extends RuntimeException {}
