<?php

declare(strict_types=1);

defined('WP_UNINSTALL_PLUGIN') || exit;

// The update cache is not merchant data.
delete_site_transient('codeon_sr_github_release');

if (!defined('CODEON_SHIPPING_RULES_DELETE_DATA') || !CODEON_SHIPPING_RULES_DELETE_DATA) {
    return;
}

$codeon_sr_clean = static function (): void {
    global $wpdb;
    $pattern = $wpdb->esc_like('codeon_sr_') . '%';
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall: finds every option of this plugin by prefix.
    $options = $wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $pattern));
    foreach ($options as $option) {
        delete_option($option);
    }
    wp_unschedule_hook('codeon_sr_prune_revisions');
    if (class_exists('WC_Cache_Helper')) {
        WC_Cache_Helper::get_transient_version('shipping', true);
    }
};

if (is_multisite()) {
    $codeon_sr_offset = 0;
    do {
        $codeon_sr_sites = get_sites(['fields' => 'ids', 'number' => 100, 'offset' => $codeon_sr_offset]);
        foreach ($codeon_sr_sites as $codeon_sr_site) {
            switch_to_blog((int) $codeon_sr_site);
            $codeon_sr_clean();
            restore_current_blog();
        }
        $codeon_sr_offset += count($codeon_sr_sites);
    } while (count($codeon_sr_sites) === 100);
} else {
    $codeon_sr_clean();
}
