<?php
declare(strict_types=1);

/**
 * 企业/物料搜索索引导出器（纯数组，无数据库，无外部服务）。
 *
 * 负责把 sc_enterprise / material / sc_material 记录映射为统一的搜索文档，
 * 并提供字段校验与截断、增量游标、批量导出、去重、稳定排序、删除标记
 * （tombstone）以及 OpenSearch / MySQL FULLTEXT 的适配边界说明。
 *
 * 边界：
 * 1. 不连接数据库，不读取全局状态；输入是调用方只读查询出的纯数组。
 * 2. 不调用 OpenSearch / HTTP / 任何外部服务；只产出文档载荷与元数据。
 * 3. 不执行数据库写入或删除；tombstone 只是“删除标记文档”，业务行由调用方按
 *    数据库删除策略人工处理。
 * 4. 时间统一规范化为 `Y-m-d H:i:s.u`（含微秒），可直接按字符串比较排序。
 *
 * 用法：
 *   $indexer = new EnterpriseSearchIndexer(100);
 *   $doc = $indexer->enterpriseDocument($ScEnterpriseRow);
 *   $page = $indexer->exportBatch($rows, $cursor, 100);
 *   $all = $indexer->exportAll($rows);
 *   $plan = $indexer->rebuildPlan('enterprise_material_v1', $all['documents']);
 *
 * 其中 $rows 的元素形如：
 *   ['source' => 'enterprise', 'record' => $ScEnterpriseRow]
 *   ['source' => 'material', 'record' => $MaterialOrScMaterialRow]
 */
final class EnterpriseSearchIndexer
{
    public const SCHEMA_VERSION = 1;
    public const CURSOR_VERSION = 1;

    public const SOURCE_ENTERPRISE = 'enterprise';
    public const SOURCE_MATERIAL = 'material';

    /** @var list<string> */
    public const SOURCES = [self::SOURCE_ENTERPRISE, self::SOURCE_MATERIAL];

    /** 文档 type 字段允许值（即来源类型）。 @var list<string> */
    public const DOC_TYPES = [self::SOURCE_ENTERPRISE, self::SOURCE_MATERIAL];

    public const MAX_BATCH_SIZE = 500;
    public const DEFAULT_BATCH_SIZE = 100;

    /** 与 sc_enterprise.name / material.name 对齐，超出截断。 */
    public const MAX_NAME_LENGTH = 200;
    /** 与既有 material.code VARCHAR(64) 对齐；sc_material.part_no 同样按 64 截断。 */
    public const MAX_CODE_LENGTH = 64;
    public const MAX_STATUS_LENGTH = 32;
    public const MAX_TAG_LENGTH = 32;
    public const MAX_TAGS = 16;
    public const MAX_ID_LENGTH = 160;

    /** 文档 / 游标排序键的时间格式（微秒精度，字符串可直接比较）。 */
    public const TIMESTAMP_FORMAT = 'Y-m-d H:i:s.u';
    public const CURSOR_PREFIX = 'v1.';

    public const STATUS_DELETED = 'deleted';

    /** @var list<string> sc_enterprise.enterprise_type 枚举 */
    public const ENTERPRISE_TYPES = ['buyer', 'seller', 'both'];

    /** @var list<string> sc_enterprise.status 枚举（closed 不是删除标记） */
    public const ENTERPRISE_STATUSES = ['pending', 'active', 'paused', 'closed'];

    private int $batchSize;

    public function __construct(int $batchSize = self::DEFAULT_BATCH_SIZE)
    {
        if ($batchSize < 1 || $batchSize > self::MAX_BATCH_SIZE) {
            throw new InvalidArgumentException(
                '批量大小必须在 1-' . self::MAX_BATCH_SIZE . ' 之间'
            );
        }
        $this->batchSize = $batchSize;
    }

    public function batchSize(): int
    {
        return $this->batchSize;
    }

    // ------------------------------------------------------------------ 文档映射

    /**
     * 按来源映射单条记录；deleted_at / deleted 存在时自动生成墓碑文档。
     *
     * @param array<string, mixed> $record
     * @return array<string, mixed>
     */
    public function map(string $source, array $record): array
    {
        $source = strtolower(trim($source));
        return match ($source) {
            self::SOURCE_ENTERPRISE => $this->enterpriseDocument($record),
            self::SOURCE_MATERIAL => $this->materialDocument($record),
            default => throw new InvalidArgumentException("未知索引来源: {$source}"),
        };
    }

