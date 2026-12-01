<?php

namespace Uniparticle\FilamentEngagement\Contracts;

use Filament\Forms\Components\Component;
use Illuminate\Database\Query\Builder;

/**
 * One kind of condition a segment can use, such as "paid for water" or "tapped a banner".
 * Register classes under "segments.rules" in the config.
 */
interface SegmentRule
{
    public function label(): string;

    /** @return array<string, array<int, mixed>|string>  Laravel validation rules for the settings */
    public function validation(): array;

    /** @return array<int, Component>  admin form fields for the same settings */
    public function fields(): array;

    /**
     * Selects a "user_id" column listing the matching users. It must run on the users' database.
     *
     * @param array<string, mixed> $settings  already validated
     */
    public function users(array $settings): Builder;
}
