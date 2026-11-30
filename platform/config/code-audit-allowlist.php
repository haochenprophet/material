<?php
declare(strict_types=1);
/**
 * 代码审计白名单：仅标记已知且已人工复核的误报，不静默删除发现。
 * key = 相对文件路径，value = ['code' => '原因']。
 */
return [
    'bin/backup-create.php' => ['DANGEROUS_FUNCTION' => 'CLI 备份脚本，exec 调用受控外部命令'],
    'bin/git-release.php' => ['DANGEROUS_FUNCTION' => 'CLI 发布脚本，exec 调用受控 git 命令'],
    'bin/snapshot.php' => ['DANGEROUS_FUNCTION' => 'CLI 快照脚本，exec 调用受控 git 命令'],
    'framework/CuiPage.php' => ['DANGEROUS_FUNCTION' => 'extract() 的输入由 CuiPage 内部数组控制'],
    'app/Data/ArchivePlanner.php' => ['SQL_INTERPOLATION' => '表名/日期列来自 ALLOWED 固定映射，值使用绑定参数'],
    'app/Data/DataTierPlanner.php' => ['SQL_INTERPOLATION' => '表名/日期列来自 ALLOWED 固定映射，值使用绑定参数'],
    'app/Data/EntityInteractionService.php' => ['SQL_INTERPOLATION' => '表名来自固定类型映射，值使用绑定参数'],
    'app/Data/OrderLifecycleService.php' => ['SQL_INTERPOLATION' => '仅锁子句/固定 SQL 片段，值使用绑定参数'],
    'app/Data/PaymentRefundService.php' => ['SQL_INTERPOLATION' => '仅锁子句/固定 SQL 片段，值使用绑定参数'],
    'app/Repository/PdoCreditRepository.php' => ['SQL_INTERPOLATION' => 'LIMIT 为整型收敛，其余值绑定'],
    'app/Repository/PdoFinanceRepository.php' => ['SQL_INTERPOLATION' => 'WHERE 片段由内部字段选择生成，值绑定'],
    'app/Repository/PdoInventoryReservationRepository.php' => ['SQL_INTERPOLATION' => '仅 MySQL 锁子句，值绑定'],
    'app/Repository/PdoLegacyPartRepository.php' => ['SQL_INTERPOLATION' => 'WHERE 由内部构造，LIMIT/OFFSET 为整型收敛，值绑定'],
    'app/Repository/PdoRecommendationEventRepository.php' => ['SQL_INTERPOLATION' => 'WHERE 由内部固定条件构造，值绑定'],
    'app/Repository/PdoReviewRepository.php' => ['SQL_INTERPOLATION' => 'WHERE 由内部固定条件构造，值绑定'],
    'app/Repository/PdoSandboxPaymentRepository.php' => ['SQL_INTERPOLATION' => 'LIMIT 为整型收敛，值绑定'],
    'bin/db-status.php' => ['SQL_INTERPOLATION' => '只读状态脚本，标识符来自 SHOW TABLES 结果白名单'],
    'bin/status.php' => ['SQL_INTERPOLATION' => '只读状态脚本，标识符来自内部白名单'],
    'bin/search-index-backfill.php' => ['SQL_INTERPOLATION' => 'LIMIT 为整型收敛，值绑定'],
    'framework/AppLog.php' => ['ERROR_SUPPRESSION' => '日志写入自身必须避免递归/二次失败，允许静默降级'],
    'app/bootstrap.php' => ['ERROR_SUPPRESSION' => '异常处理器自身写日志必须避免递归，允许静默降级'],
    'app/Domain/DemandOcrService.php' => ['DANGEROUS_FUNCTION' => 'OCR 命令来自运维环境变量 JSON 数组，proc_open 数组参数不经 shell；未配置时禁用'],
];