    /**
     * 企业记录 → 搜索文档。字段来源见 columnMapping('enterprise')。
     *
     * @param array<string, mixed> $record
     * @return array<string, mixed>
     */
    public function enterpriseDocument(array $record): array
    {
        if ($this->isTombstoned($record)) {
            return $this->tombstone(self::SOURCE_ENTERPRISE, $record);
        }

        $sourceId = self::normalizeSourceId($record['id'] ?? null, '企业');
        $name = self::normalizeText(
            $record['name'] ?? null,
            '企业名称',
            self::MAX_NAME_LENGTH,
            true
        );
        $code = self::normalizeText(
            $record['code'] ?? null,
            '企业编码',
            self::MAX_CODE_LENGTH,
            true
        );
        $type = self::normalizeEnterpriseType($record['enterprise_type'] ?? null);
        $status = self::normalizeToken(
            $record['status'] ?? 'pending',
            '企业状态',
            self::MAX_STATUS_LENGTH
        );
        $updatedAt = self::normalizeTimestamp(
            $record['updated_at'] ?? null,
            '企业更新时间'
        );
        $tags = $this->normalizeTags($record['tags'] ?? [], [
            $type,
            $record['industry'] ?? null,
            $record['region'] ?? null,
            $record['scale'] ?? null,
            $record['credit_level'] ?? null,
        ]);

        return [
            'id' => self::documentId(self::SOURCE_ENTERPRISE, $sourceId),
            'source_id' => $sourceId,
            'name' => $name,
            'code' => $code,
            'type' => self::SOURCE_ENTERPRISE,
            'status' => $status,
            'tags' => $tags,
            'updated_at' => $updatedAt,
            'deleted' => false,
        ];
    }

    /**
     * 物料记录 → 搜索文档。兼容旧 material 与 sc_material：
     * code 依次回退 code → part_number → part_no → barcode；
     * status 依次回退 status → lifecycle_status → lifecycle。
     *
     * @param array<string, mixed> $record
     * @return array<string, mixed>
     */
    public function materialDocument(array $record): array
    {
        if ($this->isTombstoned($record)) {
            return $this->tombstone(self::SOURCE_MATERIAL, $record);
        }

        $sourceId = self::normalizeSourceId($record['id'] ?? null, '物料');
        $name = self::normalizeText(
            $record['name'] ?? null,
            '物料名称',
            self::MAX_NAME_LENGTH,
            true
        );
        $rawCode = self::firstNonEmpty($record, ['code', 'part_number', 'part_no', 'barcode']);
        if ($rawCode === null) {
            throw new InvalidArgumentException('物料编码/料号不能为空');
        }
        $code = self::normalizeText($rawCode, '物料编码', self::MAX_CODE_LENGTH, true);

        $rawStatus = self::firstNonEmpty($record, ['status', 'lifecycle_status', 'lifecycle'])
            ?? 'unknown';
        $status = self::normalizeToken($rawStatus, '物料状态', self::MAX_STATUS_LENGTH);
        $updatedAt = self::normalizeTimestamp(
            $record['updated_at'] ?? null,
            '物料更新时间'
        );
        $tags = $this->normalizeTags($record['tags'] ?? [], [
            $record['category'] ?? null,
            $record['brand'] ?? null,
            $record['category_key'] ?? null,
        ]);

        return [
            'id' => self::documentId(self::SOURCE_MATERIAL, $sourceId),
            'source_id' => $sourceId,
            'name' => $name,
            'code' => $code,
            'type' => self::SOURCE_MATERIAL,
            'status' => $status,
            'tags' => $tags,
            'updated_at' => $updatedAt,
            'deleted' => false,
        ];
    }

    /**
     * 生成删除标记文档（tombstone）。只带定位与时间字段，便于适配器执行
     * delete 或 soft-delete；不包含原始名称/编码等内容。
     *
     * @param array<string, mixed> $record
     * @return array<string, mixed>
     */
    public function tombstone(string $source, array $record): array
    {
        $source = self::normalizeSource($source);
        $sourceId = self::normalizeSourceId($record['id'] ?? null, '删除记录');

        $deletedAt = $record['deleted_at'] ?? null;
        if ($deletedAt === null || (is_string($deletedAt) && trim($deletedAt) === '')) {
            $deletedAt = $record['updated_at'] ?? null;
        }
        $updatedAt = self::normalizeTimestamp($deletedAt, '删除时间');

        return [
            'id' => self::documentId($source, $sourceId),
            'source_id' => $sourceId,
            'name' => '',
            'code' => '',
            'type' => $source,
            'status' => self::STATUS_DELETED,
            'tags' => [],
            'updated_at' => $updatedAt,
            'deleted' => true,
        ];
    }

