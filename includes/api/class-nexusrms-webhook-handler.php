<?php
/**
 * Webhook Handler
 *
 * Handles incoming webhooks from NexusRMS for real-time updates.
 *
 * @package NexusRMS_WooCommerce
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Webhook Handler class.
 */
class NexusRMS_Webhook_Handler
{
    /**
     * Handle incoming webhook.
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function handle(\WP_REST_Request $request): \WP_REST_Response
    {
        // Verify signature
        if (!$this->verify_signature($request)) {
            return new \WP_REST_Response(['error' => 'Invalid signature'], 401);
        }

        $event = $request->get_param('event');
        $data = $request->get_param('data');

        switch ($event) {
            case 'equipment.updated':
                $this->handle_equipment_updated($data);
                break;

            case 'equipment.deleted':
                $this->handle_equipment_deleted($data);
                break;

            case 'category.updated':
                $this->handle_category_updated($data);
                break;

            case 'web_request.status_changed':
                $this->handle_request_status_changed($data);
                break;

            case 'license.updated':
                $this->handle_license_updated($data);
                break;

            default:
                // Unknown event type
                do_action('nexusrms_webhook_' . $event, $data);
        }

        return new \WP_REST_Response(['success' => true], 200);
    }

    /**
     * Verify webhook signature.
     */
    private function verify_signature(\WP_REST_Request $request): bool
    {
        $signature = $request->get_header('X-NexusRMS-Signature');
        if (empty($signature)) {
            return false;
        }

        $license_data = get_option('nexusrms_license', []);
        $secret = $license_data['webhook_secret'] ?? '';

        if (empty($secret)) {
            return false;
        }

        $payload = $request->get_body();
        $expected = hash_hmac('sha256', $payload, $secret);

        return hash_equals($expected, $signature);
    }

    /**
     * Handle equipment updated event.
     */
    private function handle_equipment_updated(array $data): void
    {
        // TODO: Update WooCommerce product
        do_action('nexusrms_equipment_webhook_updated', $data);
    }

    /**
     * Handle equipment deleted event.
     */
    private function handle_equipment_deleted(array $data): void
    {
        // TODO: Trash WooCommerce product
        do_action('nexusrms_equipment_webhook_deleted', $data);
    }

    /**
     * Handle category updated event.
     */
    private function handle_category_updated(array $data): void
    {
        // TODO: Update WooCommerce category
        do_action('nexusrms_category_webhook_updated', $data);
    }

    /**
     * Handle web request status changed event.
     */
    private function handle_request_status_changed(array $data): void
    {
        // TODO: Update WooCommerce order status
        do_action('nexusrms_request_status_changed', $data);
    }

    /**
     * Handle license updated event.
     */
    private function handle_license_updated(array $data): void
    {
        // Clear license cache
        delete_transient('nexusrms_license_cache');

        // Update local license data
        $license_data = get_option('nexusrms_license', []);
        $license_data['tier'] = $data['tier'] ?? $license_data['tier'];
        $license_data['features'] = $data['features'] ?? $license_data['features'];
        $license_data['rate_limits'] = $data['rate_limits'] ?? $license_data['rate_limits'];
        update_option('nexusrms_license', $license_data);
    }
}
