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

namespace Blockberg\Symfony\Controller;

use Blockberg\Core\Exception\MediaStorageException;
use Blockberg\Core\Exception\MediaValidationException;
use Blockberg\Core\Media\MediaStorageInterface;
use Blockberg\Core\Media\MediaValidator;
use Blockberg\Core\Media\UploadedMedia;
use Blockberg\Symfony\Form\BlockbergType;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * The editor's upload endpoint (route `blockberg_media`): checks the CSRF header and the configured security
 * attribute, takes the file from the `file` field, validates it with core's MediaValidator and stores it.
 * Answers core's MediaItem JSON, or `{"error": "…"}` with 403 / 422 / 500.
 *
 * @internal wired by BlockbergBundle
 */
final class MediaController
{
    public function __construct(
        private readonly MediaValidator $validator,
        private readonly MediaStorageInterface $storage,
        private readonly ?string $access,
        private readonly ?CsrfTokenManagerInterface $csrfTokenManager = null,
        private readonly ?AuthorizationCheckerInterface $authorizationChecker = null,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        if (!$this->isGranted()) {
            return new JsonResponse(['error' => 'You are not allowed to upload files.'], 403);
        }
        if (!$this->passesCsrfCheck($request)) {
            return new JsonResponse(['error' => 'The upload was rejected: reload the page and try again.'], 403);
        }

        $file = $request->files->get('file');

        if ($file instanceof UploadedFile && in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            return new JsonResponse(['error' => sprintf(
                'The file %s is larger than the server accepts. Upload a smaller file.',
                $file->getClientOriginalName(),
            )], 422);
        }
        // Files over post_max_size arrive with no file at all.
        if (!$file instanceof UploadedFile || !$file->isValid()) {
            return new JsonResponse(['error' => 'No file was uploaded.'], 422);
        }

        $upload = new UploadedMedia(
            $file->getPathname(),
            $file->getClientOriginalName(),
            $file->getClientMimeType(),
            (int) $file->getSize(),
        );

        try {
            $item = $this->storage->store($this->validator->validate($upload));
        } catch (MediaValidationException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 422);
        } catch (MediaStorageException $e) {
            $this->logger?->error('Blockberg could not store an upload: {message}', [
                'message' => $e->getMessage(),
                'exception' => $e,
            ]);

            return new JsonResponse(['error' => 'The file could not be stored. Try again later, or ask the site administrator.'], 500);
        }

        return new JsonResponse($item->toArray());
    }

    private function isGranted(): bool
    {
        if ($this->access === null) {
            return true;
        }
        if ($this->authorizationChecker === null) {
            throw new \LogicException(sprintf(
                'blockberg.media.access is "%s" but SecurityBundle is not enabled: enable it, or set the option to null to allow every upload.',
                $this->access,
            ));
        }

        return $this->authorizationChecker->isGranted($this->access);
    }

    private function passesCsrfCheck(Request $request): bool
    {
        // Without a token manager the app has CSRF protection switched off: uploads are still accepted only from
        // pages of the same origin, so another site can't upload with the user's session cookie.
        if ($this->csrfTokenManager === null) {
            return $this->isSameOrigin($request);
        }

        $token = $request->headers->get(BlockbergType::CSRF_HEADER);

        return is_string($token)
            && $token !== ''
            && $this->csrfTokenManager->isTokenValid(new CsrfToken(BlockbergType::CSRF_TOKEN_ID, $token));
    }

    private function isSameOrigin(Request $request): bool
    {
        $source = $request->headers->get('Origin') ?? $request->headers->get('Referer');
        if (!is_string($source) || $source === '' || $source === 'null') {
            return false;
        }

        $parts = parse_url($source);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return false;
        }
        $port = $parts['port'] ?? ($parts['scheme'] === 'https' ? 443 : 80);

        return strtolower($parts['scheme']) === $request->getScheme()
            && strtolower($parts['host']) === strtolower($request->getHost())
            && $port === (int) $request->getPort();
    }
}
