<?php

namespace Uniparticle\FilamentEngagement\Contracts;

use Filament\Forms\Components\Component;
use Illuminate\Database\Query\Builder;

/** Connects campaigns to your application's own push notifications. */
interface PushChannel
{
    /** @return array<int, Component>  the message form an admin fills in */
    public function fields(): array;

    /** @return array<string, array<int, mixed>|string>  Laravel validation rules for a message */
    public function validation(): array;

    /**
     * Why users cannot be pushed, whatever their preferences: reason => query selecting the "user_id"
     * of the users that reason excludes. Reasons are applied in order.
     *
     * @param Builder $users  selects the "user_id" of the users being considered
     * @return array<string, Builder>
     */
    public function exclusions(Builder $users): array;

    /**
     * Creates the notification for delivery.
     *
     * @param array<int, int> $userIds
     * @param array<string, mixed> $message  already validated
     * @return string the notification's id
     */
    public function send(array $userIds, array $message, string $campaign): string;

    /**
     * @param array<int, string> $notificationIds
     * @return array<string, array{title: ?string, scheduled_at: ?string, in_app: int, in_app_read: int}>  keyed by id
     */
    public function notifications(array $notificationIds): array;
}
