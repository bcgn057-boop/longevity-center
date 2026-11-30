<?php

namespace App\Enums;

enum GoalStatus: string
{
    case Active = 'active';
    case Achieved = 'achieved';
    case Paused = 'paused';
    case Dropped = 'dropped';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('In progress'),
            self::Achieved => __('Achieved'),
            self::Paused => __('On hold'),
            self::Dropped => __('Dropped'),
        };
    }
}
