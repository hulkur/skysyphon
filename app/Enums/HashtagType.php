<?php

declare(strict_types=1);

namespace App\Enums;

enum HashtagType: string
{
    case Follow = 'follow';
    case Block = 'block';

    public function label(): string
    {
        return match ($this) {
            self::Follow => 'Followed',
            self::Block => 'Blocked',
        };
    }
}
