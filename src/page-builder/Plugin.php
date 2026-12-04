<?php

declare(strict_types=1);

namespace UncannyPageBuilder;

use UncannyPageBuilder\Application\ContentType\SupportsPostTypeUseCase;
use UncannyPageBuilder\Infrastructure\Persistence\DatabaseSectionRepository;
use UncannyPageBuilder\Infrastructure\Persistence\SchemaInstallInProgressException;
use UncannyPageBuilder\Infrastructure\Rendering\CanvasRenderer;
use UncannyPageBuilder\Infrastructure\Rendering\PublishedCanvasRenderer;
use UncannyPageBuilder\Infrastructure\WordPress\WpCronWorkingCanvasRefreshRunner;
use UncannyPageBuilder\Kernel\ApplicationKernel;
use UncannyPageBuilder\Kernel\Providers\Api\AgentApiServiceProvider;
use UncannyPageBuilder\Kernel\Providers\Api\PresentationApiServiceProvider;
use UncannyPageBuilder\Kernel\Providers\Controls\ControlPlaneProvider;
use UncannyPageBuilder\Kernel\Providers\CoreServiceProvider;
use UncannyPageBuilder\Kernel\Providers\Integrations\Automator\McpAgentProvider;
use UncannyPageBuilder\Kernel\Providers\WordPress\Admin\AdminMenuProvider;
use UncannyPageBuilder\Kernel\Providers\WordPress\Admin\EditorEnvironmentProvider;
use UncannyPageBuilder\Kernel\Providers\WordPress\Admin\GlobalPartEditorProvider;
use UncannyPageBuilder\Kernel\Providers\WordPress\Admin\PageEditorEnhancementProvider;
use UncannyPageBuilder\Kernel\Providers\WordPress\Frontend\CanvasIntegrationProvider;
use UncannyPageBuilder\Kernel\Providers\WordPress\Frontend\ContentPipelineProvider;
use UncannyPageBuilder\Kernel\Providers\WordPress\System\SystemEnvironmentProvider;

final class Plugin
{
    private static ?ApplicationKernel $kernel = null;

    public static function boot(): void
    {
        if (self::$kernel !== null) {
            return;
        }

        if (!class_exists(\DOMDocument::class)) {
            return;
        }

        // The kernel is kept only once every provider has booted. A boot that
        // is refused part-way, for example while another request installs the
        // database tables, must leave nothing behind that looks like a running
        // Page Builder to the rest of the request.
        $kernel = new ApplicationKernel();
        try {
            $kernel->bootstrap([
                CoreServiceProvider::class,
                SystemEnvironmentProvider::class,
                ControlPlaneProvider::class,
                PresentationApiServiceProvider::class,
                AgentApiServiceProvider::class,
                ContentPipelineProvider::class,
                CanvasIntegrationProvider::class,
                McpAgentProvider::class,
                AdminMenuProvider::class,
                EditorEnvironmentProvider::class,
                GlobalPartEditorProvider::class,
                PageEditorEnhancementProvider::class,
            ]);
        } catch (SchemaInstallInProgressException $installing) {
            // Another request is installing the tables, so this request goes on
            // without Page Builder (SchemaManager::ensureSchema()). The first
            // provider stopped the boot, so no other hook is registered. Two
            // jobs need no Page Builder table and must not stop for those
            // seconds: the guards that keep a managed page's public fields, and
            // the working canvas refresh WordPress cron may run now.
            $container = $kernel->getContainer();
            EditorEnvironmentProvider::registerOwnedPageWriteGuards(
                $container->typed(DatabaseSectionRepository::class),
                $container->typed(SupportsPostTypeUseCase::class),
            );
            WpCronWorkingCanvasRefreshRunner::registerWhileTablesInstall();

            throw $installing;
        }
        self::$kernel = $kernel;
    }

    /**
     * Whether every provider booted in this request, so the renderers below are
     * available.
     */
    public static function isRunning(): bool
    {
        return self::$kernel !== null;
    }

    /**
     * Static accessor for the CanvasRenderer.
     * Used by templates/canvas.php for the thin delegation pattern.
     */
    public static function getCanvasRenderer(): CanvasRenderer
    {
        if (self::$kernel === null) {
            throw new \LogicException('Plugin::boot() must be called before accessing the canvas renderer.');
        }
        return self::$kernel->getContainer()->typed(CanvasRenderer::class);
    }

    /**
     * Exact-pointer native renderer used by the Phase 4 loader after cutover.
     */
    public static function getPublishedCanvasRenderer(): PublishedCanvasRenderer
    {
        if (self::$kernel === null) {
            throw new \LogicException('Plugin::boot() must be called before accessing the published canvas renderer.');
        }

        return self::$kernel->getContainer()->typed(PublishedCanvasRenderer::class);
    }
}
