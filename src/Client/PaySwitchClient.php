<?php

namespace Haidev6199\PaySwitch\Client;

use Haidev6199\PaySwitch\Client\Transport\Yii2HttpTransport;
use Haidev6199\PaySwitch\Config\PaySwitchConfig;
use Haidev6199\PaySwitch\Contracts\HttpTransportInterface;
use Haidev6199\PaySwitch\Endpoints;
use Haidev6199\PaySwitch\Exceptions\BusinessException;
use Haidev6199\PaySwitch\Exceptions\ConnectionException;
use Haidev6199\PaySwitch\Exceptions\HttpException;
use Haidev6199\PaySwitch\Exceptions\InvalidResponseException;
use Haidev6199\PaySwitch\Exceptions\TimeoutException;
use Haidev6199\PaySwitch\Exceptions\ValidationException;
use Haidev6199\PaySwitch\Response\ApiResponse;
use Haidev6199\PaySwitch\Validator;

/**
 * Client nghiệp vụ PaySwitch. Mọi method nhận mảng tham số (key = tên field API, * = bắt buộc)
 * và trả ApiResponse hoặc ném exception. Danh sách field/rule: Endpoints.
 *
 * Quy tắc thành công: HTTP 2xx và body có code = 0 (server thật) hoặc "200" (Postman collection cũ).
 * Retry: chỉ endpoint chỉ đọc (get-*) và chỉ khi lỗi kết nối/timeout, tối đa 1 lần.
 */
final class PaySwitchClient
{
    /** Mã code trong body được coi là thành công. Server UAT trả 0; giữ "200" để tương thích. */
    public const SUCCESS_CODES = ['0', '200'];
    public const PATH_HOME = '/';
    public const PATH_HEALTHCHECK = '/healthcheck';
    public const PATH_API_DOCS = '/api-docs';

    /** @var PaySwitchConfig */
    private $config;
    /** @var HttpTransportInterface */
    private $transport;

    public function __construct(PaySwitchConfig $config, ?HttpTransportInterface $transport = null)
    {
        $this->config = $config;
        $this->transport = $transport ?: new Yii2HttpTransport($config);
    }

    /**
     * Gọi một API theo tên khai báo trong Endpoints (ví dụ 'getMerchant') với mảng tham số.
     *
     * @param array<string, mixed> $params
     *
     * @throws ValidationException|BusinessException|HttpException|InvalidResponseException|ConnectionException|TimeoutException
     */
    public function call(string $endpoint, array $params = []): ApiResponse
    {
        $definition = Endpoints::get($endpoint);
        $payload = Validator::payload($endpoint, $params);
        $url = $this->config->url($definition['path']);

        $raw = $this->withRetry(
            function () use ($url, $payload): array {
                return $this->transport->post($url, $payload);
            },
            $definition['readOnly']
        );

        return $this->parseJsonResponse($raw['status'], $raw['body']);
    }

    // ---- Merchant ----

    /**
     * @param array $params username*, password*, merchantName*, shortName*, city*, ward*, address*, email, phone (10 số)
     */
    public function addMerchant(array $params): ApiResponse
    {
        return $this->call(__FUNCTION__, $params);
    }

    /**
     * @param array $params merchantId*
     */
    public function getMerchant(array $params): ApiResponse
    {
        return $this->call(__FUNCTION__, $params);
    }

    /**
     * @param array $params merchantId*, merchantName*, email, phone (10 số), city, ward, address
     */
    public function updateMerchant(array $params): ApiResponse
    {
        return $this->call(__FUNCTION__, $params);
    }

    /**
     * @param array $params name*, description, status (ACTIVE|PENDING|SUSPENDED)
     */
    public function addAcquirer(array $params): ApiResponse
    {
        return $this->call(__FUNCTION__, $params);
    }

    /**
     * @param array $params name*
     */
    public function getAcquirer(array $params): ApiResponse
    {
        return $this->call(__FUNCTION__, $params);
    }

    // ---- Reader ----

    /**
     * @param array $params serialNumber*, status* (ACTIVE|PENDING|SUSPENDED), readerType*, merchantId*
     */
    public function addReader(array $params): ApiResponse
    {
        return $this->call(__FUNCTION__, $params);
    }

    /**
     * @param array $params serialNumber*
     */
    public function getReader(array $params): ApiResponse
    {
        return $this->call(__FUNCTION__, $params);
    }

    /**
     * @param array $params serialNumber HOẶC allReaders=true (đúng một trong hai), configType (EMV_CONFIG|CAPK)
     */
    public function resetConfigFlags(array $params): ApiResponse
    {
        return $this->call(__FUNCTION__, $params);
    }

    // ---- MID / TID ----

