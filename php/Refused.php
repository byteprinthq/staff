<?php

declare(strict_types=1);

namespace Staff;

use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/** Expected, so not for the log of the panel. The message is a sentence for people, "reason" the same for our pages. */
final class Refused extends RuntimeException implements ShouldntReport
{
    /** @param array<string, string|int> $names */
    public function __construct(private readonly string $reason, private readonly int $status = 403, private readonly array $names = [])
    {
        parent::__construct(Words::say("ui.why.$reason", $names));
    }

    public function render(): JsonResponse
    {
        return new JsonResponse([
            'reason' => $this->reason,
            'names' => (object) $this->names,
            'message' => $this->getMessage(),
            'errors' => [['code' => 'StaffRefused', 'status' => (string) $this->status, 'detail' => $this->getMessage()]],
        ], $this->status);
    }
}
