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

namespace Blockberg\Symfony;

use Blockberg\Core\Floe\FloeInterface;
use Blockberg\Core\Media\MediaLimits;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * Wires Blockberg into Symfony: the BlockbergType form field and its theme, the media upload controller and
 * storage, and the blockberg_render Twig filter. The upload route is imported by the app:
 * `blockberg: { resource: '@BlockbergBundle/config/routes.php' }`.
 */
final class BlockbergBundle extends AbstractBundle
{
    protected string $extensionAlias = 'blockberg';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->arrayNode('media')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('directory')
                            ->info('Local directory uploads are written to, below the public directory.')
                            ->defaultValue('%kernel.project_dir%/public/uploads/blockberg')
                            ->cannotBeEmpty()
                        ->end()
                        ->scalarNode('url_prefix')
                            ->info('Public URL of that directory.')
                            ->defaultValue('/uploads/blockberg')
                            ->cannotBeEmpty()
                        ->end()
                        ->scalarNode('access')
                            ->info('Security attribute required to upload; null lets everyone upload.')
                            ->defaultValue('IS_AUTHENTICATED')
                        ->end()
                        ->integerNode('max_upload_size')->min(1)->defaultValue(MediaLimits::DEFAULT_MAX_SIZE)->end()
                        ->arrayNode('allowed_mime_types')
                            ->scalarPrototype()->end()
                            ->requiresAtLeastOneElement()
                            ->defaultValue(MediaLimits::DEFAULT_MIME_TYPES)
                        ->end()
                        ->scalarNode('max_width')
                            ->info('In pixels; null means no limit.')
                            ->defaultValue(MediaLimits::DEFAULT_MAX_DIMENSION)
                            ->validate()
                                ->ifTrue(self::isNotDimension(...))
                                ->thenInvalid('Expected a positive integer or null, got %s.')
                            ->end()
                        ->end()
                        ->scalarNode('max_height')
                            ->info('In pixels; null means no limit.')
                            ->defaultValue(MediaLimits::DEFAULT_MAX_DIMENSION)
                            ->validate()
                                ->ifTrue(self::isNotDimension(...))
                                ->thenInvalid('Expected a positive integer or null, got %s.')
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->scalarNode('sanitizer')
                    ->info('Service id of a Blockberg\Core\Renderer\SanitizerInterface applied when content is rendered.')
                    ->defaultNull()
                ->end()
                ->scalarNode('rtl')
                    ->info('Right-to-left editor stylesheet: null follows the request locale (ar, he, fa, ur ...), true or false force it.')
                    ->defaultNull()
                    ->validate()
                        ->ifTrue(static fn (mixed $value): bool => $value !== null && !is_bool($value))
                        ->thenInvalid('Expected true, false or null, got %s.')
                    ->end()
                ->end()
                ->variableNode('editor')
                    ->info('Default options for Blockberg.init() in every BlockbergType field.')
                    ->defaultValue([])
                    ->validate()
                        ->ifTrue(static fn (mixed $value): bool => !is_array($value))
                        ->thenInvalid('blockberg.editor must be a map of Blockberg.init() options, got %s.')
                    ->end()
                ->end()
            ->end();
    }

    /**
     * @param array{
     *     media: array{directory: string, url_prefix: string, access: ?string, max_upload_size: int,
     *         allowed_mime_types: list<string>, max_width: ?int, max_height: ?int},
     *     sanitizer: ?string,
     *     editor: array<string, mixed>,
     * } $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->registerForAutoconfiguration(FloeInterface::class)->addTag('blockberg.floe');
        $container->import('../config/services.php');

        $container->parameters()
            ->set('blockberg.media.directory', $config['media']['directory'])
            ->set('blockberg.media.url_prefix', $config['media']['url_prefix'])
            ->set('blockberg.media.access', $config['media']['access'])
            ->set('blockberg.media.max_upload_size', $config['media']['max_upload_size'])
            ->set('blockberg.media.allowed_mime_types', array_values($config['media']['allowed_mime_types']))
            ->set('blockberg.media.max_width', $config['media']['max_width'])
            ->set('blockberg.media.max_height', $config['media']['max_height'])
            ->set('blockberg.editor', $config['editor'])
            ->set('blockberg.rtl', $config['rtl']);

        if ($config['sanitizer'] !== null) {
            $container->services()->get('blockberg.content_renderer')->arg(0, service($config['sanitizer']));
        }
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('twig')) {
            $builder->prependExtensionConfig('twig', [
                'form_themes' => ['@Blockberg/form/blockberg_theme.html.twig'],
            ]);
        }
    }

    private static function isNotDimension(mixed $value): bool
    {
        return $value !== null && (!is_int($value) || $value < 1);
    }
}
