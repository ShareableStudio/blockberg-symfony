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

namespace Blockberg\Symfony\Form;

use Blockberg\Core\Floe\FloeList;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * The block editor as a form field: `$builder->add('content', BlockbergType::class, ['editor_options' => […]])`.
 * A textarea holding the serialized blocks, turned into the editor by Blockberg.init(). Init options are the
 * type's defaults (upload URL, CSRF header, locale, upload limits), then the bundle's `editor` config, then
 * the field's `editor_options` (later wins).
 */
final class BlockbergType extends AbstractType
{
    public const CSRF_TOKEN_ID = 'blockberg_media';
    public const CSRF_HEADER = 'X-CSRF-Token';

    /**
     * @param list<string>         $allowedMimeTypes
     * @param array<string, mixed> $editorDefaults
     */
    public function __construct(
        private readonly int $maxUploadSize,
        private readonly array $allowedMimeTypes,
        private readonly array $editorDefaults = [],
        private readonly ?UrlGeneratorInterface $urlGenerator = null,
        private readonly ?CsrfTokenManagerInterface $csrfTokenManager = null,
        private readonly ?RequestStack $requestStack = null,
        private readonly FloeList $floes = new FloeList(),
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefault('editor_options', []);
        // The submitted markup is stored exactly as the editor serialized it (no trimming).
        $resolver->setDefault('trim', false);
        $resolver->setAllowedTypes('editor_options', 'array');
    }

    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        $initOptions = array_merge($this->defaults(), $this->editorDefaults, $options['editor_options']);
        $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES
            | JSON_THROW_ON_ERROR;

        // Encoded here so the theme can print it inside <script> without a Twig escaper for that context. The id is
        // encoded in the theme instead: form_widget(field, {id: …}) changes it at render time.
        $view->vars['blockberg_options_json'] = json_encode((object) $initOptions, $flags);
    }

    public function getParent(): string
    {
        return TextareaType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'blockberg';
    }

    /**
     * @return array<string, mixed>
     */
    private function defaults(): array
    {
        $defaults = [];

        $uploadUrl = $this->uploadUrl();
        if ($uploadUrl !== null) {
            $defaults['uploadUrl'] = $uploadUrl;
        }
        if ($this->csrfTokenManager !== null) {
            $defaults['csrf'] = [
                'header' => self::CSRF_HEADER,
                'token' => $this->csrfTokenManager->getToken(self::CSRF_TOKEN_ID)->getValue(),
            ];
        }
        $request = $this->requestStack?->getCurrentRequest();
        if ($request !== null) {
            $defaults['locale'] = $request->getLocale();
        }
        $defaults['maxUploadSize'] = $this->maxUploadSize;
        $defaults['allowedMimeTypes'] = $this->allowedMimeTypes;
        $floes = $this->floes->editorScripts();
        if ($floes !== []) {
            $defaults['floes'] = $floes;
        }

        return $defaults;
    }

    /**
     * The upload route exists only when the app imported the bundle's routes.
     */
    private function uploadUrl(): ?string
    {
        if ($this->urlGenerator === null) {
            return null;
        }

        try {
            return $this->urlGenerator->generate('blockberg_media');
        } catch (RoutingException) {
            return null;
        }
    }
}
