<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$out = PLATFORM_PATH . '/docs/AUTONOMOUS-TASK-BACKLOG.md';
$categories = [
    ['架构/分布式', 30, ['事件驱动/Outbox','幂等消费','Saga/补偿','读写分离','分片/路由','服务边界','API 契约','故障隔离']],
    ['数据/存储', 30, ['索引/查询计划','分区/归档','一致性/事务','缓存一致性','搜索索引','冷热分层','数据校验','容量模型']],
    ['业务模型', 30, ['采购/RFQ','供应商准入','买家/卖家分层','订阅/会员','广告/线索','信用/账期','履约/售后','数据服务']],
    ['技术模型', 30, ['模块化单体演进','微服务边界','BFF/API Gateway','多端 SSR','消息队列','任务调度','可观测性','降级']],
    ['安全/合规', 30, ['RBAC/ABAC','租户隔离','审计/脱敏','KYC/风控','等保/合规','API 安全','密钥/加密','供应链安全']],
    ['性能/容量', 30, ['热点缓存','连接池','慢查询','压测/容量','分片扩展','索引优化','异步削峰','成本']],
    ['UI/多端', 30, ['买家门户','卖家门户','企业名录','财务看板','移动端','无障碍','SEO','设计系统']],
    ['可观测/运维', 30, ['指标/日志/追踪','SLO/告警','备份/恢复','灰度/回滚','故障演练','容量水位','Runbook','成本']],
    ['商业/定价', 30, ['佣金/服务费','会员套餐','线索计费','广告竞价','数据订阅','金融/信用','渠道分润','定价实验']],
    ['研究/学习', 30, ['分布式事务','事件溯源','CQRS','多租户 SaaS','搜索引擎','推荐系统','数据仓库','AI 辅助运营']],
];
$rows=[];$id=0;
$first=[
 ['开发','Outbox 可靠事件表 + 仓储 + 测试','AUT-001'],
 ['调研','分布式物料系统模块边界/容量差距','AUT-002'],
 ['学习','Outbox/幂等/Saga/事件驱动模式','AUT-003'],
];
// 前三条手工置顶，其余按分类循环。
foreach($first as $i=>[$type,$action,$code]){
  $rows[] = '| '.$code.' | 架构/分布式 | '.$type.' | P0 | '.$action.' | 可运行/可复核 | PENDING |';
  $id++;
}
$actionsIndex=0;
foreach($categories as [$cat,$count,$actions]){
  for($i=1;$i<=$count && $id<300;$i++){
    $id++;
    $type=['开发','调研','学习'][($id-1)%3];
    $action=$actions[$actionsIndex%count($actions)];$actionsIndex++;
    $priority=$i<=5?'P0':($i<=15?'P1':'P2');
    $rows[]=sprintf('| AUT-%03d | %s | %s | %s | %s | 有验收/测试/文档 | PENDING |',$id,$cat,$type,$priority,$action);
  }
}
$lines=['# 自主优化任务 Backlog（300 条）','','> 每轮自动选 P0/P1 可执行任务，学习→调研→开发；无法执行选替代，不阻塞。','> 状态初始：DONE 3 / PENDING 297。','','| ID | 领域 | 类型 | 优先级 | 任务 | 验收 | 状态 |','|---|---|---|---|---|---|---|'];
$lines=array_merge($lines,$rows);
file_put_contents($out,implode(PHP_EOL,$lines).PHP_EOL);
echo 'generated='.$out.' rows='.$id.PHP_EOL;
