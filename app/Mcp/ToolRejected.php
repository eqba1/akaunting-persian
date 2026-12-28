<?php

namespace App\Mcp;

use RuntimeException;

/**
 * A tool call refused for a reason the caller can act on (bad input, missing record, no permission).
 * The message goes back to the AI client; the reason is what the request log records.
 */
class ToolRejected extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message, public readonly array $details = [])
    {
        parent::__construct($message);
    }

    public static function validation(array $errors): static
    {
        $lines = [];

        foreach ($errors as $field => $messages) {
            foreach ((array) $messages as $message) {
                $lines[] = $field . ': ' . $message;
            }
        }

        return new static('validation', "The arguments are not valid:\n" . implode("\n", $lines), ['errors' => $errors]);
    }

    public static function notFound(string $what, $id): static
    {
        return new static('not_found', sprintf('No %s found with %s. Use a search tool to find the right id.', $what, is_scalar($id) ? '"' . $id . '"' : 'those details'));
    }

    public static function forbidden(string $message): static
    {
        return new static('forbidden', $message);
    }
}
