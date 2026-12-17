<?php

namespace App\Support;

final class AppSettingOption
{
    public function __construct(
        public readonly string $value,
        public readonly string $label,
    ) {
    }

    /**
     * Return the display label for this option.
     */
    public function label(): string
    {
        return $this->label;
    }
}
