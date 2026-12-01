<?php

namespace Uniparticle\FilamentEngagement\Filament\Pages;

use Filament\Pages\Page;
use Uniparticle\FilamentEngagement\EngagementPlugin;

abstract class EngagementPage extends Page
{
    public static function canAccess(): bool
    {
        return EngagementPlugin::get()->isAuthorized();
    }

    public static function getNavigationGroup(): ?string
    {
        return EngagementPlugin::get()->getNavigationGroup();
    }
}
