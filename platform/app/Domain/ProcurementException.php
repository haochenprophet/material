<?php
declare(strict_types=1);

/**
 * 采购域结构化异常（M05 F01/F02/F03）：把领域层失败原因变成 code + message + HTTP 状态。
 *
 * 领域服务（PurchaseRequirementService / RfqQuoteService / PriceComparisonService）只抛本异常
 * 或 InvalidArgumentException；仓储的 PDOException 一律被转成 procurement_unavailable，
 * 页面与 API 永远看不到 SQL 片段（验收要求：领域服务无 SQL 泄漏到页面）。
 */
final class ProcurementException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 422
    ) {
        parent::__construct($message);
    }

    public static function invalid(string $message): self
    {
        return new self('invalid_request', $message, 422);
    }

    public static function notFound(string $message): self
    {
        return new self('procurement_not_found', $message, 404);
    }

    public static function conflict(string $message): self
    {
        return new self('procurement_conflict', $message, 409);
    }

    public static function unavailable(string $message): self
    {
        return new self('procurement_unavailable', $message, 503);
    }
}
