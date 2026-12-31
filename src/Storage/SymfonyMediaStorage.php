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

namespace Blockberg\Symfony\Storage;

use Blockberg\Core\Exception\MediaStorageException;
use Blockberg\Core\Media\MediaItem;
use Blockberg\Core\Media\MediaStorageInterface;
use Blockberg\Core\Media\ValidatedMedia;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Stores editor uploads in a local public directory, at `{directory}/{year}/{month}/{content hash}.{extension}`,
 * served at `{url prefix}/{year}/{month}/…`. The same file uploaded twice in a month lands on the same path.
 *
 * @internal wired by BlockbergBundle; apps replace MediaStorageInterface instead
 */
final class SymfonyMediaStorage implements MediaStorageInterface
{
    public function __construct(
        private readonly string $directory,
        private readonly string $urlPrefix,
        private readonly Filesystem $filesystem = new Filesystem(),
    ) {
    }

    public function store(ValidatedMedia $media): MediaItem
    {
        $hash = @hash_file('sha256', $media->path);
        if ($hash === false) {
            throw new MediaStorageException('The uploaded file could not be read for storage.');
        }

        $path = date('Y') . '/' . date('m') . '/' . substr($hash, 0, 32) . '.' . $media->extension();

        try {
            $this->filesystem->copy($media->path, rtrim($this->directory, '/\\') . '/' . $path, true);
        } catch (IOException $e) {
            throw new MediaStorageException('The media directory failed to store the file.', 0, $e);
        }

        return new MediaItem(
            id: $path,
            url: rtrim($this->urlPrefix, '/') . '/' . $path,
            mime: $media->mime,
            width: $media->width,
            height: $media->height,
        );
    }
}
