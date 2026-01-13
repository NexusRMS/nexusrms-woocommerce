<?php
/**
 * Main NexusRMS Plugin Class
 *
 * @package NexusRMS_WooCommerce
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Main NexusRMS class.
 *
 * @since 1.0.0
 */
final class NexusRMS
{
    /**
     * Plugin version.
     */
    public const VERSION = '1.0.0';

    /**
     * Single instance of the class.
     */
    private static ?NexusRMS $instance = null;

    /**
     * License client instance.
     */
    private ?NexusRMS_License_Client $license_client = null;

    /**
     * API client instance.
     */
    private ?NexusRMS_API_Client $api_client = null;

    /**
     * Get the singleton instance.
     */
    public static function instance(): NexusRMS
    {
        if (is_null(self::$instance)) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor.
     */
    private function __construct()
    {
        $this->load_dependencies();
        $this->init_hooks();
    }

    /**
     * Prevent cloning.
     */
    private function __clone()
    {
    }

    /**
     * Prevent unserializing.
     */
    public function __wakeup()
    {
        throw new \Exception('Cannot unserialize singleton');
    }

    /**
     * Load required files.
     */
    private function load_dependencies(): void
    {
        // API
        require_once NEXUSRMS_PLUGIN_DIR . 'includes/api/class-nexusrms-api-client.php';
        require_once NEXUSRMS_PLUGIN_DIR . 'includes/api/class-nexusrms-license-client.php';
        require_once NEXUSRMS_PLUGIN_DIR . 'includes/api/class-nexusrms-webhook-handler.php';

        // Sync
        require_once NEXUSRMS_PLUGIN_DIR . 'includes/sync/class-nexusrms-equipment-sync.php';
        require_once NEXUSRMS_PLUGIN_DIR . 'includes/sync/class-nexusrms-category-sync.php';
        require_once NEXUSRMS_PLUGIN_DIR . 'includes/sync/class-nexusrms-order-sync.php';

        // WooCommerce integration
        require_once NEXUSRMS_PLUGIN_DIR . 'includes/woocommerce/class-nexusrms-rental-product.php';
        require_once NEXUSRMS_PLUGIN_DIR . 'includes/woocommerce/class-nexusrms-cart-handler.php';
        require_once NEXUSRMS_PLUGIN_DIR . 'includes/woocommerce/class-nexusrms-availability.php';

        // Shortcodes
        require_once NEXUSRMS_PLUGIN_DIR . 'includes/shortcodes/class-nexusrms-equipment-grid.php';
        require_once NEXUSRMS_PLUGIN_DIR . 'includes/shortcodes/class-nexusrms-availability-widget.php';
        require_once NEXUSRMS_PLUGIN_DIR . 'includes/shortcodes/class-nexusrms-booking-form.php';

        // Admin
        if (is_admin()) {
            require_once NEXUSRMS_PLUGIN_DIR . 'admin/class-nexusrms-admin.php';
            require_once NEXUSRMS_PLUGIN_DIR . 'admin/class-nexusrms-settings.php';
            require_once NEXUSRMS_PLUGIN_DIR . 'admin/class-nexusrms-license-page.php';
        }

        // Public
        require_once NEXUSRMS_PLUGIN_DIR . 'public/class-nexusrms-public.php';
    }

    /**
     * Initialize hooks.
     */
    private function init_hooks(): void
    {
        // Load textdomain
        add_action('init', [$this, 'load_textdomain']);

        // Initialize components
        add_action('init', [$this, 'init_components']);

        // Register blocks
        add_action('init', [$this, 'register_blocks']);

        // Enqueue scripts
        add_action('wp_enqueue_scripts', [$this, 'enqueue_public_assets']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);

        // Heartbeat (runs via WP Cron)
        add_action('nexusrms_heartbeat', [$this, 'send_heartbeat']);

        // Schedule heartbeat on activation
        if (!wp_next_scheduled('nexusrms_heartbeat')) {
            wp_schedule_event(time(), 'twicedaily', 'nexusrms_heartbeat');
        }

        // REST API endpoints for webhook handling
        add_action('rest_api_init', [$this, 'register_rest_routes']);
    }

    /**
     * Load plugin textdomain.
     */
    public function load_textdomain(): void
    {
        load_plugin_textdomain(
            'nexusrms-woocommerce',
            false,
            dirname(NEXUSRMS_PLUGIN_BASENAME) . '/languages'
        );
    }

    /**
     * Initialize plugin components.
     */
    public function init_components(): void
    {
        // Only initialize if license is valid
        if (!$this->is_license_valid()) {
            return;
        }

        // Initialize sync handlers
        new NexusRMS_Equipment_Sync($this->get_api_client());
        new NexusRMS_Category_Sync($this->get_api_client());
        new NexusRMS_Order_Sync($this->get_api_client());

        // Initialize WooCommerce integration
        new NexusRMS_Rental_Product();
        new NexusRMS_Cart_Handler();
        new NexusRMS_Availability($this->get_api_client());

        // Initialize shortcodes
        new NexusRMS_Equipment_Grid($this->get_api_client());
        new NexusRMS_Availability_Widget($this->get_api_client());
        new NexusRMS_Booking_Form($this->get_api_client());

        // Initialize admin
        if (is_admin()) {
            new NexusRMS_Admin();
        }

        // Initialize public
        new NexusRMS_Public();
    }

    /**
     * Register Gutenberg blocks.
     */
    public function register_blocks(): void
    {
        if (!function_exists('register_block_type')) {
            return;
        }

        // Equipment Grid block
        register_block_type(NEXUSRMS_PLUGIN_DIR . 'includes/blocks/equipment-grid');

        // Availability Calendar block
        register_block_type(NEXUSRMS_PLUGIN_DIR . 'includes/blocks/availability-calendar');
    }

    /**
     * Enqueue public assets.
     */
    public function enqueue_public_assets(): void
    {
        wp_enqueue_style(
            'nexusrms-public',
            NEXUSRMS_PLUGIN_URL . 'public/assets/css/nexusrms-public.css',
            [],
            self::VERSION
        );

        wp_enqueue_script(
            'nexusrms-public',
            NEXUSRMS_PLUGIN_URL . 'public/assets/js/nexusrms-public.js',
            ['jquery'],
            self::VERSION,
            true
        );

        wp_localize_script('nexusrms-public', 'nexusrmsPublic', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('nexusrms_public'),
            'i18n' => [
                'available' => __('Available', 'nexusrms-woocommerce'),
                'unavailable' => __('Unavailable', 'nexusrms-woocommerce'),
                'checking' => __('Checking availability...', 'nexusrms-woocommerce'),
                'error' => __('Error checking availability', 'nexusrms-woocommerce'),
            ],
        ]);
    }

