<?php

namespace App\Enums;

enum ExerciseStatus: string
{
    case Draft = 'draft';
    case Open = 'open';
    case ProvisionalClose = 'provisional_close';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Brouillon',
            self::Open => 'Ouvert',
            self::ProvisionalClose => 'Clôture provisoire',
            self::Closed => 'Clôturé',
        };
    }
}
