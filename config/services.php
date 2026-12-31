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

use Blockberg\Core\Media\MediaLimits;
use Blockberg\Core\Media\MediaStorageInterface;
use Blockberg\Core\Media\MediaValidator;
use Blockberg\Core\Floe\FloeList;
use Blockberg\Core\Registry\BlockRegistry;
use Blockberg\Symfony\ContentRenderer;
use Blockberg\Symfony\Controller\MediaController;
use Blockberg\Symfony\Form\BlockbergType;
use Blockberg\Symfony\Storage\SymfonyMediaStorage;
use Blockberg\Symfony\Twig\BlockbergExtension;
use Blockberg\Symfony\Twig\EditorAssetsRuntime;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

// Imported by BlockbergBundle::loadExtension(); the blockberg.* parameters come from the bundle configuration.

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    // Floes: every service implementing FloeInterface (BlockbergBundle adds the tag)
    $services->set('blockberg.floes', FloeList::class)
        ->args([tagged_iterator('blockberg.floe')]);

    // Form: BlockbergType, its theme and the editor assets
    $services->set('blockberg.form.type', BlockbergType::class)
        ->args([
            param('blockberg.media.max_upload_size'),
            param('blockberg.media.allowed_mime_types'),
            param('blockberg.editor'),
            service('router')->nullOnInvalid(),
            service('security.csrf.token_manager')->nullOnInvalid(),
            service('request_stack')->nullOnInvalid(),
            service('blockberg.floes'),
        ])
        ->tag('form.type');

    $services->set('blockberg.twig.extension', BlockbergExtension::class)
        ->tag('twig.extension');

    $services->set('blockberg.twig.editor_assets_runtime', EditorAssetsRuntime::class)
        ->args([
            service('assets.packages')->nullOnInvalid(),
            param('blockberg.rtl'),
            service('request_stack')->nullOnInvalid(),
        ])
        ->tag('twig.runtime')
        ->tag('kernel.reset', ['method' => 'reset']);

    // Media: upload controller, validator and storage. Apps replace the storage by aliasing
    // MediaStorageInterface to their own service.
    $services->set('blockberg.media.limits', MediaLimits::class)
        ->args([
            param('blockberg.media.allowed_mime_types'),
            param('blockberg.media.max_upload_size'),
            param('blockberg.media.max_width'),
            param('blockberg.media.max_height'),
        ]);

    $services->set('blockberg.media.validator', MediaValidator::class)
        ->args([service('blockberg.media.limits')]);
    $services->alias(MediaValidator::class, 'blockberg.media.validator');

    $services->set('blockberg.media.storage', SymfonyMediaStorage::class)
        ->args([param('blockberg.media.directory'), param('blockberg.media.url_prefix')]);
    $services->alias(MediaStorageInterface::class, 'blockberg.media.storage');

    $services->set(MediaController::class)
        ->public()
        ->args([
            service(MediaValidator::class),
            service(MediaStorageInterface::class),
            param('blockberg.media.access'),
            service('security.csrf.token_manager')->nullOnInvalid(),
            service('security.authorization_checker')->nullOnInvalid(),
            service('logger')->nullOnInvalid(),
        ])
        ->tag('controller.service_arguments')
        ->tag('monolog.logger', ['channel' => 'blockberg']);

    // Rendering: blockberg_render filter; BlockbergBundle sets the sanitizer from the configuration
    $services->set('blockberg.content_renderer', ContentRenderer::class)
        ->args([
            null,
            inline_service(BlockRegistry::class)->factory([service('blockberg.floes'), 'registry']),
        ])
        ->tag('twig.runtime');
};
