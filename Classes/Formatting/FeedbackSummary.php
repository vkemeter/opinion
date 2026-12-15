<?php

declare(strict_types=1);

namespace Vkemeter\Opinion\Formatting;

use Vkemeter\Opinion\Domain\Submission;

/**
 * One line naming category, severity and the start of the message, e.g. "[Bug/high] The teaser image is cropped".
 */
final class FeedbackSummary
{
    private const int MESSAGE_LENGTH = 60;

    /**
     * @param string $categoryLabel label of the category in the language of the output
     */
    public static function of(Submission $submission, string $categoryLabel): string
    {
        $message = trim((string)preg_replace('/\s+/u', ' ', $submission->message));
        if (mb_strlen($message) > self::MESSAGE_LENGTH) {
            $message = rtrim(mb_substr($message, 0, self::MESSAGE_LENGTH)) . '…';
        }

        return sprintf('[%s/%s] %s', $categoryLabel, $submission->severity->value, $message);
    }
}
