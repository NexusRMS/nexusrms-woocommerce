<?php
/**
 * NexusRMS API Client
 *
 * Handles all API communication with NexusRMS Plugin API
 * for equipment sync, availability checks, and order creation.
 *
 * @package NexusRMS_WooCommerce
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * API Client class.
 *
 * @since 1.0.0
 */
class NexusRMS_API_Client
{
    /**
     * API base URL.
     */
    private string $api_url;

    /**
     * License client instance.
     */
    private NexusRMS_License_Client $license_client;

    /**
     * Request timeout in seconds.
     */
    private const TIMEOUT = 30;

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

        $this->license_client = new NexusRMS_License_Client();
    }

    // =========================================================================
    // EQUIPMENT ENDPOINTS
    // =========================================================================

    /**
     * Get equipment list for sync.
     *
     * @param array $params Query parameters (page, per_page, category_id, updated_since).
     * @return array{success: bool, data?: array, message?: string}
     */
    public function get_equipment(array $params = []): array
    {
        return $this->get('equipment/sync', $params);
    }

    /**
     * Get single equipment item.
     *
     * @param string $id Equipment UUID.
     * @return array{success: bool, data?: array, message?: string}
     */
    public function get_equipment_item(string $id): array
    {
        return $this->get("equipment/{$id}");
    }

    /**
     * Get equipment images (high-res for Pro+).
     *
     * @param string $id Equipment UUID.
     * @return array{success: bool, data?: array, message?: string}
     */
    public function get_equipment_images(string $id): array
    {
        return $this->get("equipment/{$id}/images");
    }

    /**
     * Bulk sync equipment.
     *
     * @param array $equipment_ids Array of equipment UUIDs.
     * @return array{success: bool, data?: array, message?: string}
     */
    public function bulk_sync_equipment(array $equipment_ids): array
    {
        return $this->post('equipment/bulk-sync', [
            'equipment_ids' => $equipment_ids,
        ]);
    }

    // =========================================================================
    // CATEGORY ENDPOINTS
    // =========================================================================

    /**
     * Get category tree.
     *
     * @return array{success: bool, data?: array, message?: string}
     */
    public function get_categories(): array
    {
        return $this->get('categories/tree');
    }

    /**
     * Sync categories.
     *
     * @return array{success: bool, data?: array, message?: string}
     */
    public function sync_categories(): array
    {
        return $this->post('categories/sync');
    }

    // =========================================================================
    // AVAILABILITY ENDPOINTS
    // =========================================================================

    /**
     * Check equipment availability.
     *
     * @param array $equipment_ids Array of equipment UUIDs.
     * @param string $start_date Start date (Y-m-d or Y-m-d H:i:s).
     * @param string $end_date End date (Y-m-d or Y-m-d H:i:s).
     * @return array{success: bool, data?: array, message?: string}
     */
    public function check_availability(array $equipment_ids, string $start_date, string $end_date): array
    {
        return $this->post('availability/realtime', [
            'equipment_ids' => $equipment_ids,
            'start_date' => $start_date,
            'end_date' => $end_date,
        ]);
    }

    /**
     * Get equipment calendar.
     *
     * @param string $equipment_id Equipment UUID.
     * @param string $start_date Start date (Y-m-d).
     * @param string $end_date End date (Y-m-d).
     * @return array{success: bool, data?: array, message?: string}
     */
    public function get_availability_calendar(string $equipment_id, string $start_date, string $end_date): array
    {
        return $this->get('availability/calendar', [
            'equipment_id' => $equipment_id,
            'start_date' => $start_date,
            'end_date' => $end_date,
        ]);
    }

    // =========================================================================
    // WEB REQUEST ENDPOINTS
    // =========================================================================

    /**
     * Create a web request from WooCommerce order.
     *
     * @param array $order_data Order data.
     * @return array{success: bool, data?: array, message?: string}
     */
    public function create_web_request(array $order_data): array
    {
        return $this->post('requests/create', $order_data);
    }

    /**
     * Bulk create web requests.
     *
     * @param array $orders Array of order data.
     * @return array{success: bool, data?: array, message?: string}
     */
    public function bulk_create_web_requests(array $orders): array
    {
        return $this->post('requests/bulk', ['orders' => $orders]);
    }

    /**
     * Get web request status.
     *
     * @param string $request_id Web request UUID.
     * @return array{success: bool, data?: array, message?: string}
     */
    public function get_web_request_status(string $request_id): array
    {
        return $this->get("requests/{$request_id}/status");
    }

    // =========================================================================
    // HTTP METHODS
    // =========================================================================

    /**
     * Make a GET request.
     *
     * @param string $endpoint API endpoint.
     * @param array $params Query parameters.
     * @return array
     */
    public function get(string $endpoint, array $params = []): array
    {
        return $this->request('GET', $endpoint, $params);
    }

    /**
     * Make a POST request.
     *
     * @param string $endpoint API endpoint.
     * @param array $data Request body.
     * @return array
     */
    public function post(string $endpoint, array $data = []): array
    {
        return $this->request('POST', $endpoint, $data);
    }

    /**
     * Make a PUT request.
     *
     * @param string $endpoint API endpoint.
     * @param array $data Request body.
     * @return array
     */
    public function put(string $endpoint, array $data = []): array
    {
        return $this->request('PUT', $endpoint, $data);
    }

    /**
     * Make a DELETE request.
     *
     * @param string $endpoint API endpoint.
     * @return array
     */
    public function delete(string $endpoint): array
    {
        return $this->request('DELETE', $endpoint);
    }

    /**
     * Make an API request.
     *
     * @param string $method HTTP method.
     * @param string $endpoint API endpoint.
     * @param array $data Request data.
     * @return array{success: bool, data?: array, message?: string, status_code?: int}
     */
    private function request(string $method, string $endpoint, array $data = []): array
    {
        $url = trailingslashit($this->api_url) . ltrim($endpoint, '/');

        // Add query params for GET requests
        if ($method === 'GET' && !empty($data)) {
            $url = add_query_arg($data, $url);
            $data = [];
        }

        $args = [
            'method' => $method,
            'timeout' => self::TIMEOUT,
            'headers' => $this->get_headers(),
        ];

        if (!empty($data) && in_array($method, ['POST', 'PUT', 'PATCH'])) {
            $args['body'] = wp_json_encode($data);
        }

        $response = wp_remote_request($url, $args);

        if (is_wp_error($response)) {
            return [
                'success' => false,
                'message' => $response->get_error_message(),
            ];
        }

        return $this->parse_response($response);
    }

    /**
     * Get request headers.
     */
    private function get_headers(): array
    {
        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'X-NexusRMS-Plugin-Version' => NEXUSRMS_VERSION,
            'X-NexusRMS-Site-URL' => home_url(),
        ];

        // Add API key if available
        $api_key = $this->license_client->get_api_key();
        if (!empty($api_key)) {
            $headers['Authorization'] = 'Bearer ' . $api_key;
        }

        return $headers;
    }

    /**
     * Parse API response.
     *
     * @param array|\WP_Error $response WordPress HTTP response.
     * @return array
     */
    private function parse_response($response): array
    {
        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        // Rate limited
        if ($status_code === 429) {
            $retry_after = wp_remote_retrieve_header($response, 'retry-after');
            return [
                'success' => false,
                'message' => __('Rate limit exceeded. Please try again later.', 'nexusrms-woocommerce'),
                'status_code' => 429,
                'retry_after' => $retry_after ? (int) $retry_after : 60,
            ];
        }

        // Client/Server errors
        if ($status_code >= 400) {
            return [
                'success' => false,
                'message' => $data['message'] ?? __('API request failed.', 'nexusrms-woocommerce'),
                'status_code' => $status_code,
                'errors' => $data['errors'] ?? [],
            ];
        }

        // Success
        return [
            'success' => true,
            'data' => $data['data'] ?? $data,
            'message' => $data['message'] ?? '',
            'status_code' => $status_code,
            'meta' => $data['meta'] ?? [],
        ];
    }
}
