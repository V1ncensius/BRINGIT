<?php
// Helper respons JSON + format error seragam { message, errors }.
class Http
{
    public static function json($data, $status = 200)
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function fail($status, $message, $errors = [])
    {
        $body = ['message' => $message];
        if ($errors) $body['errors'] = (object) $errors;
        self::json($body, $status);
    }

    /**
     * Nilai teks dari body request. Array/objek/boolean/null menjadi '' agar fungsi string
     * (trim, preg_match, password_verify) tidak melempar TypeError (HTTP 500).
     */
    public static function text(array $body, $key)
    {
        $value = $body[$key] ?? '';
        if (is_string($value)) return $value;
        if (is_int($value) || is_float($value)) return (string) $value;
        return '';
    }

    /** Tanggal YYYY-MM-DD yang benar-benar ada di kalender, atau null (termasuk menolak byte null). */
    public static function date($value)
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) return null;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date && $date->format('Y-m-d') === $value ? $date : null;
    }

    /** Badan JSON request (untuk POST/PUT/PATCH). */
    public static function body()
    {
        $raw = file_get_contents('php://input');
        if (!$raw) return [];
        $data = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) self::fail(400, 'Format JSON request tidak valid.');
        return $data;
    }
}
