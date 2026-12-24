<?php

declare(strict_types=1);

namespace EugeneErg\DialogsTelegram\Tests\Support;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;

final class MovingClock implements ClockInterface
{
    private DateTimeImmutable $now;

    public function __construct()
    {
        $this->now = new DateTimeImmutable();
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function move(string $interval): void
    {
        $this->now = $this->now->modify($interval);
    }
}