    /**
     * 是否应生成墓碑：deleted 标记或非空 deleted_at。
     * 注意：企业 status=closed 是业务状态，不是删除。
     *
     * @param array<string, mixed> $record
     */
    public function isTombstoned(array $record): bool
    {
        foreach (['deleted', '_deleted'] as $flagField) {
            if (!array_key_exists($flagField, $record)) {
                continue;
            }
            $flag = $record[$flagField];
            if ($flag === true || $flag === 1) {
                return true;
            }
            if (is_string($flag) && in_array(strtolower(trim($flag)), ['1', 'true', 'yes'], true)) {
                return true;
            }
        }

        if (array_key_exists('deleted_at', $record)) {
            $deletedAt = $record['deleted_at'];
            if ($deletedAt !== null && (!is_string($deletedAt) || trim($deletedAt) !== '')) {
                return true;
            }
        }

        return false;
    }

    // -------------------------------------------------------------- 去重 / 排序

    /**
     * 按文档 id 去重：保留 updated_at 最新的一条；时间相同则后出现的胜出。
     * 返回顺序按首次出现位置，最终导出前请再调用 sortDocuments()。
     *
     * @param list<array<string, mixed>> $documents
     * @return list<array<string, mixed>>
     */
    public function dedupe(array $documents): array
    {
        /** @var array<string, array<string, mixed>> $byId */
        $byId = [];
        /** @var list<string> $order */
        $order = [];

        foreach ($documents as $document) {
            self::assertDocument($document);
            $id = $document['id'];
            if (!isset($byId[$id])) {
                $order[] = $id;
                $byId[$id] = $document;
                continue;
            }
            if (strcmp($document['updated_at'], $byId[$id]['updated_at']) >= 0) {
                $byId[$id] = $document;
            }
        }

        $out = [];
        foreach ($order as $id) {
            $out[] = $byId[$id];
        }
        return $out;
    }

    /**
     * 稳定排序：updated_at 升序，其次 id 升序；完全相同时保持输入顺序。
     *
     * @param list<array<string, mixed>> $documents
     * @return list<array<string, mixed>>
     */
    public function sortDocuments(array $documents): array
    {
        $indexed = [];
        foreach ($documents as $sequence => $document) {
            self::assertDocument($document);
            $indexed[] = ['document' => $document, 'sequence' => $sequence];
        }

        usort($indexed, static function (array $a, array $b): int {
            $cmp = strcmp($a['document']['updated_at'], $b['document']['updated_at']);
            if ($cmp !== 0) {
                return $cmp;
            }
            $cmp = strcmp($a['document']['id'], $b['document']['id']);
            if ($cmp !== 0) {
                return $cmp;
            }
            return $a['sequence'] <=> $b['sequence'];
        });

        return array_map(static fn (array $item): array => $item['document'], $indexed);
    }

    // ---------------------------------------------------------------- 批量 / 游标

    /**
     * 增量批量导出。步骤：映射 → 去重 → 按游标过滤 → 稳定排序 → 截取 limit。
     *
     * @param list<array{source:string, record:array<string, mixed>}> $rows
     * @return array{
     *   schema_version:int,
     *   batch_size:int,
     *   documents:list<array<string, mixed>>,
     *   count:int,
     *   scanned:int,
     *   unique:int,
     *   duplicates_removed:int,
     *   skipped_before_cursor:int,
     *   has_more:bool,
     *   next_cursor:?string
     * }
     */
    public function exportBatch(array $rows, ?string $cursor = null, ?int $limit = null): array
    {
        $limit ??= $this->batchSize;
        if ($limit < 1 || $limit > self::MAX_BATCH_SIZE) {
            throw new InvalidArgumentException(
                '批量大小必须在 1-' . self::MAX_BATCH_SIZE . ' 之间'
            );
        }

        $cursorKey = $cursor !== null ? $this->decodeCursor($cursor) : null;
        $mapped = $this->mapRows($rows);
        $unique = $this->dedupe($mapped);

        $skipped = 0;
        $afterCursor = [];
        foreach ($unique as $document) {
            if ($cursorKey !== null
                && self::comparePosition(
                    $document['updated_at'],
                    $document['id'],
                    $cursorKey['updated_at'],
                    $cursorKey['id']
                ) <= 0
            ) {
                $skipped++;
                continue;
            }
            $afterCursor[] = $document;
        }

        $sorted = $this->sortDocuments($afterCursor);
        $hasMore = count($sorted) > $limit;
        $page = $hasMore ? array_slice($sorted, 0, $limit) : $sorted;
        $nextCursor = null;
        if ($hasMore && $page !== []) {
            $nextCursor = $this->encodeCursor($page[count($page) - 1]);
        }

        return [
            'schema_version' => self::SCHEMA_VERSION,
            'batch_size' => $limit,
            'documents' => $page,
            'count' => count($page),
            'scanned' => count($rows),
            'unique' => count($unique),
            'duplicates_removed' => count($rows) - count($unique),
            'skipped_before_cursor' => $skipped,
            'has_more' => $hasMore,
            'next_cursor' => $nextCursor,
        ];
    }

