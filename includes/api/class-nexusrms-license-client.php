<?php
/**
 * NexusRMS License Client
 *
 * Handles license validation, activation, and heartbeat communication
 * with the NexusRMS Plugin API.
 *
 * @package NexusRMS_WooCommerce
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * License Client class.
 *
 * @since 1.0.0
 */
class NexusRMS_License_Client
{
    /**
     * Option key for license data.
     */
    private const LICENSE_OPTION = 'nexusrms_license';

    /**
     * Transient key for cached validation.
     */
    private const CACHE_TRANSIENT = 'nexusrms_license_cache';

    /**
     * Cache duration in seconds (12 hours).
     */
    private const CACHE_DURATION = 43200;

    /**
     * API base URL.
     */
    private string $api_url;

    /**
     * Constructor.
     */
    public function __construct()
    {
        $settings = get_option('nexusrms_settings', []);
        $environment = $settings['api_environment'] ?? 'live';

        $this->api_url = $environment === 'staging'
            ? NEXUSRMS_API_URL_STAGING
            : NEXUSRMS_API_URL;
    }

    /**
     * Get stored license data.
     */
    public function get_license_data(): array
    {
        return get_option(self::LICENSE_OPTION, [
            'license_key' => '',
            'status' => 'inactive',
            'tier' => 'free',
            'features' => [],
            'rate_limits' => [],
            'expires_at' => null,
            'activated_at' => null,
            'api_key' => '',
        ]);
    }

    /**
     * Update license data.
     */
    private function update_license_data(array $data): void
    {
        $current = $this->get_license_data();
        update_option(self::LICENSE_OPTION, array_merge($current, $data));
    }

    /**
     * Check if plugin is licensed.
     */
    public function is_licensed(): bool
    {
        $data = $this->get_license_data();
        return !empty($data['license_key']);
    }

    /**
     * Check if license is valid (active and not expired).
     */
    public function is_valid(): bool
    {
        // Check cached validation first
        $cached = get_transient(self::CACHE_TRANSIENT);
        if ($cached !== false) {
            return $cached['valid'] ?? false;
        }

        // No license key = free tier (always valid)
        $data = $this->get_license_data();
        if (empty($data['license_key'])) {
            return true; // Free tier
        }

        // Check status
        if ($data['status'] !== 'active') {
            return false;
        }

        // Check expiration
        if (!empty($data['expires_at'])) {
            $expires = strtotime($data['expires_at']);
            if ($expires && $expires < time()) {
                return false;
            }
        }

        return true;
    }

    /**
     * Get current license tier.
     */
    public function get_tier(): string
    {
        $data = $this->get_license_data();
        return $data['tier'] ?? 'free';
    }

    /**
     * Check if a feature is available.
     */
    public function has_feature(string $feature): bool
    {
        $data = $this->get_license_data();
        $features = $data['features'] ?? [];

        return isset($features[$feature]) && $features[$feature];
    }

    /**
     * Get feature value.
     */
    public function get_feature_value(string $feature, mixed $default = null): mixed
    {
        $data = $this->get_license_data();
        $features = $data['features'] ?? [];

        return $features[$feature] ?? $default;
    }

    /**
     * Get rate limits.
     */
    public function get_rate_limits(): array
    {
        $data = $this->get_license_data();
        return $data['rate_limits'] ?? [
            'per_hour' => 500,
            'per_minute' => 50,
            'burst' => 100,
        ];
    }

    /**
     * Get the API key for authenticated requests.
     */
    public function get_api_key(): string
    {
        $data = $this->get_license_data();
        return $data['api_key'] ?? '';
    }

