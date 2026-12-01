<?php

namespace Uniparticle\FilamentEngagement\Contracts;

use Illuminate\Database\Query\Builder;

/**
 * What your application knows about where its users live. The reports use it to filter and group
 * by community and unit. Queries must run on the same database connection as the analytics tables.
 */
interface UserDirectory
{
    /** @return array<int, array{id: int, name: string}> */
    public function communities(): array;

    /**
     * Selects the user_id of every user with a unit matching all the given filters (empty = any).
     *
     * @param array<int, int> $communityIds
     * @param array<int, int> $unitIds
     */
    public function usersIn(array $communityIds, array $unitIds): Builder;

    /** Selects distinct rows of user_id, community_id and community (its name). */
    public function communityMemberships(): Builder;

    /**
     * @param array<int, int> $userIds
     * @return array<int, array{name: ?string, units: array<int, array<string, mixed>>}>  keyed by user id
     */
    public function profiles(array $userIds): array;
}