    /**
     * 全量导出（重建/回填用）：映射 → 去重 → 稳定排序 → 统计 + 校验和。
     * 不包含游标过滤。
     *
     * @param list<array{source:string, record:array<string, mixed>}> $rows
     * @return array{
     *   schema_version:int,
     *   documents:list<array<string, mixed>>,
     *   count:int,
     *   duplicates_removed:int,
     *   tombstones:int,
     *   checksum:string
     * }
     */
    public function exportAll(array $rows): array
    {
        $mapped = $this->mapRows($rows);
        $unique = $this->dedupe($mapped);
        $sorted = $this->sortDocuments($unique);
        $tombstones = 0;
        foreach ($sorted as $document) {
            if ($document['deleted'] === true) {
                $tombstones++;
            }
        }

        return [
            'schema_version' => self::SCHEMA_VERSION,
            'documents' => $sorted,
            'count' => count($sorted),
            'duplicates_removed' => count($rows) - count($unique),
            'tombstones' => $tombstones,
            'checksum' => $this->checksum($sorted),
        ];
    }

    /**
     * 文档校验和：sha256(JSON(规范化字段))。相同文档集合 + 相同顺序 → 相同校验和。
     *
     * @param list<array<string, mixed>> $documents
     */
    public function checksum(array $documents): string
    {
        $canonical = [];
        foreach ($documents as $document) {
            self::assertDocument($document);
            $canonical[] = [
                'id' => $document['id'],
                'source_id' => $document['source_id'],
                'name' => $document['name'],
                'code' => $document['code'],
                'type' => $document['type'],
                'status' => $document['status'],
                'tags' => array_values(array_map('strval', $document['tags'])),
                'updated_at' => $document['updated_at'],
                'deleted' => $document['deleted'],
            ];
        }

        return hash('sha256', json_encode(
            $canonical,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        ));
    }

