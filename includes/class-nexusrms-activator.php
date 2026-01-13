<?php
/**
 * Plugin Activator
 *
 * @package NexusRMS_WooCommerce
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Activator class.
 */
class NexusRMS_Activator
{
    /**
     * Activation tasks.
     */
    public static function activate(): void
    {
        // Create sync mappings table
        self::create_tables();

        // Schedule heartbeat cron
        if (!wp_next_scheduled('nexusrms_heartbeat')) {
            wp_schedule_event(time(), 'twicedaily', 'nexusrms_heartbeat');
        }

        // Set default options
        if (!get_option('nexusrms_settings')) {
            update_option('nexusrms_settings', [
                'api_environment' => 'live',
                'auto_sync' => false,
                'sync_interval' => 60,
                'display_prices' => true,
                'show_availability' => true,
            ]);
        }

        // Flush rewrite rules
        flush_rewrite_rules();
    }

    /**
     * Create database tables.
     */
    private static function create_tables(): void
    {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();
        $table_name = $wpdb->prefix . 'nexusrms_sync_mappings';

        $sql = "CREATE TABLE IF NOT EXISTS {$table_name} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            entity_type varchar(50) NOT NULL,
            nexusrms_id varchar(36) NOT NULL,
            woocommerce_id bigint(20) unsigned NOT NULL,
            last_synced_at datetime DEFAULT NULL,
            sync_hash varchar(64) DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY unique_mapping (entity_type, nexusrms_id),
            KEY woocommerce_id (woocommerce_id)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }
}
