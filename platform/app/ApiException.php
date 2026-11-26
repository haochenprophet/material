<?php
declare(strict_types=1);

/** API 可映射为 HTTP 状态的请求错误。 */
final class ApiException extends RuntimeException
{
    public function __construct(public readonly int $status, string $message)
    {
        parent::__construct($message);
    }
}
