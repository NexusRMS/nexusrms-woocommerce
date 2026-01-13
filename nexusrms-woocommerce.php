<?php
/**
 * Plugin Name:       NexusRMS for WooCommerce
 * Plugin URI:        https://nexusrms.io/wordpress-plugin
 * Description:       Connect your WooCommerce store to NexusRMS rental management. Display equipment, check availability, and receive rental requests directly in NexusRMS.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.1
 * Author:            NexusRMS
 * Author URI:        https://nexusrms.io
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       nexusrms-woocommerce
 * Domain Path:       /languages
 * WC requires at least: 8.0
 * WC tested up to:   9.0
 *
 * @package NexusRMS_WooCommerce
 */

declare(strict_types=1);

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Plugin constants
define('NEXUSRMS_VERSION', '1.0.0');
define('NEXUSRMS_PLUGIN_FILE', __FILE__);
define('NEXUSRMS_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('NEXUSRMS_PLUGIN_URL', plugin_dir_url(__FILE__));
define('NEXUSRMS_PLUGIN_BASENAME', plugin_basename(__FILE__));

// API endpoints
define('NEXUSRMS_API_URL', 'https://api.nexusrms.io/plugin/v1');
define('NEXUSRMS_API_URL_STAGING', 'https://api.stg.nexusrms.io/plugin/v1');

/**
 * Check requirements and load the plugin.
 */
function nexusrms_init(): void
{
    // Check PHP version
    if (version_compare(PHP_VERSION, '8.1', '<')) {
        add_action('admin_notices', 'nexusrms_php_version_notice');
        return;
    }

    // Check WordPress version
    if (version_compare(get_bloginfo('version'), '6.0', '<')) {
        add_action('admin_notices', 'nexusrms_wp_version_notice');
        return;
    }

    // Check if WooCommerce is active
    if (!class_exists('WooCommerce')) {
        add_action('admin_notices', 'nexusrms_woocommerce_notice');
        return;
    }

    // Load the main plugin class
    require_once NEXUSRMS_PLUGIN_DIR . 'includes/class-nexusrms.php';

    // Initialize the plugin
    NexusRMS::instance();
}
add_action('plugins_loaded', 'nexusrms_init', 20);

/**
 * PHP version notice.
 */
function nexusrms_php_version_notice(): void
{
    $message = sprintf(
        /* translators: 1: Required PHP version, 2: Current PHP version */
        esc_html__('NexusRMS for WooCommerce requires PHP %1$s or higher. You are running PHP %2$s.', 'nexusrms-woocommerce'),
        '8.1',
        PHP_VERSION
    );
    printf('<div class="notice notice-error"><p>%s</p></div>', $message);
}

/**
 * WordPress version notice.
 */
function nexusrms_wp_version_notice(): void
{
    $message = sprintf(
        /* translators: 1: Required WordPress version */
        esc_html__('NexusRMS for WooCommerce requires WordPress %1$s or higher.', 'nexusrms-woocommerce'),
        '6.0'
    );
    printf('<div class="notice notice-error"><p>%s</p></div>', $message);
}

/**
 * WooCommerce not active notice.
 */
function nexusrms_woocommerce_notice(): void
{
    $message = esc_html__('NexusRMS for WooCommerce requires WooCommerce to be installed and active.', 'nexusrms-woocommerce');
    printf('<div class="notice notice-error"><p>%s</p></div>', $message);
}

/**
 * Activation hook.
 */
function nexusrms_activate(): void
{
    // Create database tables if needed
    require_once NEXUSRMS_PLUGIN_DIR . 'includes/class-nexusrms-activator.php';
    NexusRMS_Activator::activate();
}
register_activation_hook(__FILE__, 'nexusrms_activate');

/**
 * Deactivation hook.
 */
function nexusrms_deactivate(): void
{
    require_once NEXUSRMS_PLUGIN_DIR . 'includes/class-nexusrms-deactivator.php';
    NexusRMS_Deactivator::deactivate();
}
register_deactivation_hook(__FILE__, 'nexusrms_deactivate');

/**
 * Declare HPOS compatibility.
 */
add_action('before_woocommerce_init', function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'custom_order_tables',
            __FILE__,
            true
        );
    }
});
