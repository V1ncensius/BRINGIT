<?php
// Midtrans Snap gateway. Server Key is read only from the backend environment.
class MidtransGateway
{
    private static function config()
    {
        $config = require dirname(__DIR__, 2) . '/config.php';
        $key = trim((string) ($config['midtrans_server_key'] ?? getenv('MIDTRANS_SERVER_KEY') ?: ''));
        if (($config['payment_mode'] ?? '') !== 'sandbox') {
            throw new RuntimeException('Midtrans hanya diaktifkan untuk mode sandbox pada konfigurasi ini.');
        }
        if ($key === '' || !preg_match('/^(SB-)?Mid-server-/', $key)) {
            throw new RuntimeException('Server Key Midtrans sandbox belum dikonfigurasi.');
        }
        if (!extension_loaded('curl')) {
            throw new RuntimeException('Ekstensi PHP cURL diperlukan untuk menghubungi Midtrans.');
        }
        return [$config, $key];
    }

    private static function request($method, $path, $payload = null)
    {
        [$config, $key] = self::config();
        $base = 'https://app.sandbox.midtrans.com';
        if (strpos($path, '/v2/') === 0) $base = 'https://api.sandbox.midtrans.com';
        $curl = curl_init($base . $path);
        $headers = ['Accept: application/json', 'Content-Type: application/json'];
        if (!empty($config['midtrans_notification_url']) && strpos($config['midtrans_notification_url'], 'https://') === 0) {
            $headers[] = 'X-Override-Notification: ' . $config['midtrans_notification_url'];
        }
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_USERPWD => $key . ':',
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        if ($payload !== null) curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $body = curl_exec($curl);
        $curlError = curl_error($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        if ($body === false) throw new RuntimeException('Tidak dapat terhubung ke Midtrans: ' . $curlError);
        $data = json_decode($body, true);
        if ($status < 200 || $status >= 300) {
            $messages = is_array($data['error_messages'] ?? null) ? implode(' ', $data['error_messages']) : '';
            if ($status === 404) return ['_http_status' => 404];
            throw new RuntimeException($messages !== '' ? $messages : 'Midtrans menolak permintaan (HTTP ' . $status . ').');
        }
        if (!is_array($data)) throw new RuntimeException('Respons Midtrans tidak valid.');
        $data['_http_status'] = $status;
        return $data;
    }

    public static function createSnap($orderId, $amount, array $customer, $itemName, $finishUrl, $expiryMinutes = 0)
    {
        $payload = [
            'transaction_details' => [
                'order_id' => (string) $orderId,
                'gross_amount' => (int) $amount,
            ],
            'item_details' => [[
                'id' => substr((string) $orderId, 0, 50),
                'price' => (int) $amount,
                'quantity' => 1,
                'name' => mb_substr((string) $itemName, 0, 50),
            ]],
            'customer_details' => [
                'first_name' => mb_substr((string) ($customer['name'] ?? 'Pengguna BRINGIT'), 0, 50),
                'email' => (string) ($customer['email'] ?? ''),
                'phone' => (string) ($customer['phone'] ?? ''),
            ],
            'callbacks' => ['finish' => (string) $finishUrl, 'error' => (string) $finishUrl],
        ];
        $expiryMinutes = (int) $expiryMinutes;
        if ($expiryMinutes !== 0) {
            if ($expiryMinutes < 5 || $expiryMinutes > 10080) {
                throw new RuntimeException('Masa berlaku Sandbox harus 0 atau antara 5 sampai 10080 menit.');
            }
            $payload['expiry'] = ['unit' => 'minutes', 'duration' => $expiryMinutes];
        }
        return self::request('POST', '/snap/v1/transactions', $payload);
    }

    /** signature_key = SHA512(order_id + status_code + gross_amount + ServerKey) sesuai dokumentasi Midtrans. */
    public static function validSignature(array $body)
    {
        try { [, $key] = self::config(); } catch (Throwable $error) { return false; }
        $signature = (string) ($body['signature_key'] ?? '');
        if ($signature === '') return false;
        $expected = hash('sha512', (string) ($body['order_id'] ?? '') . (string) ($body['status_code'] ?? '') . (string) ($body['gross_amount'] ?? '') . $key);
        return hash_equals($expected, strtolower($signature));
    }

    public static function status($orderId)
    {
        $response = self::request('GET', '/v2/' . rawurlencode((string) $orderId) . '/status');
        // Snap sessions do not become Core API transactions until a customer
        // selects and proceeds with a payment method. Midtrans returns HTTP 200
        // with status_code 404 for that state.
        if ((string) ($response['status_code'] ?? '') === '404') $response['_http_status'] = 404;
        return $response;
    }

    public static function cancel($orderId)
    {
        // Midtrans expects an empty JSON object here; [] is rejected as a JSON array.
        return self::request('POST', '/v2/' . rawurlencode((string) $orderId) . '/cancel', (object) []);
    }

    public static function refund($orderId, $amount, $refundKey, $reason)
    {
        return self::request('POST', '/v2/' . rawurlencode((string) $orderId) . '/refund', [
            'refund_key' => (string) $refundKey,
            'amount' => (int) $amount,
            'reason' => (string) $reason,
        ]);
    }
}
