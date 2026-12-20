<?php

declare(strict_types=1);

namespace App;

use CURLFile;

class PythonServiceClient
{
    private string $baseUrl;
    private int $timeout;
    private int $convertTimeout;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) Config::get('PYTHON_SERVICE_URL', 'http://127.0.0.1:8000'), '/');
        $this->timeout = (int) Config::get('PYTHON_TIMEOUT_SECONDS', 15);
        $this->convertTimeout = max(30, (int) Config::get('PYTHON_CONVERT_TIMEOUT_SECONDS', 30));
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

        $safeTopK = max(1, min(50, $topK));
        $mime = $this->detectMimeType($audioFilePath);
        $postFields = [
            'file'  => new CURLFile($audioFilePath, $mime, basename($audioFilePath)),
            'top_k' => (string) $safeTopK,
        ];

        return $this->request('POST', '/analyze', $postFields, false, $this->timeout);
    }

    public function convert(string $audioFilePath, string $targetFamily, string $responseFormat = 'json'): array
    {
        if (!file_exists($audioFilePath)) {
            return [
                'ok' => false,
                'http_code' => 400,
                'error_code' => 'FILE_NOT_FOUND',
                'message' => 'Không tìm thấy tệp âm thanh giai điệu trên máy chủ PHP.',
            ];
        }

        $format = strtolower(trim($responseFormat));
        $mime = $this->detectMimeType($audioFilePath);
        $postFields = [
            'file'            => new CURLFile($audioFilePath, $mime, basename($audioFilePath)),
            'target_family'   => strtolower(trim($targetFamily)),
            'response_format' => $format,
        ];

        return $this->request(
            'POST',
            '/convert',
            $postFields,
            false,
            $this->convertTimeout,
            $format === 'wav'
        );
    }

    public function rebuildIndex(array $publishedSamples): array
    {
        $payload = json_encode(['samples' => $publishedSamples], JSON_UNESCAPED_SLASHES);
        return $this->request('POST', '/index/rebuild', $payload, true, max(60, $this->timeout));
    }

    private function detectMimeType(string $filePath): string
    {
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        $fallbackMime = match ($ext) {
            'mp3'   => 'audio/mpeg',
            'ogg'   => 'audio/ogg',
            'flac'  => 'audio/flac',
            default => 'audio/wav',
        };

        if (function_exists('mime_content_type')) {
            $detected = @mime_content_type($filePath);
            if (is_string($detected) && $detected !== '') {
                return $detected;
            }
        }

        return $fallbackMime;
    }

    private function request(
        string $method,
        string $endpoint,
        mixed $body = null,
        bool $isJson = false,
        ?int $timeoutSeconds = null,
        bool $expectBinary = false
    ): array {
        $ch = curl_init($this->baseUrl . $endpoint);
        $headers = [$expectBinary ? 'Accept: audio/wav, application/json' : 'Accept: application/json'];
        $responseHeaders = [];

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            if ($isJson) {
                $headers[] = 'Content-Type: application/json';
            }
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeoutSeconds ?? $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $headerLine) use (&$responseHeaders): int {
                $len = strlen($headerLine);
                $trimmed = trim($headerLine);
                if ($trimmed === '') {
                    return $len;
                }
                if (preg_match('#^HTTP/\S+\s+\d+#i', $trimmed)) {
                    $responseHeaders = [];
                    return $len;
                }
                $parts = explode(':', $trimmed, 2);
                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return $len;
            },
        ]);

        $rawResponse = curl_exec($ch);
        $curlErrNo   = curl_errno($ch);
        $curlError   = curl_error($ch);
        $httpCode    = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $contentType = strtolower((string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE));
        curl_close($ch);

        if ($curlErrNo !== 0) {
            return [
                'ok'         => false,
                'http_code'  => 503,
                'error_code' => $curlErrNo === CURLE_OPERATION_TIMEDOUT ? 'PYTHON_TIMEOUT' : 'PYTHON_UNAVAILABLE',
                'message'    => 'Dịch vụ phân tích Python không phản hồi hoặc hết thời gian chờ: ' . $curlError,
            ];
        }

        if ($httpCode >= 200 && $httpCode < 300) {
            if ($expectBinary || str_contains($contentType, 'audio/wav')) {
                return [
                    'ok'        => true,
                    'http_code' => $httpCode,
                    'raw_body'  => (string) $rawResponse,
                    'headers'   => $responseHeaders,
                ];
            }

            $decoded = json_decode((string) $rawResponse, true);
            return [
                'ok'        => true,
                'http_code' => $httpCode,
                'data'      => is_array($decoded) ? $decoded : [],
                'headers'   => $responseHeaders,
            ];
        }

        $decoded = json_decode((string) $rawResponse, true);
        $decodedArr = is_array($decoded) ? $decoded : [];
        $fallbackMessage = 'Lỗi xử lý từ dịch vụ Python.';
        if (isset($decodedArr['detail']) && is_string($decodedArr['detail'])) {
            $fallbackMessage = $decodedArr['detail'];
        } elseif (isset($decodedArr['detail']) && is_array($decodedArr['detail'])) {
            $fallbackMessage = 'Tham số gửi sang dịch vụ Python không hợp lệ.';
        }

        return [
            'ok'         => false,
            'http_code'  => $httpCode,
            'error_code' => $decodedArr['error_code'] ?? 'PYTHON_ERROR',
            'message'    => $decodedArr['message'] ?? $fallbackMessage,
        ];
    }
}