    /**
     * Activate a license key.
     *
     * @param string $license_key The license key to activate.
     * @return array{success: bool, message: string, data?: array}
     */
    public function activate(string $license_key): array
    {
        $license_key = sanitize_text_field(trim($license_key));

        if (empty($license_key)) {
            return [
                'success' => false,
                'message' => __('Please enter a license key.', 'nexusrms-woocommerce'),
            ];
        }

        // Validate license key format
        if (!preg_match('/^nexus_wp_[A-Z0-9]{5}-[A-Z0-9]{5}-[A-Z0-9]{5}-[A-Z0-9]{5}$/', $license_key)) {
            return [
                'success' => false,
                'message' => __('Invalid license key format.', 'nexusrms-woocommerce'),
            ];
        }

        $response = $this->api_request('license/activate', [
            'license_key' => $license_key,
            'domain' => $this->get_domain(),
            'site_url' => home_url(),
            'site_name' => get_bloginfo('name'),
            'wordpress_version' => get_bloginfo('version'),
            'woocommerce_version' => defined('WC_VERSION') ? WC_VERSION : null,
            'plugin_version' => NEXUSRMS_VERSION,
            'php_version' => PHP_VERSION,
            'is_multisite' => is_multisite(),
            'is_ssl' => is_ssl(),
            'locale' => get_locale(),
        ]);

        if (!$response['success']) {
            return $response;
        }

        $data = $response['data'];

        // Store license data
        $this->update_license_data([
            'license_key' => $license_key,
            'status' => 'active',
            'tier' => $data['tier'] ?? 'free',
            'features' => $data['features'] ?? [],
            'rate_limits' => $data['rate_limits'] ?? [],
            'expires_at' => $data['expires_at'] ?? null,
            'activated_at' => current_time('mysql'),
            'api_key' => $data['api_key'] ?? '',
        ]);

        // Cache the validation
        set_transient(self::CACHE_TRANSIENT, [
            'valid' => true,
            'tier' => $data['tier'] ?? 'free',
            'validated_at' => time(),
        ], self::CACHE_DURATION);

        return [
            'success' => true,
            'message' => sprintf(
                /* translators: %s: License tier name */
                __('License activated successfully! You are now on the %s plan.', 'nexusrms-woocommerce'),
                ucfirst($data['tier'] ?? 'free')
            ),
            'data' => $data,
        ];
    }

    /**
     * Deactivate the current license.
     *
     * @return array{success: bool, message: string}
     */
    public function deactivate(): array
    {
        $data = $this->get_license_data();

        if (empty($data['license_key'])) {
            return [
                'success' => false,
                'message' => __('No license key to deactivate.', 'nexusrms-woocommerce'),
            ];
        }

        $response = $this->api_request('license/deactivate', [
            'license_key' => $data['license_key'],
            'domain' => $this->get_domain(),
        ]);

        // Clear license data regardless of API response
        // (in case license was already deactivated remotely)
        delete_option(self::LICENSE_OPTION);
        delete_transient(self::CACHE_TRANSIENT);

        if (!$response['success']) {
            // Still consider it deactivated locally
            return [
                'success' => true,
                'message' => __('License deactivated locally. Remote deactivation may have failed.', 'nexusrms-woocommerce'),
            ];
        }

        return [
            'success' => true,
            'message' => __('License deactivated successfully.', 'nexusrms-woocommerce'),
        ];
    }

    /**
     * Validate the current license.
     *
     * @param bool $force Force validation (bypass cache).
     * @return array{success: bool, message: string, data?: array}
     */
    public function validate(bool $force = false): array
    {
        $data = $this->get_license_data();

        if (empty($data['license_key'])) {
            return [
                'success' => true,
                'message' => __('Free tier - no license required.', 'nexusrms-woocommerce'),
                'data' => ['tier' => 'free'],
            ];
        }

        // Check cache unless forced
        if (!$force) {
            $cached = get_transient(self::CACHE_TRANSIENT);
            if ($cached !== false) {
                return [
                    'success' => $cached['valid'],
                    'message' => $cached['valid']
                        ? __('License is valid (cached).', 'nexusrms-woocommerce')
                        : __('License is invalid (cached).', 'nexusrms-woocommerce'),
                    'data' => $cached,
                ];
            }
        }

        $response = $this->api_request('license/validate', [
            'license_key' => $data['license_key'],
            'domain' => $this->get_domain(),
        ]);

        if (!$response['success']) {
            // Cache the failure
            set_transient(self::CACHE_TRANSIENT, [
                'valid' => false,
                'tier' => 'free',
                'validated_at' => time(),
                'error' => $response['message'],
            ], self::CACHE_DURATION);

            return $response;
        }

        $validationData = $response['data'];

        // Update stored license data
        $this->update_license_data([
            'status' => $validationData['status'] ?? 'active',
            'tier' => $validationData['tier'] ?? 'free',
            'features' => $validationData['features'] ?? [],
            'rate_limits' => $validationData['rate_limits'] ?? [],
            'expires_at' => $validationData['expires_at'] ?? null,
        ]);

        // Cache the validation
        set_transient(self::CACHE_TRANSIENT, [
            'valid' => true,
            'tier' => $validationData['tier'] ?? 'free',
            'validated_at' => time(),
        ], self::CACHE_DURATION);

        return [
            'success' => true,
            'message' => __('License validated successfully.', 'nexusrms-woocommerce'),
            'data' => $validationData,
        ];
    }

