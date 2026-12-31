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

namespace Blockberg\Symfony\Twig;

use Blockberg\Symfony\ContentRenderer;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Twig functions and filters of the bundle. Their work is done by lazily loaded runtimes.
 *
 * @internal registered by BlockbergBundle
 */
final class BlockbergExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [
            // {{ post.content|blockberg_render }}: the saved block markup rendered for a page.
            new TwigFilter('blockberg_render', [ContentRenderer::class, 'render'], ['is_safe' => ['html']]),
        ];
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('blockberg_editor_assets', [EditorAssetsRuntime::class, 'assets'], ['is_safe' => ['html']]),
        ];
    }
}
