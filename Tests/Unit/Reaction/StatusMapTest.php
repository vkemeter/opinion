<?php

declare(strict_types=1);

namespace Vkemeter\Opinion\Tests\Unit\Reaction;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Vkemeter\Opinion\Reaction\SetFeedbackStatusReaction;

final class StatusMapTest extends UnitTestCase
{
    private const array STATUSES = ['new', 'in_progress', 'closed'];

    /**
     * Requirement: Status mapping per reaction (Mapped name)
     */
    #[Test]
    public function namesAreTrimmedAndLowerCased(): void
    {
        self::assertSame(
            ['done' => 'closed', 'in progress' => 'in_progress'],
            SetFeedbackStatusReaction::parseStatusMap(" Done = closed \r\nIn Progress=in_progress", self::STATUSES),
        );
    }

    /**
     * Requirement: Status mapping per reaction (lines without "=", without name or with an unknown target)
     */
    #[Test]
    public function invalidLinesAreIgnored(): void
    {
        self::assertSame(
            ['a=b' => 'new'],
            SetFeedbackStatusReaction::parseStatusMap("\nDone\n=closed\nDone=finished\na=b=new\n", self::STATUSES),
        );
    }

    #[Test]
    public function emptyMapIsEmpty(): void
    {
        self::assertSame([], SetFeedbackStatusReaction::parseStatusMap('', self::STATUSES));
    }
}
