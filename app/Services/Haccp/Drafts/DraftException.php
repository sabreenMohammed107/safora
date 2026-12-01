<?php

declare(strict_types=1);

namespace App\Services\Haccp\Drafts;

use RuntimeException;

/**
 * A draft operation that breaks a rule (an unknown code, a limit value with no source, a closed draft…). Its
 * message is plain English for the assistant, or a translated sentence for the draft page.
 */
final class DraftException extends RuntimeException {}
