<?php

declare(strict_types=1);

namespace CodeOn\Framework\Admin;

use CodeOn\Framework\Plugin\Manifest;

/**
 * Enqueues codeon-admin.css/.js, but only on pages owned by a registered
 * CodeOn manifest. Plugins extend with their own assets via the action
 * named by {@see enqueueAction()} (`codeon/admin/enqueue` in the shared
 * framework), which fires only when the framework's predicate has
 * already gated the request.
 *
 * The CSS and JS files live inside the framework package (vendored under
 * `vendor/codeon/framework/assets/`); this class resolves the URL relative
 * to the package directory regardless of where the host plugin vendors it.
 */
final class Assets
{
    /**
     * This class's namespace in the shared (unrenamed) framework. The
     * concatenation keeps a WordPress.org build's namespace rename from
     * touching this string. See {@see enqueueAction()}.
     */
    private const SHARED_NAMESPACE = 'CodeOn' . '\\Framework\\Admin';

    /**
     * Name of the action fired on every CodeOn admin page, with
     * `($hookSuffix, Manifest $manifest)`. Hook it through this method,
     * not a string: a renamed WordPress.org copy of the framework fires
     * its own name, so a listener only ever receives Manifests of its
     * own framework copy (another copy's Manifest is a different class
     * and would fail the listener's type).
     */
    public static function enqueueAction(): string
    {
        // Always the shared name in this repo; the other branch only happens after the build renames the namespace.
        return __NAMESPACE__ === self::SHARED_NAMESPACE
            ? 'codeon/admin/enqueue'
            // @phpstan-ignore-next-line
            : 'codeon/admin/enqueue/' . strtolower(str_replace('\\', '-', __NAMESPACE__));
    }

    public function __construct(private readonly Manifest $manifest)
    {
    }

    public function register(): void
    {
        add_action('admin_enqueue_scripts', [$this, 'enqueue']);
    }

    public function enqueue(string $hookSuffix): void
    {
        if (!$this->isCodeonPage($hookSuffix)) {
            return;
        }

        $base = $this->packageUrl();
        $version = $this->manifest->version !== '' ? $this->manifest->version : null;

        wp_enqueue_style(
            'codeon-framework-admin',
            $base . 'assets/css/codeon-admin.css',
            [],
            $version
        );
        wp_enqueue_script(
            'codeon-framework-admin',
            $base . 'assets/js/codeon-admin.js',
            [],
            $version,
            true
        );
        wp_localize_script(
            'codeon-framework-admin',
            'CodeOnFramework',
            [
                'pluginSlug' => $this->manifest->slug,
                'i18n'       => [
                    'confirmDestructive' => __('This action cannot be undone. Continue?', 'codeon-framework'),
                    'copied'             => __('Copied to clipboard.', 'codeon-framework'),
                ],
            ]
        );

        do_action(self::enqueueAction(), $hookSuffix, $this->manifest);
    }

    public function isCodeonPage(string $hookSuffix): bool
    {
        if ($hookSuffix === '') {
            return false;
        }
        return in_array($hookSuffix, $this->manifest->hookSuffixes(), true);
    }

    private function packageUrl(): string
    {
        // plugin_dir_url() of a file in the package root is the package's
        // URL wherever the host plugin lives (plugins/, mu-plugins/, a
        // custom WP_PLUGIN_DIR). The filter lets an unusual install
        // override it.
        $url = plugin_dir_url(dirname(__DIR__, 2) . '/composer.json');
        return trailingslashit((string) apply_filters('codeon/admin/assets_url', $url));
    }
}
