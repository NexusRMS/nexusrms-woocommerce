<?php
/**
 * Plugin Deactivator
 *
 * @package NexusRMS_WooCommerce
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Deactivator class.
 */
class NexusRMS_Deactivator
{
    /**
     * Deactivation tasks.
     */
    public static function deactivate(): void
    {
        // Clear scheduled events
        wp_clear_scheduled_hook('nexusrms_heartbeat');
        wp_clear_scheduled_hook('nexusrms_auto_sync');

        // Clear transients
        delete_transient('nexusrms_license_cache');
        delete_transient('nexusrms_equipment_cache');
        delete_transient('nexusrms_categories_cache');

        // Flush rewrite rules
        flush_rewrite_rules();
    }
}
