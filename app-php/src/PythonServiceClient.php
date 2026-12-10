<?php

declare(strict_types=1);

namespace App;

use CURLFile;

class PythonServiceClient
{
    private string $baseUrl;
    private int $timeout;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) Config::get('PYTHON_SERVICE_URL', 'http://127.0.0.1:8000'), '/');
        $this->timeout = (int) Config::get('PYTHON_TIMEOUT_SECONDS', 15);
    }

    public function health(): array
    {
        return $this->request('GET', '/health');
    }

    public function analyze(string $audioFilePath, int $topK = 5): array
    {
        if (!file_exists($audioFilePath)) {
            return [
                'ok' => false,
                'http_code' => 400,
                'error_code' => 'FILE_NOT_FOUND',
                'message' => 'Không tìm thấy tệp âm thanh trên máy chủ PHP.',
            ];
        }

        $mime = mime_content_type($audioFilePath) ?: 'audio/wav';
        $postFields = [
            'file'  => new CURLFile($audioFilePath, $mime, basename($audioFilePath)),
            'top_k' => (string) $topK,
        ];

        return $this->request('POST', '/analyze', $postFields, false);
    }

    public function rebuildIndex(array $publishedSamples): array
    {
        $payload = json_encode(['samples' => $publishedSamples], JSON_UNESCAPED_SLASHES);
        return $this->request('POST', '/index/rebuild', $payload, true);
    }

    private function request(string $method, string $endpoint, mixed $body = null, bool $isJson = false): array
    {
        $ch = curl_init($this->baseUrl . $endpoint);
        $headers = ['Accept: application/json'];

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            if ($isJson) {
                $headers[] = 'Content-Type: application/json';
            }
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER     => $headers,
        ]);

        $rawResponse = curl_exec($ch);
        $curlErrNo   = curl_errno($ch);
        $curlError   = curl_error($ch);
        $httpCode    = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($curlErrNo !== 0) {
            return [
                'ok'         => false,
                'http_code'  => 503,
                'error_code' => $curlErrNo === CURLE_OPERATION_TIMEDOUT ? 'PYTHON_TIMEOUT' : 'PYTHON_UNAVAILABLE',
                'message'    => 'Dịch vụ phân tích Python không phản hồi hoặc hết thời gian chờ: ' . $curlError,
            ];
        }

        $decoded = json_decode((string) $rawResponse, true) ?? [];
        if ($httpCode >= 200 && $httpCode < 300) {
            return ['ok' => true, 'http_code' => $httpCode, 'data' => $decoded];
        }

        return [
            'ok'         => false,
            'http_code'  => $httpCode,
            'error_code' => $decoded['error_code'] ?? 'PYTHON_ERROR',
            'message'    => $decoded['message'] ?? 'Lỗi xử lý từ dịch vụ Python.',
        ];
    }
}