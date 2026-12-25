<?php

declare(strict_types=1);

namespace App\Services\Mailbox;

use RuntimeException;

/**
 * Claude gave no usable translation of a mailbox message (refused, cut off or empty).
 */
class TranslationFailed extends RuntimeException {}