    /**
     * Send heartbeat to NexusRMS.
     *
     * @return array{success: bool, message: string}
     */
    public function send_heartbeat(): array
    {
        $data = $this->get_license_data();

        if (empty($data['license_key'])) {
            return [
                'success' => false,
                'message' => __('No license to send heartbeat for.', 'nexusrms-woocommerce'),
            ];
        }

        $response = $this->api_request('license/heartbeat', [
            'license_key' => $data['license_key'],
            'domain' => $this->get_domain(),
            'plugin_version' => NEXUSRMS_VERSION,
            'wordpress_version' => get_bloginfo('version'),
            'woocommerce_version' => defined('WC_VERSION') ? WC_VERSION : null,
            'php_version' => PHP_VERSION,
            'settings' => get_option('nexusrms_settings', []),
        ]);

        if ($response['success'] && isset($response['data'])) {
            // Update any changed data from server
            $serverData = $response['data'];

            if (isset($serverData['features'])) {
                $this->update_license_data(['features' => $serverData['features']]);
            }

            if (isset($serverData['rate_limits'])) {
                $this->update_license_data(['rate_limits' => $serverData['rate_limits']]);
            }

            // Refresh cache
            set_transient(self::CACHE_TRANSIENT, [
                'valid' => true,
                'tier' => $serverData['tier'] ?? $data['tier'],
                'validated_at' => time(),
            ], self::CACHE_DURATION);
        }

        return $response;
    }

    /**
     * Make an API request.
     *
     * @param string $endpoint API endpoint (without base URL).
     * @param array $body Request body.
     * @param string $method HTTP method.
     * @return array{success: bool, message: string, data?: array}
     */
    private function api_request(string $endpoint, array $body = [], string $method = 'POST'): array
    {
        $url = trailingslashit($this->api_url) . ltrim($endpoint, '/');

        $args = [
            'method' => $method,
            'timeout' => 30,
            'headers' => [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
                'X-NexusRMS-Plugin-Version' => NEXUSRMS_VERSION,
                'X-NexusRMS-Site-URL' => home_url(),
            ],
        ];

        if (!empty($body)) {
            $args['body'] = wp_json_encode($body);
        }

        // Add API key authorization if available
        $api_key = $this->get_api_key();
        if (!empty($api_key)) {
            $args['headers']['Authorization'] = 'Bearer ' . $api_key;
        }

        $response = wp_remote_request($url, $args);

        if (is_wp_error($response)) {
            return [
                'success' => false,
                'message' => $response->get_error_message(),
            ];
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if ($status_code === 429) {
            return [
                'success' => false,
                'message' => __('Rate limit exceeded. Please try again later.', 'nexusrms-woocommerce'),
            ];
        }

        if ($status_code >= 400) {
            return [
                'success' => false,
                'message' => $data['message'] ?? __('API request failed.', 'nexusrms-woocommerce'),
                'data' => $data,
            ];
        }

        return [
            'success' => true,
            'message' => $data['message'] ?? __('Success', 'nexusrms-woocommerce'),
            'data' => $data['data'] ?? $data,
        ];
    }

    /**
     * Get the normalized domain for this site.
     */
    private function get_domain(): string
    {
        $url = home_url();

        // Remove protocol
        $domain = preg_replace('#^https?://#', '', $url);

        // Remove www
        $domain = preg_replace('#^www\.#', '', $domain);

        // Remove trailing slash and path
        $domain = explode('/', $domain)[0];

        // Remove port
        $domain = explode(':', $domain)[0];

        return strtolower(trim($domain));
    }
}
