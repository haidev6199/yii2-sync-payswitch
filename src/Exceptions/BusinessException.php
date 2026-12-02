<?php

namespace Haidev6199\PaySwitch\Exceptions;

/**
 * Lỗi nghiệp vụ PaySwitch: body có code khác 0/"200" (kể cả khi HTTP 200), hoặc HTTP 4xx/5xx có code + message.
 */
class BusinessException extends PaySwitchException
{
    /** @var string */
    private $errorCode;
    /** @var int */
    private $httpStatus;
    /** @var string|null */
    private $rawBody;
    /** @var array<mixed> */
    private $errorDetails;

    /**
     * @param array<mixed> $errorDetails chi tiết lỗi theo field từ body (errorDetails)
     */
    public function __construct(
        string $message,
        string $errorCode,
        int $httpStatus,
        ?string $rawBody = null,
        ?\Throwable $previous = null,
        array $errorDetails = []
    ) {
        parent::__construct($message, 0, $previous);
        $this->errorCode = $errorCode;
        $this->httpStatus = $httpStatus;
        $this->rawBody = $rawBody;
        $this->errorDetails = $errorDetails;
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }

    public function getRawBody(): ?string
    {
        return $this->rawBody;
    }

    /**
     * Chi tiết lỗi server trả về trong `errorDetails` (thường là field => thông báo khi HTTP 400).
     * Mảng rỗng nếu server không gửi.
     *
     * @return array<mixed>
     */
    public function getErrorDetails(): array
    {
        return $this->errorDetails;
    }
}
