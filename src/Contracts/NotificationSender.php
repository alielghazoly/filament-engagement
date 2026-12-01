<?php

namespace Uniparticle\FilamentEngagement\Contracts;

use Filament\Forms\Components\Component;

/** Connects the Audiences page to your application's own notification system. */
interface NotificationSender
{
    /** @return array<int, Component> the form the admin fills in */
    public function fields(string $audience, string $itemId): array;

    /**
     * @param array<int, int|string> $userIds
     * @param array<string, mixed> $data  the submitted form
     * @return string what happened, shown to the admin
     */
    public function send(array $userIds, array $data, string $audience, string $itemId): string;
}
