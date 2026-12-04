<?php

declare(strict_types=1);

namespace CodeOn\Framework\Extensions;

/**
 * The Extensions tab's install controls: the "Install free" button,
 * the "Unlock" button and the license-key modal, all driven by
 * {@see InstallController} and `assets/js/codeon-extensions-install.js`.
 *
 * Kept out of {@see ExtensionsTab} so a WordPress.org build of a free
 * plugin can leave this file, InstallController and the install script
 * out (see `wporg-exclude.txt`). Without them the tab falls back to
 * plain links: WordPress.org installs for free plugins, codeon.ge
 * product pages for paid ones.
 */
final class InstallActions
{
    public static function toolbarText(): string
    {
        return __(
            'Install free CodeOn plugins in one click, or unlock paid ones with your license key.',
            'codeon-framework'
        );
    }

    /** Free plugin — one click installs from codeon.ge, no key. */
    public static function renderFreeButton(CatalogPlugin $plugin): void
    {
        printf(
            '<button type="button" class="button button-primary codeon-extension-install-free" data-nonce="%s" data-busy="%s" data-network-error="%s">%s</button>',
            esc_attr(wp_create_nonce(InstallController::NONCE_ACTION)),
            esc_attr__('Installing…', 'codeon-framework'),
            esc_attr__('Network error. Try again.', 'codeon-framework'),
            esc_html__('Install free', 'codeon-framework')
        );
        if ($plugin->productUrl !== '') {
            printf(
                '<a class="codeon-extension-buy" href="%s" target="_blank" rel="noopener">%s</a>',
                esc_url($plugin->productUrl),
                esc_html__('Details →', 'codeon-framework')
            );
        }
    }

    /** Paid plugin — the primary button opens the license-key modal. */
    public static function renderUnlockButton(CatalogPlugin $plugin): void
    {
        echo '<button type="button" class="button button-primary codeon-extension-unlock">' .
            esc_html__('Unlock', 'codeon-framework') . '</button>';
        if ($plugin->productUrl !== '') {
            printf(
                '<a class="codeon-extension-buy" href="%s" target="_blank" rel="noopener">%s</a>',
                esc_url($plugin->productUrl),
                esc_html__('Get a license →', 'codeon-framework')
            );
        }
    }

    public static function renderModal(): void
    {
        $nonce = wp_create_nonce(InstallController::NONCE_ACTION);
        ?>
        <div class="codeon-modal" id="codeon-install-modal" hidden role="dialog" aria-modal="true">
            <div class="codeon-modal-card">
                <header>
                    <h3 class="codeon-modal-title"></h3>
                    <button type="button" class="codeon-modal-close" aria-label="<?php esc_attr_e('Close', 'codeon-framework'); ?>">×</button>
                </header>
                <p class="codeon-modal-body"><?php esc_html_e('Paste the license key for this plugin. We download a watermarked copy from codeon.ge and install it on this site.', 'codeon-framework'); ?></p>
                <label class="codeon-modal-field">
                    <span><?php esc_html_e('License key', 'codeon-framework'); ?></span>
                    <input type="text" class="codeon-modal-key" autocomplete="off" spellcheck="false" placeholder="SMS-XXXX-XXXX-XXXX-XXXX" />
                </label>
                <p class="codeon-modal-error" hidden></p>
                <footer>
                    <button type="button" class="button codeon-modal-cancel"><?php esc_html_e('Cancel', 'codeon-framework'); ?></button>
                    <button type="button" class="button button-primary codeon-modal-submit" data-nonce="<?php echo esc_attr($nonce); ?>"><?php esc_html_e('Install plugin', 'codeon-framework'); ?></button>
                </footer>
            </div>
        </div>
        <?php
    }

    /**
     * Enqueue the install script next to the Extensions assets.
     * `$base` is the framework package URL with a trailing slash.
     */
    public static function enqueueScript(string $base, string $version): void
    {
        wp_enqueue_script(
            'codeon-framework-extensions-install',
            $base . 'assets/js/codeon-extensions-install.js',
            [],
            $version,
            true
        );
        wp_localize_script(
            'codeon-framework-extensions-install',
            'CodeOnFramework',
            [
                'i18n' => [
                    'installModalTitle' => __('Install %s', 'codeon-framework'),
                ],
            ]
        );
    }
}