    /**
     * Enqueue admin assets.
     */
    public function enqueue_admin_assets(string $hook): void
    {
        // Only load on plugin pages
        if (strpos($hook, 'nexusrms') === false) {
            return;
        }

        wp_enqueue_style(
            'nexusrms-admin',
            NEXUSRMS_PLUGIN_URL . 'admin/assets/css/nexusrms-admin.css',
            [],
            self::VERSION
        );

        wp_enqueue_script(
            'nexusrms-admin',
            NEXUSRMS_PLUGIN_URL . 'admin/assets/js/nexusrms-admin.js',
            ['jquery'],
            self::VERSION,
            true
        );

        wp_localize_script('nexusrms-admin', 'nexusrmsAdmin', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('nexusrms_admin'),
            'i18n' => [
                'syncing' => __('Syncing...', 'nexusrms-woocommerce'),
                'syncComplete' => __('Sync complete!', 'nexusrms-woocommerce'),
                'syncError' => __('Sync failed. Please try again.', 'nexusrms-woocommerce'),
                'activating' => __('Activating license...', 'nexusrms-woocommerce'),
                'deactivating' => __('Deactivating license...', 'nexusrms-woocommerce'),
            ],
        ]);
    }

    /**
     * Register REST API routes.
     */
    public function register_rest_routes(): void
    {
        register_rest_route('nexusrms/v1', '/webhook', [
            'methods' => 'POST',
            'callback' => [new NexusRMS_Webhook_Handler(), 'handle'],
            'permission_callback' => '__return_true',
        ]);
    }

    /**
     * Send heartbeat to NexusRMS API.
     */
    public function send_heartbeat(): void
    {
        $license_client = $this->get_license_client();

        if ($license_client->is_licensed()) {
            $license_client->send_heartbeat();
        }
    }

    /**
     * Get the license client.
     */
    public function get_license_client(): NexusRMS_License_Client
    {
        if (is_null($this->license_client)) {
            $this->license_client = new NexusRMS_License_Client();
        }
        return $this->license_client;
    }

    /**
     * Get the API client.
     */
    public function get_api_client(): NexusRMS_API_Client
    {
        if (is_null($this->api_client)) {
            $this->api_client = new NexusRMS_API_Client();
        }
        return $this->api_client;
    }

    /**
     * Check if license is valid.
     */
    public function is_license_valid(): bool
    {
        return $this->get_license_client()->is_valid();
    }

    /**
     * Get the current license tier.
     */
    public function get_license_tier(): string
    {
        return $this->get_license_client()->get_tier();
    }

    /**
     * Check if a feature is enabled for the current license.
     */
    public function has_feature(string $feature): bool
    {
        return $this->get_license_client()->has_feature($feature);
    }

    /**
     * Get plugin settings.
     */
    public function get_settings(): array
    {
        return get_option('nexusrms_settings', [
            'api_environment' => 'live',
            'auto_sync' => false,
            'sync_interval' => 60,
            'display_prices' => true,
            'show_availability' => true,
            'date_format' => 'Y-m-d',
            'currency_position' => 'before',
        ]);
    }

    /**
     * Update a setting.
     */
    public function update_setting(string $key, mixed $value): void
    {
        $settings = $this->get_settings();
        $settings[$key] = $value;
        update_option('nexusrms_settings', $settings);
    }
}