    /**
     * @param array $params sysTid*, sysMid*, pin* (6-8 số), merchantId*, address (≤255), acquirerTid, acquirerMid, acquirer (bắt buộc khi có acquirerTid), currency (ISO 4217)
     */
    public function addSysTid(array $params): ApiResponse
    {
        return $this->call(__FUNCTION__, $params);
    }

    /**
     * @param array $params sysTid*, tid*, mid*, acquirer*, status* (ACTIVE|PENDING|SUSPENDED), currency (ISO 4217)
     */
    public function addAcquirerTid(array $params): ApiResponse
    {
        return $this->call(__FUNCTION__, $params);
    }

    /**
     * @param array $params tid*, acquirer*
     */
    public function getAcquirerTid(array $params): ApiResponse
    {
        return $this->call(__FUNCTION__, $params);
    }

    /**
     * @param array $params sysTid*
     */
    public function getSysTid(array $params): ApiResponse
    {
        return $this->call(__FUNCTION__, $params);
    }

    /**
     * @param array $params sysTid*, newPin* (6-8 số)
     */
    public function changeSysTidPin(array $params): ApiResponse
    {
        return $this->call(__FUNCTION__, $params);
    }

    /**
     * @param array $params sysTid*, status* (ACTIVE|PENDING|SUSPENDED)
     */
    public function updateSysTidStatus(array $params): ApiResponse
    {
        return $this->call(__FUNCTION__, $params);
    }

    // ---- Health (không dùng JSON envelope) ----

    /**
     * GET /, data = chuỗi trả về.
     */
    public function home(): ApiResponse
    {
        return $this->health(self::PATH_HOME);
    }

    /**
     * GET /healthcheck, data = chuỗi trả về.
     */
    public function healthCheck(): ApiResponse
    {
        return $this->health(self::PATH_HEALTHCHECK);
    }

    /**
     * GET /api-docs (chỉ bật ở profile local/dev phía server).
     */
    public function apiDocs(): ApiResponse
    {
        return $this->health(self::PATH_API_DOCS);
    }

    private function health(string $path): ApiResponse
    {
        $url = $this->config->url($path);
        $raw = $this->withRetry(
            function () use ($url): array {
                return $this->transport->get($url);
            },
            true
        );

        if (!self::isSuccessStatus($raw['status'])) {
            throw new HttpException(sprintf('PaySwitch trả về HTTP %d.', $raw['status']), $raw['status'], $raw['body']);
        }

        return new ApiResponse(true, $raw['status'], null, null, $raw['body']);
    }

    /**
     * @param callable $operation trả về ['status' => int, 'body' => string]
     *
     * @throws ConnectionException|TimeoutException
     */
    private function withRetry(callable $operation, bool $isReadOnly): array
    {
        $maxAttempts = ($isReadOnly && $this->config->isRetryReadOperations()) ? 2 : 1;
        $attempt = 0;

        while (true) {
            $attempt++;
            try {
                return $operation();
            } catch (ConnectionException | TimeoutException $e) {
                if ($attempt >= $maxAttempts) {
                    throw $e;
                }
            }
        }
    }

    /**
     * @throws BusinessException|HttpException|InvalidResponseException
     */
    private function parseJsonResponse(int $status, string $body): ApiResponse
    {
        $decoded = json_decode($body, true);
        $isSuccess = self::isSuccessStatus($status);

        if (!is_array($decoded)) {
            if ($isSuccess) {
                throw new InvalidResponseException('Phản hồi PaySwitch không phải JSON hợp lệ.', $status, $body);
            }

            throw new HttpException(sprintf('PaySwitch trả về HTTP %d.', $status), $status, $body);
        }

        if (!array_key_exists('code', $decoded) || !array_key_exists('message', $decoded)) {
            if ($isSuccess) {
                throw new InvalidResponseException('Phản hồi PaySwitch thiếu code hoặc message.', $status, $body);
            }

            throw new HttpException(sprintf('PaySwitch trả về HTTP %d.', $status), $status, $body);
        }

        $code = (string) $decoded['code'];
        $message = (string) $decoded['message'];

        if ($isSuccess && in_array($code, self::SUCCESS_CODES, true)) {
            return new ApiResponse(true, $status, null, null, $decoded);
        }

        throw new BusinessException(
            $message !== '' ? $message : 'PaySwitch trả về lỗi nghiệp vụ.',
            $code,
            $status,
            $body,
            null,
            isset($decoded['errorDetails']) && is_array($decoded['errorDetails']) ? $decoded['errorDetails'] : []
        );
    }

    private static function isSuccessStatus(int $status): bool
    {
        return $status >= 200 && $status < 300;
    }
}
