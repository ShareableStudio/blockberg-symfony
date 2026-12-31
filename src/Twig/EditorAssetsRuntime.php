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

use Blockberg\Core\Asset\TextDirection;
use Symfony\Component\Asset\Packages;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Extension\RuntimeExtensionInterface;

/**
 * Prints the editor's stylesheet and script tags once per request, however many BlockbergType fields a page
 * has. Reset between requests, so it is safe in long-running workers.
 *
 * @internal used by the form theme through blockberg_editor_assets()
 */
final class EditorAssetsRuntime implements RuntimeExtensionInterface, ResetInterface
{
    private const BASE_PATH = 'bundles/blockberg/';

    private bool $printed = false;

    public function __construct(
        private readonly ?Packages $packages = null,
        private readonly ?bool $rtl = null,
        private readonly ?RequestStack $requestStack = null,
    ) {
    }

    public function assets(): string
    {
        if ($this->printed) {
            return '';
        }
        $this->printed = true;

        return sprintf(
            '<link rel="stylesheet" href="%s">' . "\n" . '<script src="%s"></script>' . "\n",
            htmlspecialchars($this->url($this->isRightToLeft() ? 'blockberg-rtl.css' : 'blockberg.css'), ENT_QUOTES),
            htmlspecialchars($this->url('blockberg.min.js'), ENT_QUOTES),
        );
    }

    public function reset(): void
    {
        $this->printed = false;
    }

    private function isRightToLeft(): bool
    {
        return TextDirection::resolve($this->rtl, $this->requestStack?->getCurrentRequest()?->getLocale());
    }

    private function url(string $file): string
    {
        // Without symfony/asset the files are served from the web root, where assets:install puts them.
        return $this->packages?->getUrl(self::BASE_PATH . $file) ?? '/' . self::BASE_PATH . $file;
    }
}
