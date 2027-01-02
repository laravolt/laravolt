<?php

declare(strict_types=1);

namespace Laravolt\Epicentrum\Rules;

use Illuminate\Contracts\Validation\Rule;
use Laravolt\Epicentrum\Repositories\RepositoryInterface;

/**
 * Accepts the statuses offered by the account forms, and the status the account already has.
 */
class AvailableStatus implements Rule
{
    private $current;

    public function __construct($current = null)
    {
        $this->current = $current;
    }

    public function passes($attribute, $value)
    {
        if (! is_scalar($value)) {
            return false;
        }

        return in_array((string) $value, $this->statuses(), true)
            || ($this->current !== null && (string) $value === (string) $this->current);
    }

    public function message()
    {
        return __('laravolt::message.status_not_available', ['values' => implode(', ', $this->statuses())]);
    }

    private function statuses(): array
    {
        return array_map('strval', collect(app(RepositoryInterface::class)->availableStatus())->keys()->all());
    }
}
