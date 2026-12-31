<?php

/**
 * This file is part of Blockberg.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

declare(strict_types=1);

namespace Blockberg\Symfony\Sanitizer;

use Blockberg\Core\Parser\Block;
use Blockberg\Core\Renderer\SanitizerInterface;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

/**
 * Cleans rendered content with Symfony HtmlSanitizer (symfony/html-sanitizer). Register it as a service with
 * the sanitizer you configured and name that service in `blockberg.sanitizer` (docs/output-safety.md).
 */
final class HtmlSanitizerSanitizer implements SanitizerInterface
{
    public function __construct(
        private readonly HtmlSanitizerInterface $sanitizer,
    ) {
    }

    public function sanitize(string $html, Block $block): string
    {
        return $this->sanitizer->sanitize($html);
    }
}
