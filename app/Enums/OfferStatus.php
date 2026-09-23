<?php

namespace App\Enums;

enum OfferStatus: string
{
    use ValuesTrait;

    case Draft = 'draft';
    case Moderation = 'moderation';
    case Published = 'published';
    case Paused = 'paused';
    case Closed = 'closed';
    case Expired = 'expired';
    case Rejected = 'rejected';

    /**
     * Переходы, доступные работодателю: action => [из каких статусов, в какой статус].
     *
     * @return array<string, array{from: list<self>, to: self}>
     */
    public static function employerTransitions(): array
    {
        return [
            'submit' => ['from' => [self::Draft, self::Rejected], 'to' => self::Moderation],
            'pause'  => ['from' => [self::Published], 'to' => self::Paused],
            'resume' => ['from' => [self::Paused], 'to' => self::Published],
            'close'  => ['from' => [self::Published, self::Paused, self::Moderation], 'to' => self::Closed],
        ];
    }
}
