<?php
declare(strict_types=1);

/**
 * 企业名录领域服务（M04 F05）：参数归一化、结构化错误、结果装饰。
 *
 * 页面/API 只依赖本服务，不直接写 SQL；仓储异常统一转换为结构化错误，
 * 不把 PDO/SQL 细节泄漏给调用方（错误信息固定文案）。
 */
final class EnterpriseDirectoryService
{
    public const DEFAULT_LIMIT = 24;
    public const MAX_LIMIT = 100;

    public function __construct(private readonly PdoEnterpriseDirectoryRepository $directory)
    {
    }

    /** @throws InvalidArgumentException 参数非法 */
    public function directory(array $query): array
    {
        $normalized = $this->validateQuery($query);
        $result = $this->directory->list($normalized, $normalized['cursor'] !== '' ? $normalized['cursor'] : null, $normalized['limit']);
        $items = [];
        foreach ($result['items'] as $row) {
            $items[] = $this->decorate($row);
        }
        return [
            'items' => $items,
            'count' => count($items),
            'next_cursor' => $result['next_cursor'],
            'has_more' => $result['next_cursor'] !== null,
            'limit' => $result['limit'],
            'total' => $this->directory->count($normalized),
            'facets' => $this->directory->facets($normalized),
            'query' => $normalized,
            'source' => 'sc_enterprise',
        ];
    }

    /** 安全列表：任何失败都返回结构化错误，不抛异常。 */
    public function safeDirectory(array $query): array
    {
        try {
            return ['ok' => true, 'data' => $this->directory($query), 'error' => null];
        } catch (InvalidArgumentException $e) {
            return $this->failure('invalid_request', $e->getMessage(), 422);
        } catch (PDOException $e) {
            return $this->failure('directory_unavailable', '企业名录数据暂时不可用，请稍后重试', 503);
        } catch (Throwable $e) {
            return $this->failure('directory_unavailable', '企业名录服务异常，请稍后重试', 503);
        }
    }

    /** @return array<string,mixed>|null */
    public function detail(int $id): ?array
    {
        if ($id <= 0) { throw new InvalidArgumentException('企业 ID 非法'); }
        $row = $this->directory->findById($id, true);
        return $row === null ? null : $this->decorate($row);
    }

    public function safeDetail(int $id): array
    {
        try {
            $row = $this->detail($id);
            if ($row === null) {
                return ['ok' => false, 'data' => null, 'error' => ['code' => 'not_found', 'message' => '企业不存在或未公开', 'status' => 404]];
            }
            return ['ok' => true, 'data' => $row, 'error' => null];
        } catch (InvalidArgumentException $e) {
            return $this->failure('invalid_request', $e->getMessage(), 422);
        } catch (Throwable $e) {
            return $this->failure('directory_unavailable', '企业名录服务异常，请稍后重试', 503);
        }
    }

    public function facets(array $query = []): array
    {
        $normalized = $this->validateQuery($query);
        return $this->directory->facets($normalized);
    }

    public function summary(): array
    {
        return ['summary' => $this->directory->summary(), 'scales' => $this->directory->byScale()];
    }

    /** 批量导入（幂等）。 @throws InvalidArgumentException */
    public function ingest(array $rows): array
    {
        if ($rows === []) { throw new InvalidArgumentException('导入数据不能为空'); }
        if (count($rows) > 500) { throw new InvalidArgumentException('单批最多 500 条'); }
        return $this->directory->upsertBatch($rows);
    }

    /** 单条幂等写入，返回 id 与是否新建。 */
    public function upsert(array $row): array
    {
        $code = trim((string) ($row['code'] ?? ''));
        if ($code === '') { throw new InvalidArgumentException('企业编码不能为空'); }
        $existed = $this->directory->findByCode($code) !== null;
        $id = $this->directory->upsert($row);
        return ['id' => $id, 'created' => !$existed];
    }

    public function safeUpsert(array $row): array
    {
        try {
            return ['ok' => true, 'data' => $this->upsert($row), 'error' => null];
        } catch (InvalidArgumentException $e) {
            return $this->failure('invalid_request', $e->getMessage(), 422);
        } catch (Throwable $e) {
            return $this->failure('directory_unavailable', '企业名录写入暂时不可用，请稍后重试', 503);
        }
    }

    /** 查询参数归一化：裁剪、限制上限、过滤不合法标量。 */
    public function validateQuery(array $query): array
    {
        foreach ($query as $key => $value) {
            if (is_array($value) || is_object($value)) {
                throw new InvalidArgumentException('参数 ' . $key . ' 非法');
            }
        }
        $q = trim((string) ($query['q'] ?? ''));
        if (mb_strlen($q) > 60) { throw new InvalidArgumentException('关键词最长 60 个字符'); }
        $limit = (int) ($query['limit'] ?? self::DEFAULT_LIMIT);
        $limit = max(1, min(self::MAX_LIMIT, $limit));
        $cursor = trim((string) ($query['cursor'] ?? ''));
        if ($cursor !== '' && !preg_match('/^[A-Za-z0-9_-]+$/', $cursor)) {
            throw new InvalidArgumentException('游标非法');
        }
        return [
            'q' => $q,
            'type' => trim((string) ($query['type'] ?? '')),
            'industry' => trim((string) ($query['industry'] ?? '')),
            'region' => trim((string) ($query['region'] ?? '')),
            'scale' => trim((string) ($query['scale'] ?? '')),
            'status' => trim((string) ($query['status'] ?? 'active')),
            'cursor' => $cursor,
            'limit' => $limit,
        ];
    }

    /** @return array<string,mixed> */
    private function decorate(array $row): array
    {
        $id = (int) ($row['id'] ?? 0);
        $summary = (string) ($row['public_summary'] ?? '');
        $row['id'] = $id;
        $row['url'] = '/enterprises/' . $id;
        $row['type_label'] = match ((string) ($row['enterprise_type'] ?? '')) {
            'buyer' => '买家',
            'seller' => '卖家',
            'both' => '买卖一体',
            default => '企业',
        };
        $row['scale_label'] = match ((string) ($row['scale'] ?? '')) {
            'micro' => '微型',
            'small' => '小型',
            'medium' => '中型',
            'large' => '大型',
            'key' => '重点',
            default => '未标注',
        };
        $row['summary_short'] = mb_strlen($summary) > 80 ? mb_substr($summary, 0, 80) . '…' : $summary;
        $row['is_active'] = (string) ($row['status'] ?? '') === 'active';
        return $row;
    }

    /** @return array{ok:false,data:null,error:array{code:string,message:string,status:int}} */
    private function failure(string $code, string $message, int $status): array
    {
        return ['ok' => false, 'data' => null, 'error' => ['code' => $code, 'message' => $message, 'status' => $status]];
    }

    /** 结构化错误目录（页面/API/文档共用）。 */
    public static function errorCatalog(): array
    {
        return [
            'invalid_request' => ['status' => 422, 'message' => '请求参数非法'],
            'not_found' => ['status' => 404, 'message' => '企业不存在或未公开'],
            'directory_unavailable' => ['status' => 503, 'message' => '企业名录服务暂不可用'],
        ];
    }

    public static function rules(): array
    {
        return [
            '页面/API 只调用领域服务，SQL 仅存在于仓储层',
            '错误返回 {code,message,status} 结构，不泄漏 SQL/堆栈',
            '列表 limit 1–100（默认 24），游标只接受 base64url 字符集',
            '写入以 code 幂等，批量上线 500 条/批',
        ];
    }
}
