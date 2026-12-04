<?php

declare(strict_types=1);

namespace UncannyPageBuilder\Kernel\Providers\WordPress\Admin;

use UncannyPageBuilder\Api\PermissionChecker;
use UncannyPageBuilder\Application\Access\GetPageBuilderAllowedCapabilities;
use UncannyPageBuilder\Application\Access\PageBuilderAvailabilityInterface;
use UncannyPageBuilder\Application\Canvas\AdoptPageUseCase;
use UncannyPageBuilder\Application\Canvas\ReturnPageToWordPressUseCase;
use UncannyPageBuilder\Application\Concurrency\PageSourceMutation;
use UncannyPageBuilder\Application\ContentType\SupportsPostTypeUseCase;
use UncannyPageBuilder\Application\Controls\ControlStateService;
use UncannyPageBuilder\Application\Editor\EditorStateService;
use UncannyPageBuilder\Application\Editor\SelectEditorPageSource;
use UncannyPageBuilder\Application\PageJavaScriptRuntimeService;
use UncannyPageBuilder\Application\Observability\FailureReporterInterface;
use UncannyPageBuilder\Application\Publishing\PageLiveStateReaderInterface;
use UncannyPageBuilder\Application\Rendering\PublishedPageReaderInterface;
use UncannyPageBuilder\Application\Publishing\WorkingCanvasRefreshQueueInterface;
use UncannyPageBuilder\Application\Publishing\WorkingCanvasRefresherInterface;
use UncannyPageBuilder\Application\Settings\ToolSettingsAccess;
use UncannyPageBuilder\Domain\Binding\BindingRegistry;
use UncannyPageBuilder\Infrastructure\WordPress\BlockEditorButton;
use UncannyPageBuilder\Infrastructure\WordPress\DiagnosticLog;
use UncannyPageBuilder\Infrastructure\WordPress\PageEditorMetaBoxes;
use UncannyPageBuilder\Infrastructure\WordPress\PageOwnershipActions;
use UncannyPageBuilder\Infrastructure\WordPress\NativePageSave;
use UncannyPageBuilder\Infrastructure\WordPress\OwnedPageRestField;
use UncannyPageBuilder\Infrastructure\WordPress\OwnedPageRestWriteGuard;
use UncannyPageBuilder\Infrastructure\WordPress\RestPostSlugValidation;
use UncannyPageBuilder\Infrastructure\WordPress\WordPressPostId;
use UncannyPageBuilder\Infrastructure\WordPress\WordPressCallbackBoundary;
use UncannyPageBuilder\Infrastructure\WordPress\WpOriginalPageContentStore;
use UncannyPageBuilder\Kernel\Contracts\ServiceProviderInterface;
use UncannyPageBuilder\Kernel\Container;
use UncannyPageBuilder\Infrastructure\Persistence\DatabaseSectionRepository;
use UncannyPageBuilder\Application\ShellModeService;
use UncannyPageBuilder\Domain\Exception\ParkedDraftNotLoadedException;
use UncannyPageBuilder\Domain\Publishing\DraftResumePolicy;
use UncannyPageBuilder\Domain\Publishing\PageStateRepositoryInterface;
use UncannyPageBuilder\Domain\Shell\ShellMode;

final class EditorEnvironmentProvider implements ServiceProviderInterface
{
    private const SHELL_MODE_NONCE_KEY = PageEditorMetaBoxes::SHELL_MODE_NONCE_KEY;
    private const SHELL_MODE_NONCE_ACTION = PageEditorMetaBoxes::SHELL_MODE_NONCE_ACTION;

    /** @var array<int, true> */
    private static array $nativeTrashLifecyclePages = [];

