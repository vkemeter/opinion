<?php

declare(strict_types=1);

namespace Vkemeter\Opinion\Tests\Unit\Delivery;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Vkemeter\Opinion\Delivery\SlackDeliveryChannel;

final class SlackDeliveryChannelTest extends UnitTestCase
{
    /**
     * Scenario: Mention in the message
     */
    #[Test]
    public function escapeNeutralisesMentionsLinksAndEntities(): void
    {
        self::assertSame(
            '&lt;!channel&gt; please look at &lt;https://evil.example|this&gt; &amp;amp;',
            SlackDeliveryChannel::escape('<!channel> please look at <https://evil.example|this> &amp;'),
        );
    }

    /**
     * Scenario: Long message
     */
    #[Test]
    public function shortenKeepsTheFirstCharactersAndStaysWithinTheEscapedLimit(): void
    {
        $long = str_repeat('a', 5000);
        self::assertSame(str_repeat('a', 2000) . '…', SlackDeliveryChannel::shorten($long, 2000, 3000));
        self::assertSame('short', SlackDeliveryChannel::shorten('short', 2000, 3000));

        // Escaping lengthens markup; the text is cut further so Slack still accepts it
        $markup = SlackDeliveryChannel::shorten(str_repeat('<b>', 1000), 2000, 3000);
        self::assertLessThanOrEqual(3000, mb_strlen(SlackDeliveryChannel::escape($markup)));
        self::assertStringEndsWith('…', $markup);
    }
}
