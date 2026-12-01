<?php

namespace Uniparticle\FilamentEngagement\Contracts;

use Uniparticle\FilamentEngagement\Reports\BusinessQuery;

/**
 * Figures your application computes from its own records (payments, requests ...). Register classes
 * under "business" in the config; the reporting API handles access, validation and the response.
 */
interface BusinessReport
{
    /** One line for the list of reports. */
    public function description(): string;

    /** True when the figures identify people: the key then needs "users" access. */
    public function personal(): bool;

    /**
     * Parameters accepted besides from, to, community and unit:
     * name => list of allowed values, a regular expression, BusinessQuery::INTERVAL or BusinessQuery::LIMIT.
     *
     * @return array<string, array<int, string>|string>
     */
    public function parameters(): array;

    /** @return array<string, mixed> */
    public function build(BusinessQuery $query): array;
}