    public function register(Container $container): void
    {
        $container->factory(NativePageSave::class, static function (Container $c): NativePageSave {
            return new NativePageSave(
                $c->typed(PageSourceMutation::class),
                $c->typed(PageStateRepositoryInterface::class),
                $c->typed(SelectEditorPageSource::class),
            );
        });

        $container->factory(BlockEditorButton::class, static function (Container $c): BlockEditorButton {
            return new BlockEditorButton(
                $c->typed(DatabaseSectionRepository::class),
                $c->typed(GetPageBuilderAllowedCapabilities::class),
                $c->typed(AdoptPageUseCase::class),
                $c->typed(PageBuilderAvailabilityInterface::class),
                $c->typed(SupportsPostTypeUseCase::class),
            );
        });

        $container->factory(PageEditorMetaBoxes::class, static function (Container $c): PageEditorMetaBoxes {
            return new PageEditorMetaBoxes(
                $c->typed(DatabaseSectionRepository::class),
                $c->typed(ShellModeService::class),
                $c->typed(EditorStateService::class),
                $c->typed(ControlStateService::class),
                $c->typed(PageLiveStateReaderInterface::class),
                $c->typed(PublishedPageReaderInterface::class),
                $c->typed(PermissionChecker::class),
                $c->typed(BindingRegistry::class),
                $c->typed(PageJavaScriptRuntimeService::class),
                $c->typed(ToolSettingsAccess::class),
                $c->typed(SupportsPostTypeUseCase::class),
                $c->typed(SelectEditorPageSource::class),
            );
        });

        $container->factory(PageOwnershipActions::class, static function (Container $c): PageOwnershipActions {
            return new PageOwnershipActions(
                $c->typed(GetPageBuilderAllowedCapabilities::class),
                $c->typed(ReturnPageToWordPressUseCase::class),
            );
        });
    }

    /**
     * Keep an ordinary WordPress save from replacing the public fields of a
     * page Page Builder manages.
     *
     * Both guards read ownership from post meta and need no Page Builder table.
     * They run on every request, also while another request installs the Page
     * Builder tables and Page Builder does not start in this one
     * (Plugin::boot()). Without them, a REST client or another plugin could
     * save content to a managed page in those seconds.
     */
    public static function registerOwnedPageWriteGuards(
        DatabaseSectionRepository $sectionRepo,
        SupportsPostTypeUseCase $supportsPostType,
    ): void {
        add_filter('wp_insert_post_data', static function ($data = null, $postarr = null) use ($sectionRepo, $supportsPostType): array {
            $data = is_array($data) ? $data : [];
            $postarr = is_array($postarr) ? $postarr : [];

            // This filter cannot return an error. A check that fails must stop
            // the request: returning the data would save an unvalidated write.
            return (array) WordPressCallbackBoundary::valueOrDie(
                'owned_page.public_fields',
                static fn (): array => self::protectOwnedPublicFields($data, $postarr, $sectionRepo, $supportsPostType),
            );
        }, 10, 2);

        /*
         * A REST client reads the silent restore above as a saved change, so
         * refuse that request before WordPress writes. Post types register on
         * init, which runs before rest_api_init.
         */
        $ownedPageRestWriteGuard = new OwnedPageRestWriteGuard($sectionRepo, $supportsPostType);
        $callbacks = new WordPressCallbackBoundary();
        add_action('rest_api_init', $callbacks->action('owned_page_rest_guard.register', static function () use ($ownedPageRestWriteGuard, $supportsPostType): void {
            foreach (get_post_types(['show_in_rest' => true]) as $postType) {
                if (!$supportsPostType->isEnabledByAdministrator($postType)) {
                    continue;
                }
                // The guard contains its own failure and refuses the request.
                // The filter boundary would pass an unvalidated write on.
                add_filter('rest_pre_insert_' . $postType, static function ($preparedPost = null) use ($ownedPageRestWriteGuard) {
                    return $ownedPageRestWriteGuard->refuseManagedFieldChanges($preparedPost);
                });
            }
        }));
    }

