<?php

declare(strict_types=1);

namespace Stijnhau\MessagingBundle\Service;

use Stijnhau\MessagingBundle\Exception\MessagingException;

/**
 * The checks every subject and body has to pass, for messages sent through
 * Mailbox - and for any the app writes itself (system messages), so both
 * refuse the same input the same way.
 */
final class ContentPolicy
{
    public function __construct(
        private readonly RichTextSanitizer $sanitizer,
        private readonly int $subjectMaxLength,
        private readonly int $bodyMaxLength,
        private readonly bool $subjectRequired,
    ) {
    }

    public function getSubjectMaxLength(): int
    {
        return $this->subjectMaxLength;
    }

    public function getBodyMaxLength(): int
    {
        return $this->bodyMaxLength;
    }

    /** @throws MessagingException */
    public function subject(string $subject): string
    {
        $subject = trim($subject);
        if ($this->subjectRequired && '' === $subject) {
            throw MessagingException::emptyFields();
        }
        if (mb_strlen($subject) > $this->subjectMaxLength) {
            throw MessagingException::subjectTooLong();
        }

        return $subject;
    }

    /**
     * Sanitized; refused when nothing visible is left or it's too long.
     *
     * @throws MessagingException
     */
    public function body(string $body): string
    {
        $sanitized = $this->sanitizer->sanitize(trim($body));
        if (RichTextSanitizer::isBlank($sanitized)) {
            throw MessagingException::emptyFields();
        }
        if (mb_strlen($sanitized) > $this->bodyMaxLength) {
            throw MessagingException::bodyTooLong();
        }

        return $sanitized;
    }
}