    /**
     * 文档位置 → 不透明游标（base64url JSON）。
     *
     * @param array<string, mixed> $document
     */
    public function encodeCursor(array $document): string
    {
        self::assertDocument($document);
        $payload = json_encode([
            'v' => self::CURSOR_VERSION,
            'u' => $document['updated_at'],
            'i' => $document['id'],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return self::CURSOR_PREFIX . rtrim(strtr(base64_encode($payload), '+/', '-_'), '=');
    }

    /**
     * @return array{version:int, updated_at:string, id:string}
     */
    public function decodeCursor(string $cursor): array
    {
        $cursor = trim($cursor);
        if (!str_starts_with($cursor, self::CURSOR_PREFIX)) {
            throw new InvalidArgumentException('游标版本/前缀非法');
        }

        $encoded = substr($cursor, strlen(self::CURSOR_PREFIX));
        if ($encoded === '' || preg_match('/^[A-Za-z0-9_-]+$/', $encoded) !== 1) {
            throw new InvalidArgumentException('游标编码非法');
        }

        $json = base64_decode(strtr($encoded, '-_', '+/'), true);
        if ($json === false) {
            throw new InvalidArgumentException('游标 base64 非法');
        }

        try {
            $data = json_decode($json, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidArgumentException('游标载荷非法', 0, $e);
        }

        if (!is_array($data)
            || ($data['v'] ?? null) !== self::CURSOR_VERSION
            || !is_string($data['u'] ?? null)
            || !is_string($data['i'] ?? null)
            || $data['i'] === ''
            || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\.\d{6}$/', $data['u']) !== 1
        ) {
            throw new InvalidArgumentException('游标字段非法');
        }

        return [
            'version' => self::CURSOR_VERSION,
            'updated_at' => $data['u'],
            'id' => $data['i'],
        ];
    }

    // ---------------------------------------------------------------- 重建计划

    /**
     * 全量重建计划（只描述步骤，不执行、不调用外部服务、不删业务数据）。
     *
     * @param list<array<string, mixed>> $documents
     * @return array<string, mixed>
     */
    public function rebuildPlan(string $indexName, array $documents): array
    {
        $indexName = strtolower(trim($indexName));
        if ($indexName === '' || preg_match('/^[a-z][a-z0-9_-]{2,63}$/', $indexName) !== 1) {
            throw new InvalidArgumentException("索引名非法: {$indexName}");
        }

        $sorted = $this->sortDocuments($this->dedupe($documents));
        $count = count($sorted);
        $tombstones = 0;
        foreach ($sorted as $document) {
            if ($document['deleted'] === true) {
                $tombstones++;
            }
        }
        $checksum = $this->checksum($sorted);
        $stagingIndex = $indexName . '-rebuild';
        $searchAlias = $indexName . '-search';
        $writeAlias = $indexName . '-write';

        return [
            'index' => $indexName,
            'staging_index' => $stagingIndex,
            'aliases' => [
                'write' => $writeAlias,
                'search' => $searchAlias,
            ],
            'schema_version' => self::SCHEMA_VERSION,
            'batch_size' => $this->batchSize,
            'document_count' => $count,
            'tombstone_count' => $tombstones,
            'checksum' => $checksum,
            'executed' => false,
            'deletes_database_rows' => false,
            'calls_external_service' => false,
            'steps' => [
                [
                    'step' => 1,
                    'action' => 'create_staging_index',
                    'target' => $stagingIndex,
                    'detail' => '按 schema() 建索引；重建期间关闭 refresh',
                ],
                [
                    'step' => 2,
                    'action' => 'bulk_index',
                    'target' => $stagingIndex,
                    'batch_size' => $this->batchSize,
                    'expected_documents' => $count,
                    'detail' => '由调用方只读导出并分批写入；本类只产出文档',
                ],
                [
                    'step' => 3,
                    'action' => 'verify',
                    'target' => $stagingIndex,
                    'expected_count' => $count,
                    'expected_checksum' => $checksum,
                    'detail' => '数量 + checksum 双校验，失败则停止切换',
                ],
                [
                    'step' => 4,
                    'action' => 'switch_alias',
                    'target' => $searchAlias,
                    'detail' => '原子切换读别名；旧索引保留用于回滚',
                ],
                [
                    'step' => 5,
                    'action' => 'enable_refresh',
                    'target' => $stagingIndex,
                    'detail' => '验证通过后恢复 refresh，再逐步下线旧索引',
                ],
            ],
            'rollback' => [
                'switch_alias_back' => $searchAlias,
                'delete_staging_index' => $stagingIndex,
                'database_rollback' => '无：本流程不写、不删业务表',
            ],
        ];
    }

    // ------------------------------------------------------------ schema / 映射

    /**
     * 统一文档 schema（与适配器 mapping 对齐）。
     *
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        return [
            'version' => self::SCHEMA_VERSION,
            'document_type' => 'enterprise_material',
            'id_template' => '{source}:{source_id}',
            'fields' => [
                'id' => ['type' => 'keyword', 'required' => true, 'sortable' => true, 'max_chars' => self::MAX_ID_LENGTH],
                'source_id' => ['type' => 'keyword', 'required' => true],
                'name' => ['type' => 'text', 'required' => true, 'max_chars' => self::MAX_NAME_LENGTH, 'analyzer' => 'ngram/standard'],
                'code' => ['type' => 'keyword', 'required' => true, 'max_chars' => self::MAX_CODE_LENGTH],
                'type' => ['type' => 'keyword', 'required' => true, 'values' => self::DOC_TYPES],
                'status' => ['type' => 'keyword', 'required' => true, 'max_chars' => self::MAX_STATUS_LENGTH],
                'tags' => ['type' => 'keyword', 'required' => false, 'max_items' => self::MAX_TAGS, 'max_chars_each' => self::MAX_TAG_LENGTH],
                'updated_at' => ['type' => 'date', 'required' => true, 'format' => 'yyyy-MM-dd HH:mm:ss.SSSSSS', 'php_format' => self::TIMESTAMP_FORMAT],
                'deleted' => ['type' => 'boolean', 'required' => true],
            ],
            'unique' => ['id'],
            'sort' => ['updated_at ASC', 'id ASC'],
            'tombstone_status' => self::STATUS_DELETED,
        ];
    }

    /**
     * 源表列 → 文档字段映射（用于文档与审计；不做数据搬迁）。
     *
     * @return list<array{column:string, field:string, transform:string}>
     */
    public static function columnMapping(string $source): array
    {
        $source = self::normalizeSource($source);
        if ($source === self::SOURCE_ENTERPRISE) {
            return [
                ['column' => 'id', 'field' => 'id/source_id', 'transform' => '前缀 enterprise:；source_id 保留数字串'],
                ['column' => 'code', 'field' => 'code', 'transform' => 'trim，截断 64'],
                ['column' => 'name', 'field' => 'name', 'transform' => '去控制字符、空白归一、截断 200'],
                ['column' => 'enterprise_type', 'field' => 'tags', 'transform' => '小写为 buyer/seller/both 标签'],
                ['column' => 'status', 'field' => 'status', 'transform' => '小写；closed 仍为业务状态，不是墓碑'],
                ['column' => 'industry', 'field' => 'tags', 'transform' => '非空则作为标签'],
                ['column' => 'region', 'field' => 'tags', 'transform' => '非空则作为标签'],
                ['column' => 'scale', 'field' => 'tags', 'transform' => '非空则作为标签'],
                ['column' => 'credit_level', 'field' => 'tags', 'transform' => '小写后作为标签'],
                ['column' => 'updated_at', 'field' => 'updated_at', 'transform' => '规范化为 Y-m-d H:i:s.u'],
                ['column' => 'deleted_at', 'field' => 'deleted', 'transform' => '存在即生成墓碑；当前 sc_enterprise 无该列，预留'],
            ];
        }

        return [
            ['column' => 'id', 'field' => 'id/source_id', 'transform' => '前缀 material:；source_id 保留数字串'],
            ['column' => 'code', 'field' => 'code', 'transform' => '首选 code，trim，截断 64'],
            ['column' => 'part_number', 'field' => 'code', 'transform' => '旧 material 料号；code 为空时回退'],
            ['column' => 'part_no', 'field' => 'code', 'transform' => 'sc_material 料号；code 为空时回退'],
            ['column' => 'barcode', 'field' => 'code', 'transform' => '最后回退，截断 64'],
            ['column' => 'name', 'field' => 'name', 'transform' => '去控制字符、空白归一、截断 200'],
            ['column' => 'category', 'field' => 'tags', 'transform' => '非空则作为标签'],
            ['column' => 'category_key', 'field' => 'tags', 'transform' => '非空则作为标签'],
            ['column' => 'brand', 'field' => 'tags', 'transform' => '非空则作为标签'],
            ['column' => 'status', 'field' => 'status', 'transform' => '优先 status（sc_material）'],
            ['column' => 'lifecycle_status', 'field' => 'status', 'transform' => '旧 material 状态回退'],
            ['column' => 'lifecycle', 'field' => 'status', 'transform' => 'sc_material 生命周期回退'],
            ['column' => 'updated_at', 'field' => 'updated_at', 'transform' => '规范化为 Y-m-d H:i:s.u'],
            ['column' => 'deleted_at', 'field' => 'deleted', 'transform' => '存在即生成墓碑'],
        ];
    }

    /**
     * 适配器边界声明：本类不实现传输层，也不发起任何外部调用。
     *
     * @return array<string, array<string, mixed>>
     */
    public static function adapters(): array
    {
        return [
            'opensearch' => [
                'name' => 'OpenSearch',
                'transport' => 'HTTPS _bulk / _aliases（由调用方实现）',
                'adapter_implemented' => false,
                'external_calls' => false,
                'document_id' => 'id',
                'bulk_actions' => ['index', 'delete'],
                'tombstone_strategy' => 'deleted=true 文档交给调用方决定 delete action 或 soft-delete 保留期',
                'mapping' => [
                    'id' => 'keyword',
                    'source_id' => 'keyword',
                    'name' => 'text + keyword 子字段',
                    'code' => 'keyword',
                    'type' => 'keyword',
                    'status' => 'keyword',
                    'tags' => 'keyword',
                    'updated_at' => 'date（yyyy-MM-dd HH:mm:ss.SSSSSS）',
                    'deleted' => 'boolean',
                ],
                'sort' => ['updated_at ASC', 'id ASC'],
                'cursor_note' => '本类游标用于导出续传；查询侧可对应 search_after [updated_at,id]',
                'operational_limits' => ['bulk_bytes_per_request', 'requests_per_second', 'refresh_interval'],
            ],
            'mysql_fulltext' => [
                'name' => 'MySQL InnoDB FULLTEXT',
                'transport' => 'PDO prepared statements（由调用方实现）',
                'adapter_implemented' => false,
                'external_calls' => false,
                'target_table' => 'search_document',
                'index_type' => 'FULLTEXT',
                'parser' => 'ngram',
                'parser_note' => 'CJK；需 MySQL 自带 ngram 插件',
                'indexed_columns' => ['name'],
                'query' => 'MATCH(name) AGAINST (:q IN BOOLEAN MODE)',
                'tombstone_strategy' => 'UPDATE search_document SET deleted=1, name=\'\', code=\'\', tags=NULL, updated_at=:t WHERE id=:id',
                'upsert_strategy' => 'INSERT ... ON DUPLICATE KEY UPDATE（id 为主键）',
                'limitations' => [
                    'FULLTEXT 只覆盖 name；code/tags/status 过滤走普通 WHERE/JSON',
                    'ngram token 大小与停用词影响召回，需单独压测',
                    '大批量重建建议关闭二级索引后灌数，或用 staging 表',
                    '不提供游标；增量以 updated_at + id 自行分页',
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function adapter(string $name): array
    {
        $name = strtolower(trim($name));
        $all = self::adapters();
        if (!isset($all[$name])) {
            throw new InvalidArgumentException("未知适配器: {$name}");
        }
        return $all[$name];
    }

    // -------------------------------------------------------------------- 内部

    /**
     * @param list<array{source:string, record:array<string, mixed>}> $rows
     * @return list<array<string, mixed>>
     */
    private function mapRows(array $rows): array
    {
        $documents = [];
        foreach ($rows as $index => $row) {
            if (!is_array($row)) {
                throw new InvalidArgumentException("批量第 {$index} 行必须是数组");
            }
            $source = $row['source'] ?? null;
            $record = $row['record'] ?? null;
            if (!is_string($source) || trim($source) === '') {
                throw new InvalidArgumentException("批量第 {$index} 行缺少 source");
            }
            if (!is_array($record)) {
                throw new InvalidArgumentException("批量第 {$index} 行缺少 record");
            }
            $documents[] = $this->map($source, $record);
        }
        return $documents;
    }

    /**
     * @param list<mixed> $derived
     * @return list<string>
     */
    private function normalizeTags(mixed $value, array $derived = []): array
    {
        $raw = [];
        if (is_string($value)) {
            $parts = preg_split('/[,，;；、|]+/u', $value);
            $raw = $parts !== false ? $parts : [];
        } elseif (is_array($value)) {
            foreach ($value as $item) {
                if (is_array($item)) {
                    throw new InvalidArgumentException('标签不能是嵌套数组');
                }
                $raw[] = $item;
            }
        } elseif ($value !== null) {
            throw new InvalidArgumentException('标签必须是数组或分隔字符串');
        }

        foreach ($derived as $item) {
            $raw[] = $item;
        }

        $tags = [];
        $seen = [];
        foreach ($raw as $item) {
            if ($item === null) {
                continue;
            }
            if (!is_string($item) && !is_int($item) && !is_float($item)) {
                throw new InvalidArgumentException('标签必须是标量');
            }
            $tag = self::normalizeTag((string) $item);
            if ($tag === '' || isset($seen[$tag])) {
                continue;
            }
            $seen[$tag] = true;
            $tags[] = $tag;
            if (count($tags) >= self::MAX_TAGS) {
                break;
            }
        }
        return $tags;
    }

    private static function normalizeTag(string $value): string
    {
        $tag = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? $value;
        $tag = preg_replace('/\s+/u', ' ', $tag) ?? $tag;
        $tag = mb_strtolower(trim($tag));
        return mb_substr($tag, 0, self::MAX_TAG_LENGTH);
    }

    private static function normalizeText(
        mixed $value,
        string $label,
        int $maxLength,
        bool $required
    ): string {
        if ($value === null) {
            if ($required) {
                throw new InvalidArgumentException("{$label}不能为空");
            }
            return '';
        }
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            throw new InvalidArgumentException("{$label}必须是字符串");
        }

        $text = trim((string) $value);
        if ($required && $text === '') {
            throw new InvalidArgumentException("{$label}不能为空");
        }
        $text = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
        $text = trim($text);
        if ($required && $text === '') {
            throw new InvalidArgumentException("{$label}不能为空");
        }

        return mb_substr($text, 0, $maxLength);
    }

    private static function normalizeToken(mixed $value, string $label, int $maxLength): string
    {
        if (!is_string($value) && !is_int($value)) {
            throw new InvalidArgumentException("{$label}必须是字符串");
        }
        $token = strtolower(trim((string) $value));
        if ($token === '') {
            throw new InvalidArgumentException("{$label}不能为空");
        }
        if (preg_match('/^[a-z][a-z0-9_]*$/', $token) !== 1) {
            throw new InvalidArgumentException("{$label}格式非法: {$token}");
        }
        if (strlen($token) > $maxLength) {
            throw new InvalidArgumentException("{$label}超长（最大 {$maxLength}）");
        }
        return $token;
    }

    private static function normalizeEnterpriseType(mixed $value): string
    {
        if ($value === null) {
            return 'both';
        }
        $type = self::normalizeToken($value, '企业类型', 16);
        if (!in_array($type, self::ENTERPRISE_TYPES, true)) {
            throw new InvalidArgumentException("企业类型非法: {$type}");
        }
        return $type;
    }

    private static function normalizeSource(string $source): string
    {
        $source = strtolower(trim($source));
        if (!in_array($source, self::SOURCES, true)) {
            throw new InvalidArgumentException("未知索引来源: {$source}");
        }
        return $source;
    }

    private static function normalizeSourceId(mixed $value, string $label): string
    {
        if (is_int($value)) {
            if ($value < 1) {
                throw new InvalidArgumentException("{$label} id 必须是正整数");
            }
            return (string) $value;
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException("{$label} id 必须是正整数");
        }

        $id = trim($value);
        if ($id === '' || ctype_digit($id) !== true) {
            throw new InvalidArgumentException("{$label} id 必须是正整数");
        }
        $normalized = ltrim($id, '0');
        if ($normalized === '') {
            throw new InvalidArgumentException("{$label} id 必须是正整数");
        }
        return $normalized;
    }

    private static function normalizeTimestamp(mixed $value, string $label): string
    {
        if ($value === null) {
            throw new InvalidArgumentException("{$label}不能为空");
        }

        try {
            if (is_int($value)) {
                if ($value < 0) {
                    throw new InvalidArgumentException("{$label}非法: {$value}");
                }
                $date = new DateTimeImmutable('@' . $value);
            } elseif (is_string($value)) {
                $text = trim($value);
                if ($text === '') {
                    throw new InvalidArgumentException("{$label}不能为空");
                }
                // 索引时间必须是绝对日期，拒绝 now/tomorrow 等相对表达式，避免每次导出产生不同时间戳。
                if (preg_match('#\d{4}[-/]\d{1,2}[-/]\d{1,2}#', $text) !== 1) {
                    throw new InvalidArgumentException("{$label}格式非法");
                }
                $date = new DateTimeImmutable($text);
            } else {
                throw new InvalidArgumentException("{$label}必须是时间字符串或 Unix 时间戳");
            }
        } catch (InvalidArgumentException $e) {
            throw $e;
        } catch (Exception $e) {
            throw new InvalidArgumentException("{$label}格式非法", 0, $e);
        }

        $date = $date->setTimezone(new DateTimeZone(date_default_timezone_get()));
        return $date->format(self::TIMESTAMP_FORMAT);
    }

    /**
     * @param array<string, mixed> $record
     */
    private static function firstNonEmpty(array $record, array $keys): mixed
    {
        foreach ($keys as $key) {
            if (!array_key_exists($key, $record)) {
                continue;
            }
            $value = $record[$key];
            if ($value === null) {
                continue;
            }
            if (is_string($value) && trim($value) === '') {
                continue;
            }
            return $value;
        }
        return null;
    }

    private static function documentId(string $source, string $sourceId): string
    {
        return $source . ':' . $sourceId;
    }

    private static function comparePosition(
        string $updatedA,
        string $idA,
        string $updatedB,
        string $idB
    ): int {
        $cmp = strcmp($updatedA, $updatedB);
        if ($cmp !== 0) {
            return $cmp;
        }
        return strcmp($idA, $idB);
    }

    /**
     * @param array<string, mixed> $document
     */
    private static function assertDocument(mixed $document): void
    {
        if (!is_array($document)) {
            throw new InvalidArgumentException('文档必须是数组');
        }
        foreach (['id', 'source_id', 'name', 'code', 'type', 'status', 'updated_at'] as $field) {
            if (!array_key_exists($field, $document) || !is_string($document[$field])) {
                throw new InvalidArgumentException("文档字段 {$field} 缺失或非字符串");
            }
        }
        if (!array_key_exists('tags', $document) || !is_array($document['tags'])) {
            throw new InvalidArgumentException('文档字段 tags 必须是数组');
        }
        if (!array_key_exists('deleted', $document) || !is_bool($document['deleted'])) {
            throw new InvalidArgumentException('文档字段 deleted 必须是布尔值');
        }
        if ($document['id'] === '' || $document['updated_at'] === '') {
            throw new InvalidArgumentException('文档 id/updated_at 不能为空');
        }
    }
}