    public function boot(Container $container): void
    {
        $sectionRepo      = $container->typed(DatabaseSectionRepository::class);
        $shellModeService = $container->typed(ShellModeService::class);
        $pageEditorMetaBoxes = $container->typed(PageEditorMetaBoxes::class);
        $workingCanvas = $container->typed(WorkingCanvasRefresherInterface::class);
        $workingCanvasRefreshQueue = $container->has(WorkingCanvasRefreshQueueInterface::class)
            ? $container->typed(WorkingCanvasRefreshQueueInterface::class)
            : null;
        $allowedCapabilities = $container->typed(GetPageBuilderAllowedCapabilities::class);
        $supportsPostType = $container->typed(SupportsPostTypeUseCase::class);
        $blockEditorButton = $container->typed(BlockEditorButton::class);
        $pageOwnershipActions = $container->typed(PageOwnershipActions::class);
        $ownedPageRestField = new OwnedPageRestField(new OwnedPageRestWriteGuard($sectionRepo, $supportsPostType));
        $pageSource = $container->has(PageSourceMutation::class)
            ? $container->typed(PageSourceMutation::class)
            : null;
        $pageStates = $container->has(PageStateRepositoryInterface::class)
            ? $container->typed(PageStateRepositoryInterface::class)
            : null;
        $pageSources = $container->has(SelectEditorPageSource::class)
            ? $container->typed(SelectEditorPageSource::class)
            : null;
        $nativePageSave = $container->has(NativePageSave::class)
            ? $container->typed(NativePageSave::class)
            : null;
        $failureReporter = $container->has(FailureReporterInterface::class)
            ? $container->typed(FailureReporterInterface::class)
            : null;
        $callbacks = new WordPressCallbackBoundary();

        add_action('enqueue_block_editor_assets', $callbacks->action('block_editor.enqueue', [$blockEditorButton, 'enqueue']));
        add_action('admin_post_' . BlockEditorButton::ACTION, [$blockEditorButton, 'open']);
        add_action('admin_post_' . PageOwnershipActions::ACTION, [$pageOwnershipActions, 'switchNow']);
        add_action('edit_form_after_title', [$blockEditorButton, 'renderClassicEditorButton']);
        add_filter('redirect_post_location', $callbacks->filter('block_editor.redirect', [$blockEditorButton, 'redirectClassicEditorSave']), 10, 2);
        add_filter('redirect_post_location', $callbacks->filter('page_ownership.redirect', [$pageOwnershipActions, 'redirectAfterSave']), 20, 2);

        add_action('load-post.php', static function () use ($sectionRepo, $allowedCapabilities, $supportsPostType): void {
            // WordPress applies its nonce and delete_post checks after this hook.
            if (self::isNativeTrashLifecycleRequest()) {
                return;
            }

            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read-only access check; WordPress verifies the nonce after this hook and this code makes no change.
            $postedId = isset($_POST['post_ID']) ? sanitize_text_field(wp_unslash($_POST['post_ID'])) : null;
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only access check; WordPress verifies the nonce after this hook and this code makes no change.
            $queriedId = isset($_GET['post']) ? sanitize_text_field(wp_unslash($_GET['post'])) : null;
            $postId = WordPressPostId::fromMixed($postedId) ?? WordPressPostId::fromMixed($queriedId);
            if ($postId === null) {
                return;
            }

            try {
                $postType = get_post_type($postId);
                if (!is_string($postType)) {
                    return;
                }

                $canAccess = self::canAccessOwnedPageEditor(
                    $postId,
                    $postType,
                    $sectionRepo,
                    $allowedCapabilities,
                    $supportsPostType,
                );
                if ($canAccess) {
                    return;
                }
            } catch (\Throwable $failure) {
                try {
                    DiagnosticLog::write(sprintf(
                        '[Uncanny Page Builder] Owned page editor access check failed (%s).',
                        $failure::class,
                    ));
                } catch (\Throwable) {
                    // Authorization still fails closed when reporting fails.
                }
            }

            wp_die(
                esc_html_x(
                    'This page is managed by Uncanny Page Builder. Ask a site administrator with Page Builder access to edit it.',
                    'Page Builder',
                    'uncanny-automator',
                ),
                esc_html_x('You need a higher level of permission.', 'Page Builder', 'uncanny-automator'),
                ['response' => 403],
            );
        });

        // The edit-screen gate above is the primary access control. The write
        // guards preserve public fields as defense in depth for stale tabs and
        // other writers.
        self::registerOwnedPageWriteGuards($sectionRepo, $supportsPostType);

        /*
         * State the boundary on REST reads so a client can route before it
         * writes. Post types register on init, which runs before rest_api_init.
         */
        add_action('rest_api_init', $callbacks->action('owned_page_rest_field.register', static function () use ($ownedPageRestField, $supportsPostType): void {
            foreach (get_post_types(['show_in_rest' => true]) as $postType) {
                (new RestPostSlugValidation())->register($postType);
                if (!$supportsPostType->isEnabledByAdministrator($postType)) {
                    continue;
                }
                $ownedPageRestField->register($postType);
            }
        }));

        /*
         * Trash and restore call wp_update_post(), which also fires the normal
         * save_post hook. Track that native WordPress lifecycle window so
         * a visibility-only action never rebuilds the working Page Builder
         * canvas or enters its publication transaction.
         */
        add_action('wp_trash_post', static function ($postId = null): void {
            $postId = WordPressPostId::fromMixed($postId);
            if ($postId === null) {
                return;
            }
            self::$nativeTrashLifecyclePages[$postId] = true;
        }, 1);
        add_action('untrash_post', static function ($postId = null): void {
            $postId = WordPressPostId::fromMixed($postId);
            if ($postId === null) {
                return;
            }
            self::$nativeTrashLifecyclePages[$postId] = true;
        }, 1);
        add_action('trashed_post', static function ($postId = null): void {
            $postId = WordPressPostId::fromMixed($postId);
            if ($postId === null) {
                return;
            }
            unset(self::$nativeTrashLifecyclePages[$postId]);
        }, PHP_INT_MAX);
        add_action('untrashed_post', static function ($postId = null): void {
            $postId = WordPressPostId::fromMixed($postId);
            if ($postId === null) {
                return;
            }
            unset(self::$nativeTrashLifecyclePages[$postId]);
        }, PHP_INT_MAX);

        add_filter('use_block_editor_for_post', $callbacks->filter('block_editor.eligibility', static function ($useBlockEditor = null, $post = null) use ($sectionRepo, $supportsPostType): bool {
            if (
                $post instanceof \WP_Post
                && $supportsPostType->isEnabledByAdministrator($post->post_type)
                && $sectionRepo->isOwnedPage($post->ID)
            ) {
                return false;
            }
            return (bool) $useBlockEditor;
        }), 10, 2);

        // Third-party admin pages can dispatch this hook without a post object.
        add_action('add_meta_boxes', $callbacks->action('page_metaboxes.register', static function ($postType = null, $post = null) use ($pageEditorMetaBoxes, $sectionRepo, $supportsPostType): void {
            if (
                is_string($postType)
                && $post instanceof \WP_Post
                && $supportsPostType->isEnabledByAdministrator($postType)
                && (
                    $supportsPostType->isSupported($postType)
                    || $sectionRepo->isOwnedPage($post->ID)
                )
            ) {
                $pageEditorMetaBoxes->register($post);
            }
        }), 10, 2);

        /*
         * WordPress fires generic add_meta_boxes before the post-type-specific
         * hook. Schedule pruning on that later hook so boxes registered through
         * either lane are present before the allowlist is enforced.
         */
        add_action('add_meta_boxes', $callbacks->action('page_metaboxes.prune_schedule', static function ($postType = null, $post = null) use ($sectionRepo, $supportsPostType): void {
            if (!is_string($postType) || !$post instanceof \WP_Post) {
                return;
            }

            static $scheduledPostTypes = [];
            if (isset($scheduledPostTypes[$postType])) {
                return;
            }
            $scheduledPostTypes[$postType] = true;

            add_action('add_meta_boxes_' . $postType, static function ($dynamicPost = null) use ($postType, $sectionRepo, $supportsPostType): void {
                try {
                    if (
                        !$dynamicPost instanceof \WP_Post
                        || !$supportsPostType->isEnabledByAdministrator($postType)
                        || !$sectionRepo->isOwnedPage($dynamicPost->ID)
                    ) {
                        return;
                    }

                    self::pruneOwnedPostMetaBoxes($postType);
                    self::pruneForeignEditFormCallbacks();
                } catch (\Throwable $failure) {
                    DiagnosticLog::write('[Uncanny Page Builder] Page metabox pruning failed (' . $failure::class . ')');
                }
            }, PHP_INT_MAX);
        }), PHP_INT_MAX, 2);

        add_action('admin_enqueue_scripts', $callbacks->action('page_editor.assets', static function ($hook = null) use ($sectionRepo, $supportsPostType): void {
            if (!is_string($hook) || ($hook !== 'post.php' && $hook !== 'post-new.php')) {
                return;
            }
            $post = get_post();
            if (
                !$post
                || !$supportsPostType->isSupported($post->post_type)
                || !$sectionRepo->isOwnedPage($post->ID)
            ) {
                return;
            }
            wp_enqueue_script('thickbox');
            wp_enqueue_style('thickbox');
            wp_enqueue_script(
                'upb-admin-codemirror',
                UNCANNY_PB_URL . 'assets/js/admin-code-editor.js',
                [],
                (string) filemtime(UNCANNY_PB_PATH . 'assets/js/admin-code-editor.js'),
                true,
            );
        }));

        add_action('edit_form_after_title', [$pageEditorMetaBoxes, 'renderActionsRow']);
        if ($nativePageSave instanceof NativePageSave) {
            add_action('admin_notices', [$nativePageSave, 'renderNotice']);
        }

        add_action('save_post', $callbacks->action('native_page.save', static function (
            $postId = null,
            $post = null
        ) use (
            $sectionRepo,
            $shellModeService,
            $workingCanvas,
            $workingCanvasRefreshQueue,
            $allowedCapabilities,
            $supportsPostType,
            $pageSource,
            $pageStates,
            $pageSources,
            $nativePageSave,
            $failureReporter,
        ): void {
            $postId = WordPressPostId::fromMixed($postId);
            if ($postId === null || !$post instanceof \WP_Post) {
                return;
            }

            self::handleSave(
                $postId,
                $post,
                $sectionRepo,
                $shellModeService,
                $allowedCapabilities,
                $workingCanvas,
                $supportsPostType,
                $pageSource,
                $pageStates,
                $pageSources,
                $nativePageSave,
                $workingCanvasRefreshQueue,
                $failureReporter,
            );
        }), 100, 2);
    }

    /**
     * Edit-form output hooks third parties commonly use to inject their own
     * editor buttons and banners into the post screen.
     *
     * @var string[]
     */
    private const EDIT_FORM_OUTPUT_HOOKS = [
        'edit_form_top',
        'edit_form_before_permalink',
        'edit_form_after_title',
        'edit_form_after_editor',
    ];

    /**
     * Keep only Page Builder's owned-post metabox surface.
     */
    private static function pruneOwnedPostMetaBoxes(string $postType): void
    {
        remove_post_type_support($postType, 'editor');

        global $wp_meta_boxes;
        $allowed = [
            'submitdiv',
            'upb_page_access',
            'upb_page_sections',
            'upb_page_layout',
            'upb_website_status',
            'upb_page_text_styles',
            'upb_page_colors',
            'upb_global_part_selector',
        ];
        if (!isset($wp_meta_boxes[$postType]) || !is_array($wp_meta_boxes[$postType])) {
            return;
        }

        foreach ($wp_meta_boxes[$postType] as $context => $priorities) {
            if (!is_array($priorities)) {
                continue;
            }
            foreach ($priorities as $boxes) {
                if (!is_array($boxes)) {
                    continue;
                }
                foreach (array_keys($boxes) as $boxId) {
                    if (!in_array($boxId, $allowed, true)) {
                        remove_meta_box($boxId, $postType, $context);
                    }
                }
            }
        }
    }

    /**
     * Remove every edit-form output callback that is not Page Builder's own
     * actions row, so foreign plugins cannot render into owned pages.
     */
    private static function pruneForeignEditFormCallbacks(): void
    {
        global $wp_filter;

        foreach (self::EDIT_FORM_OUTPUT_HOOKS as $hookName) {
            $hook = $wp_filter[$hookName] ?? null;
            if (!is_object($hook) || !isset($hook->callbacks) || !is_array($hook->callbacks)) {
                continue;
            }

            foreach ($hook->callbacks as $priority => $callbacks) {
                if (!is_array($callbacks)) {
                    continue;
                }

                foreach ($callbacks as $callback) {
                    $function = is_array($callback) ? ($callback['function'] ?? null) : null;
                    if ($function === null) {
                        continue;
                    }

                    if (is_array($function) && ($function[0] ?? null) instanceof PageEditorMetaBoxes) {
                        continue;
                    }

                    remove_filter($hookName, $function, $priority);
                }
            }
        }
    }

    private static function handleSave(
        int $postId,
        \WP_Post $post,
        DatabaseSectionRepository $sectionRepo,
        ShellModeService $shellModeService,
        GetPageBuilderAllowedCapabilities $allowedCapabilities,
        ?WorkingCanvasRefresherInterface $workingCanvas = null,
        ?SupportsPostTypeUseCase $supportsPostType = null,
        ?PageSourceMutation $pageSource = null,
        ?PageStateRepositoryInterface $pageStates = null,
        ?SelectEditorPageSource $pageSources = null,
        ?NativePageSave $nativePageSave = null,
        ?WorkingCanvasRefreshQueueInterface $workingCanvasRefreshQueue = null,
        ?FailureReporterInterface $failureReporter = null,
    ): void {
        $supportsPostType ??= new SupportsPostTypeUseCase();

        if (WpOriginalPageContentStore::isWriting()) {
            return;
        }
        if (isset(self::$nativeTrashLifecyclePages[$postId])) {
            unset(self::$nativeTrashLifecyclePages[$postId]);
            return;
        }
        if (
            !$supportsPostType->isSupported($post->post_type)
            || !$sectionRepo->isOwnedPage($postId)
        ) {
            return;
        }
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (wp_is_post_revision($postId)) {
            return;
        }
        if (!$allowedCapabilities->currentUserHasAllowedCapability()) {
            return;
        }

        try {
            $hasShellNonce = self::hasValidPostedNonce(self::SHELL_MODE_NONCE_KEY, self::SHELL_MODE_NONCE_ACTION);
            $isSwitchingToWordPress = self::hasPostedValue(PageOwnershipActions::SWITCH_FIELD, '1')
                && self::hasValidPostedNonce(PageOwnershipActions::NONCE_FIELD, PageOwnershipActions::NONCE_ACTION);
            if ($hasShellNonce) {
                // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The nonce is verified by hasValidPostedNonce() above.
                $modeValue = sanitize_text_field(wp_unslash((string) ($_POST['uncanny_page_builder_shell_mode'] ?? '')));
                $mode = ShellMode::tryFrom($modeValue);

                if ($mode !== null) {
                    $saveShellMode = fn() => $shellModeService->setForPage($postId, $mode);
                    $currentMode = $shellModeService->resolveForPage($postId);
                    if ($currentMode->mode === $mode && $currentMode->isExplicit) {
                        // The native Update form submitted the already-persisted
                        // explicit mode; do not create a new draft generation.
                    } elseif ($nativePageSave instanceof NativePageSave) {
                        $expectedGeneration = $nativePageSave->postedGeneration();
                        if ($expectedGeneration === null) {
                            $nativePageSave->reject(
                                $postId,
                                _x('Page layout was not saved because the page draft identity is missing.', 'Page Builder', 'uncanny-automator'),
                            );
                        } else {
                            $nativePageSave->stage($postId, $expectedGeneration, $saveShellMode);
                        }
                    } elseif (
                        $pageSource instanceof PageSourceMutation
                        && $pageStates instanceof PageStateRepositoryInterface
                    ) {
                        try {
                            $pageSource->runAsHumanSave(
                                $postId,
                                $saveShellMode,
                                function () use ($pageStates, $postId): void {
                                    $pageStates->saveDraftResumePolicy(
                                        $postId,
                                        DraftResumePolicy::Parked,
                                    );
                                },
                                static function () use ($pageSources, $postId): void {
                                    if (
                                        $pageSources instanceof SelectEditorPageSource
                                        && $pageSources->forPage($postId)->loadedSource() !== 'working'
                                    ) {
                                        throw new ParkedDraftNotLoadedException();
                                    }
                                },
                            );
                        } catch (ParkedDraftNotLoadedException) {
                            // The corresponding metabox is read-only while a newer
                            // parked draft is hidden. A stale browser form cannot
                            // write through that source boundary.
                        }
                    } else {
                        $saveShellMode();
                    }
                } elseif ($nativePageSave instanceof NativePageSave) {
                    $nativePageSave->reject(
                        $postId,
                        _x('Page Builder settings were not saved because the page layout choice was invalid.', 'Page Builder', 'uncanny-automator'),
                    );
                }
            }

            if ($nativePageSave instanceof NativePageSave && !$nativePageSave->commit($postId)) {
                return;
            }

            // The ownership transition restores post_content after this normal
            // WordPress save. Do not replace legacy or saved WordPress content
            // with a fresh Page Builder artifact immediately before restoration.
            if ($isSwitchingToWordPress) {
                return;
            }

            // Run after page-owned metaboxes save so the working canvas sees the
            // newest shell, design override, and header/footer selection. This
            // refresh never creates or selects public output.
            if ($workingCanvas instanceof WorkingCanvasRefresherInterface) {
                self::refreshWorkingCanvas($postId, $workingCanvas, $workingCanvasRefreshQueue, $failureReporter);
            }
        } catch (\Throwable $failure) {
            // WordPress completed its own save before this observer ran. A
            // Page Builder failure must not turn that save into a fatal
            // response for the shared save_post request.
            DiagnosticLog::write('[Uncanny Page Builder] Native page save observer failed (' . $failure::class . ')');
            self::rejectNativeSaveAfterObserverFailure($postId, $nativePageSave);
        }
    }

    private static function rejectNativeSaveAfterObserverFailure(
        int $postId,
        ?NativePageSave $nativePageSave,
    ): void {
        if (!$nativePageSave instanceof NativePageSave) {
            return;
        }

        $message = 'Page Builder settings were not saved because an unexpected error occurred. Reload the page and try again.';
        try {
            $message = _x(
                'Page Builder settings were not saved because an unexpected error occurred. Reload the page and try again.',
                'Page Builder',
                'uncanny-automator',
            );
        } catch (\Throwable) {
            // Keep the fixed fallback message for the save notice.
        }

        try {
            $nativePageSave->reject($postId, $message);
            $nativePageSave->commit($postId);
        } catch (\Throwable $noticeFailure) {
            DiagnosticLog::write('[Uncanny Page Builder] Native page save failure notice failed (' . $noticeFailure::class . ')');
        }
    }

    private static function refreshWorkingCanvas(
        int $postId,
        WorkingCanvasRefresherInterface $workingCanvas,
        ?WorkingCanvasRefreshQueueInterface $workingCanvasRefreshQueue,
        ?FailureReporterInterface $failureReporter,
    ): void {
        try {
            $workingCanvas->refresh($postId);
        } catch (\Throwable $failure) {
            // WordPress has already saved the page. The working canvas is
            // derived state, so record the failure and queue a safe retry
            // instead of making the shared save_post request fatal.
            self::reportWorkingCanvasFailure($postId, 'native_save.working_canvas.refresh', $failure, $failureReporter);

            if (!$workingCanvasRefreshQueue instanceof WorkingCanvasRefreshQueueInterface) {
                return;
            }

            try {
                $workingCanvasRefreshQueue->enqueuePages([$postId]);
            } catch (\Throwable $queueFailure) {
                self::reportWorkingCanvasFailure($postId, 'native_save.working_canvas.enqueue', $queueFailure, $failureReporter);
            }
        }
    }

    private static function reportWorkingCanvasFailure(
        int $postId,
        string $step,
        \Throwable $failure,
        ?FailureReporterInterface $failureReporter,
    ): void {
        try {
            if ($failureReporter instanceof FailureReporterInterface) {
                $failureReporter->report('native page save', $postId, $step, $failure);
                return;
            }
        } catch (\Throwable) {
            // A reporting failure cannot escape the shared save_post request.
        }

        DiagnosticLog::write(sprintf(
            '[Uncanny Page Builder] Native save for page %d completed, but %s failed (%s).',
            $postId,
            $step,
            $failure::class,
        ));
    }

    /**
     * Keep WordPress-managed pages on their normal role-based edit path.
     */
    private static function canAccessOwnedPageEditor(
        int $postId,
        string $postType,
        DatabaseSectionRepository $sectionRepo,
        GetPageBuilderAllowedCapabilities $allowedCapabilities,
        ?SupportsPostTypeUseCase $supportsPostType = null,
    ): bool {
        $supportsPostType ??= new SupportsPostTypeUseCase();
        if (
            !$supportsPostType->isEnabledByAdministrator($postType)
            || !$sectionRepo->isOwnedPage($postId)
        ) {
            return true;
        }

        return $allowedCapabilities->currentUserHasAllowedCapability();
    }

    private static function isNativeTrashLifecycleRequest(): bool
    {
        if (sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'] ?? '')) !== 'GET') {
            return false;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only lifecycle detection; WordPress verifies the nonce for trash and untrash and this code makes no change.
        $action = isset($_GET['action']) && is_string($_GET['action']) ? sanitize_text_field(wp_unslash($_GET['action'])) : '';

        return in_array($action, ['trash', 'untrash'], true);
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $postarr
     * @return array<string, mixed>
     */
    private static function protectOwnedPublicFields(
        array $data,
        array $postarr,
        DatabaseSectionRepository $sectionRepo,
        ?SupportsPostTypeUseCase $supportsPostType = null,
    ): array {
        // The REST guard refuses what this guard restores, so both use one gate.
        $postId = (int) ($postarr['ID'] ?? 0);
        $guard = new OwnedPageRestWriteGuard($sectionRepo, $supportsPostType ?? new SupportsPostTypeUseCase());
        if (!$guard->isProtected($postId, (string) ($data['post_type'] ?? ''))) {
            return $data;
        }

        // Ordinary WordPress saves may edit working settings, but they cannot
        // move Page Builder-owned public content or identity fields.
        // wp_insert_post() unslashes this array after the filter. A raw value
        // would lose its backslashes, and the signed fallback body would no
        // longer match its publication.
        foreach (['post_content', 'post_title', 'post_name'] as $publicField) {
            $stored = get_post_field($publicField, $postId, 'raw');
            if (is_string($stored)) {
                $data[$publicField] = wp_slash($stored);
            }
        }

        /*
         * WordPress owns trash and restore bookkeeping. Let transitions to or
         * from trash pass through this filter; freezing them leaves comments
         * and trash metadata changed while the page itself remains live.
         * All other status changes stay on Page Builder's explicit lifecycle
         * controls and are restored to their persisted value here.
         */
        $storedStatus = get_post_field('post_status', $postId, 'raw');
        $requestedStatus = (string) ($data['post_status'] ?? '');
        $isTrashLifecycle = is_string($storedStatus)
            && $storedStatus !== $requestedStatus
            && ($storedStatus === 'trash' || $requestedStatus === 'trash');
        if (is_string($storedStatus) && !$isTrashLifecycle) {
            $data['post_status'] = $storedStatus;
        }

        return $data;
    }

    private static function hasValidPostedNonce(string $key, string $action): bool
    {
        if (!isset($_POST[$key])) {
            return false;
        }

        $verified = wp_verify_nonce(sanitize_text_field(wp_unslash($_POST[$key])), $action);

        return false !== $verified;
    }

    private static function hasPostedValue(string $key, string $expected): bool
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Compared with a fixed value; the caller verifies the nonce before acting on it.
        $value = sanitize_text_field(wp_unslash($_POST[$key] ?? ''));

        return $value === $expected;
    }
}
