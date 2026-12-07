<?php
declare(strict_types=1);

/**
 * 研发管理演示数据（纯数组，无 DB）。
 *
 * 与 `RndDeliveryEngine` 的构造输入一致；数据库未配置时 /rnd 页面使用该快照渲染，
 * 保证「页面在无数据库环境下也能完整演示」与「测试与 UI 使用同一份数据」。
 *
 * 数据口径：3 个研发项目、12 条需求、10 条缺陷、6 个迭代、4 个发布、8 条阶段门评审。
 * 日期以 2026-12 为基准；页面/测试可注入固定 `$now` 以获得稳定结果。
 */
final class RndDemoData
{
    /**
     * @return array{
     *   projects: list<array<string,mixed>>,
     *   requirements: list<array<string,mixed>>,
     *   defects: list<array<string,mixed>>,
     *   iterations: list<array<string,mixed>>,
     *   releases: list<array<string,mixed>>,
     *   reviews: list<array<string,mixed>>,
     *   events: list<array<string,mixed>>
     * }
     */
    public static function snapshot(): array
    {
        $projects = [
            [
                'id' => '1',
                'project_no' => 'RDP-20261001-A1B2C',
                'name' => '智能网关 NPI',
                'project_type' => 'npi',
                'stage' => 'development',
                'status' => 'active',
                'owner' => '陈工',
                'start_date' => '2026-10-01',
                'target_date' => '2027-01-31',
                'budget_cents' => 200000000,
                'spent_cents' => 120000000,
                'created_at' => '2026-10-01 09:00:00',
                'updated_at' => '2026-12-05 18:20:00',
            ],
            [
                'id' => '2',
                'project_no' => 'RDP-20261105-D3E4F',
                'name' => '边缘计算平台 IPD',
                'project_type' => 'ipd',
                'stage' => 'plan',
                'status' => 'active',
                'owner' => '李工',
                'start_date' => '2026-11-05',
                'target_date' => '2027-06-30',
                'budget_cents' => 500000000,
                'spent_cents' => 80000000,
                'created_at' => '2026-11-05 10:30:00',
                'updated_at' => '2026-12-06 16:10:00',
            ],
            [
                'id' => '3',
                'project_no' => 'RDP-20261120-9A8B7',
                'name' => '新型传感器预研',
                'project_type' => 'prestudy',
                'stage' => 'concept',
                'status' => 'active',
                'owner' => '王博士',
                'start_date' => '2026-11-20',
                'target_date' => '2027-03-31',
                'budget_cents' => 30000000,
                'spent_cents' => 5000000,
                'created_at' => '2026-11-20 14:00:00',
                'updated_at' => '2026-12-04 11:45:00',
            ],
        ];

        $requirements = [
            ['id' => 'R1', 'req_no' => 'REQ-20261008-1A2B3', 'project_id' => '1', 'title' => '网关固件 OTA 升级', 'description' => '支持差分升级、断点续传与回滚。', 'priority' => 'p0', 'status' => 'in_dev', 'owner' => '陈工', 'acceptance_criteria' => '升级成功率 ≥ 99.5%，回滚 < 60s', 'estimate_points' => 8.0, 'iteration_id' => 'IT2', 'release_id' => 'REL2', 'due_date' => '2026-12-15', 'created_at' => '2026-10-08 09:10:00', 'updated_at' => '2026-12-05 10:00:00'],
            ['id' => 'R2', 'req_no' => 'REQ-20261009-4C5D6', 'project_id' => '1', 'title' => '多协议南向接入', 'description' => 'Modbus / BACnet / MQTT 三协议。', 'priority' => 'p1', 'status' => 'approved', 'owner' => '赵工', 'acceptance_criteria' => '三协议互通用例全通过', 'estimate_points' => 5.0, 'iteration_id' => 'IT3', 'release_id' => 'REL2', 'due_date' => '2027-01-10', 'created_at' => '2026-10-09 10:00:00', 'updated_at' => '2026-11-28 15:30:00'],
            ['id' => 'R3', 'req_no' => 'REQ-20261012-7E8F9', 'project_id' => '1', 'title' => '设备指纹与准入', 'description' => '首次接入注册设备指纹。', 'priority' => 'p2', 'status' => 'review', 'owner' => '赵工', 'acceptance_criteria' => '指纹唯一率 100%', 'estimate_points' => 3.0, 'iteration_id' => null, 'release_id' => null, 'due_date' => '2026-12-28', 'created_at' => '2026-10-12 11:20:00', 'updated_at' => '2026-11-30 09:15:00'],
            ['id' => 'R4', 'req_no' => 'REQ-20261015-0A1B2', 'project_id' => '1', 'title' => '远程诊断通道', 'description' => '安全隧道 + 审计日志。', 'priority' => 'p0', 'status' => 'verified', 'owner' => '陈工', 'acceptance_criteria' => '穿透测试通过，日志可追溯', 'estimate_points' => 13.0, 'iteration_id' => 'IT2', 'release_id' => 'REL1', 'due_date' => '2026-12-10', 'created_at' => '2026-10-15 14:00:00', 'updated_at' => '2026-12-02 17:40:00'],
            ['id' => 'R5', 'req_no' => 'REQ-20261018-3C4D5', 'project_id' => '1', 'title' => '运行日志脱敏', 'description' => 'PII 字段自动脱敏。', 'priority' => 'p2', 'status' => 'draft', 'owner' => '赵工', 'acceptance_criteria' => '脱敏规则覆盖 100%', 'estimate_points' => 2.0, 'iteration_id' => null, 'release_id' => null, 'due_date' => null, 'created_at' => '2026-10-18 09:30:00', 'updated_at' => '2026-10-18 09:30:00'],
            ['id' => 'R6', 'req_no' => 'REQ-20261108-6E7F8', 'project_id' => '2', 'title' => '边缘任务调度器', 'description' => '多节点任务分发与抢占。', 'priority' => 'p0', 'status' => 'in_dev', 'owner' => '李工', 'acceptance_criteria' => '调度延迟 P99 < 50ms', 'estimate_points' => 13.0, 'iteration_id' => 'IT4', 'release_id' => 'REL3', 'due_date' => '2027-01-20', 'created_at' => '2026-11-08 10:00:00', 'updated_at' => '2026-12-06 16:10:00'],
            ['id' => 'R7', 'req_no' => 'REQ-20261110-9A0B1', 'project_id' => '2', 'title' => '模型热更新', 'description' => '不停机灰度更新推理模型。', 'priority' => 'p1', 'status' => 'approved', 'owner' => '周工', 'acceptance_criteria' => '灰度回滚 < 30s', 'estimate_points' => 8.0, 'iteration_id' => 'IT4', 'release_id' => 'REL3', 'due_date' => '2027-02-10', 'created_at' => '2026-11-10 11:00:00', 'updated_at' => '2026-11-29 14:20:00'],
            ['id' => 'R8', 'req_no' => 'REQ-20261112-2C3D4', 'project_id' => '2', 'title' => '资源配额与限流', 'description' => '租户级 CPU/内存/带宽配额。', 'priority' => 'p2', 'status' => 'verified', 'owner' => '周工', 'acceptance_criteria' => '超限拒绝并告警', 'estimate_points' => 5.0, 'iteration_id' => 'IT0', 'release_id' => null, 'due_date' => '2026-12-01', 'created_at' => '2026-11-12 09:40:00', 'updated_at' => '2026-12-03 10:10:00'],
            ['id' => 'R9', 'req_no' => 'REQ-20261115-5E6F7', 'project_id' => '1', 'title' => '多租户数据隔离', 'description' => '行级隔离与越权防护。', 'priority' => 'p0', 'status' => 'released', 'owner' => '李工', 'acceptance_criteria' => '越权用例 0 通过', 'estimate_points' => 21.0, 'iteration_id' => 'IT1', 'release_id' => 'REL1', 'due_date' => '2026-11-30', 'created_at' => '2026-11-15 15:00:00', 'updated_at' => '2026-12-01 18:00:00'],
            ['id' => 'R10', 'req_no' => 'REQ-20261122-8A9B0', 'project_id' => '3', 'title' => '传感器自动标定', 'description' => '产线一键标定。', 'priority' => 'p1', 'status' => 'approved', 'owner' => '王博士', 'acceptance_criteria' => '标定误差 < 0.5%', 'estimate_points' => 5.0, 'iteration_id' => 'IT5', 'release_id' => null, 'due_date' => '2027-02-28', 'created_at' => '2026-11-22 09:00:00', 'updated_at' => '2026-12-04 11:45:00'],
            ['id' => 'R11', 'req_no' => 'REQ-20261124-1C2D3', 'project_id' => '3', 'title' => '低功耗采样模式', 'description' => '待机功耗 < 5uA。', 'priority' => 'p2', 'status' => 'review', 'owner' => '王博士', 'acceptance_criteria' => '实测功耗达标', 'estimate_points' => 3.0, 'iteration_id' => null, 'release_id' => null, 'due_date' => '2027-03-10', 'created_at' => '2026-11-24 10:30:00', 'updated_at' => '2026-12-02 09:20:00'],
            ['id' => 'R12', 'req_no' => 'REQ-20261126-4E5F6', 'project_id' => '3', 'title' => '实验数据回放', 'description' => '回放采样数据用于算法调试。', 'priority' => 'p3', 'status' => 'rejected', 'owner' => '王博士', 'acceptance_criteria' => '回放一致率 100%', 'estimate_points' => 2.0, 'iteration_id' => null, 'release_id' => null, 'due_date' => null, 'created_at' => '2026-11-26 13:10:00', 'updated_at' => '2026-11-28 10:00:00'],
        ];

        $defects = [
            ['id' => 'D1', 'defect_no' => 'DEF-20261201-1A2B3', 'project_id' => '1', 'requirement_id' => 'R1', 'title' => 'OTA 断点续传偶发失败', 'description' => '弱网重连后进度归零。', 'severity' => 'blocker', 'status' => 'fixing', 'owner' => '陈工', 'found_in_release' => 'v1.0.0-rc2', 'root_cause' => '重连未恢复分片索引', 'resolved_in_release' => null, 'created_at' => '2026-12-01 09:00:00', 'updated_at' => '2026-12-05 10:00:00'],
            ['id' => 'D2', 'defect_no' => 'DEF-20261201-4C5D6', 'project_id' => '1', 'requirement_id' => 'R4', 'title' => '诊断隧道会话超时不生效', 'description' => '空闲会话未按配置回收。', 'severity' => 'critical', 'status' => 'closed', 'owner' => '赵工', 'found_in_release' => 'v1.0.0-rc1', 'root_cause' => '定时器未启动', 'resolved_in_release' => 'v1.0.0-rc2', 'created_at' => '2026-12-01 10:20:00', 'updated_at' => '2026-12-04 16:30:00'],
            ['id' => 'D3', 'defect_no' => 'DEF-20261202-7E8F9', 'project_id' => '1', 'requirement_id' => 'R2', 'title' => 'Modbus 从站地址解析越界', 'description' => '地址 247 时抛异常。', 'severity' => 'major', 'status' => 'open', 'owner' => '赵工', 'found_in_release' => 'v1.1.0-dev', 'root_cause' => '', 'resolved_in_release' => null, 'created_at' => '2026-12-02 14:00:00', 'updated_at' => '2026-12-02 14:00:00'],
            ['id' => 'D4', 'defect_no' => 'DEF-20261202-0A1B2', 'project_id' => '1', 'requirement_id' => null, 'title' => 'Web 控制台文案错别字', 'description' => '「设备」误写。', 'severity' => 'minor', 'status' => 'closed', 'owner' => '陈工', 'found_in_release' => 'v1.0.0-rc1', 'root_cause' => '文案笔误', 'resolved_in_release' => 'v1.0.0-rc2', 'created_at' => '2026-12-02 15:30:00', 'updated_at' => '2026-12-03 09:00:00'],
            ['id' => 'D5', 'defect_no' => 'DEF-20261203-3C4D5', 'project_id' => '2', 'requirement_id' => 'R6', 'title' => '调度器抢占导致任务重复执行', 'description' => '两节点同时持有租约。', 'severity' => 'blocker', 'status' => 'open', 'owner' => '李工', 'found_in_release' => '2.0.0-alpha1', 'root_cause' => '', 'resolved_in_release' => null, 'created_at' => '2026-12-03 11:00:00', 'updated_at' => '2026-12-03 11:00:00'],
            ['id' => 'D6', 'defect_no' => 'DEF-20261203-6E7F8', 'project_id' => '2', 'requirement_id' => 'R7', 'title' => '灰度更新后流量未切回', 'description' => '回滚后旧模型未恢复。', 'severity' => 'critical', 'status' => 'triage', 'owner' => '周工', 'found_in_release' => '2.0.0-alpha1', 'root_cause' => '', 'resolved_in_release' => null, 'created_at' => '2026-12-03 16:20:00', 'updated_at' => '2026-12-04 09:10:00'],
            ['id' => 'D7', 'defect_no' => 'DEF-20261204-9A0B1', 'project_id' => '2', 'requirement_id' => 'R8', 'title' => '配额统计延迟偏高', 'description' => '聚合窗口 60s，超限判定滞后。', 'severity' => 'major', 'status' => 'verifying', 'owner' => '周工', 'found_in_release' => '2.0.0-alpha1', 'root_cause' => '聚合窗口过大', 'resolved_in_release' => '2.0.0-alpha2', 'created_at' => '2026-12-04 09:30:00', 'updated_at' => '2026-12-05 14:00:00'],
            ['id' => 'D8', 'defect_no' => 'DEF-20261204-2C3D4', 'project_id' => '3', 'requirement_id' => 'R12', 'title' => '回放工具不支持压缩格式', 'description' => 'gz 数据无法导入。', 'severity' => 'minor', 'status' => 'rejected', 'owner' => '王博士', 'found_in_release' => 'v0.1.0', 'root_cause' => '需求已终止', 'resolved_in_release' => null, 'created_at' => '2026-12-04 10:10:00', 'updated_at' => '2026-12-04 15:00:00'],
            ['id' => 'D9', 'defect_no' => 'DEF-20261204-5E6F7', 'project_id' => '1', 'requirement_id' => 'R4', 'title' => '审计日志字段缺失', 'description' => '缺少 operator_ip。', 'severity' => 'critical', 'status' => 'closed', 'owner' => '赵工', 'found_in_release' => 'v1.0.0-rc1', 'root_cause' => '字段映射遗漏', 'resolved_in_release' => 'v1.0.0-rc2', 'created_at' => '2026-12-04 11:20:00', 'updated_at' => '2026-12-05 09:40:00'],
            ['id' => 'D10', 'defect_no' => 'DEF-20261205-8A9B0', 'project_id' => '1', 'requirement_id' => 'R1', 'title' => '升级包签名校验偶发超时', 'description' => '首次启动校验耗时过长。', 'severity' => 'blocker', 'status' => 'closed', 'owner' => '陈工', 'found_in_release' => 'v1.0.0-rc2', 'root_cause' => '校验线程池过小', 'resolved_in_release' => 'v1.0.0-rc3', 'created_at' => '2026-12-05 09:00:00', 'updated_at' => '2026-12-06 10:30:00'],
        ];

        $iterations = [
            ['id' => 'IT0', 'iteration_no' => 'ITR-20261110-6E7F8', 'project_id' => '2', 'name' => 'Sprint 0 · 底座', 'goal' => '租户隔离与配额底座。', 'status' => 'closed', 'capacity_points' => 26.0, 'planned_points' => 26.0, 'start_date' => '2026-11-10', 'end_date' => '2026-11-24', 'created_at' => '2026-11-10 09:00:00', 'updated_at' => '2026-11-24 18:00:00'],
            ['id' => 'IT1', 'iteration_no' => 'ITR-20261101-0A1B2', 'project_id' => '1', 'name' => 'Sprint 6 · 基础能力', 'goal' => '完成设备接入与审计日志。', 'status' => 'closed', 'capacity_points' => 34.0, 'planned_points' => 34.0, 'start_date' => '2026-11-01', 'end_date' => '2026-11-14', 'created_at' => '2026-11-01 09:00:00', 'updated_at' => '2026-11-14 18:00:00'],
            ['id' => 'IT2', 'iteration_no' => 'ITR-20261115-3C4D5', 'project_id' => '1', 'name' => 'Sprint 7 · 远程诊断', 'goal' => '远程诊断与 OTA 主链路。', 'status' => 'active', 'capacity_points' => 40.0, 'planned_points' => 21.0, 'start_date' => '2026-11-15', 'end_date' => '2026-12-12', 'created_at' => '2026-11-15 09:00:00', 'updated_at' => '2026-12-06 09:00:00'],
            ['id' => 'IT3', 'iteration_no' => 'ITR-20261129-6E7F8', 'project_id' => '1', 'name' => 'Sprint 8 · 多协议', 'goal' => '三协议接入与设备指纹。', 'status' => 'planned', 'capacity_points' => 40.0, 'planned_points' => 8.0, 'start_date' => '2026-12-13', 'end_date' => '2027-01-09', 'created_at' => '2026-11-29 09:00:00', 'updated_at' => '2026-11-29 09:00:00'],
            ['id' => 'IT4', 'iteration_no' => 'ITR-20261110-9A0B1', 'project_id' => '2', 'name' => 'Sprint 1 · 调度内核', 'goal' => '调度器 MVP 与模型热更新。', 'status' => 'active', 'capacity_points' => 34.0, 'planned_points' => 21.0, 'start_date' => '2026-11-10', 'end_date' => '2026-12-20', 'created_at' => '2026-11-10 09:00:00', 'updated_at' => '2026-12-06 09:00:00'],
            ['id' => 'IT5', 'iteration_no' => 'ITR-20261124-2C3D4', 'project_id' => '3', 'name' => '探针 1 · 标定', 'goal' => '自动标定原型验证。', 'status' => 'planned', 'capacity_points' => 20.0, 'planned_points' => 5.0, 'start_date' => '2027-01-04', 'end_date' => '2027-01-31', 'created_at' => '2026-11-24 09:00:00', 'updated_at' => '2026-11-24 09:00:00'],
        ];

        $releases = [
            ['id' => 'REL1', 'release_no' => 'REL-20261101-1A2B3', 'project_id' => '1', 'version' => 'v1.0.0', 'name' => '网关首发', 'status' => 'approved', 'gate' => 'validation', 'planned_date' => '2026-12-20', 'released_at' => null, 'notes' => '首发验证版本，含远程诊断与多租户隔离。', 'created_at' => '2026-11-01 09:00:00', 'updated_at' => '2026-12-06 10:00:00'],
            ['id' => 'REL2', 'release_no' => 'REL-20261115-4C5D6', 'project_id' => '1', 'version' => 'v1.1.0', 'name' => '多协议增强', 'status' => 'testing', 'gate' => 'validation', 'planned_date' => '2027-01-15', 'released_at' => null, 'notes' => '多协议接入与配额限流。', 'created_at' => '2026-11-15 09:00:00', 'updated_at' => '2026-12-05 15:00:00'],
            ['id' => 'REL3', 'release_no' => 'REL-20261110-7E8F9', 'project_id' => '2', 'version' => 'v2.0.0-alpha', 'name' => '平台预览版', 'status' => 'draft', 'gate' => 'development', 'planned_date' => '2027-02-28', 'released_at' => null, 'notes' => '调度内核预览，仅内部验证。', 'created_at' => '2026-11-10 09:00:00', 'updated_at' => '2026-12-04 10:00:00'],
            ['id' => 'REL4', 'release_no' => 'REL-20261124-0A1B2', 'project_id' => '3', 'version' => 'v0.1.0', 'name' => '预研验证包', 'status' => 'draft', 'gate' => 'concept', 'planned_date' => '2027-03-15', 'released_at' => null, 'notes' => '传感器标定原型。', 'created_at' => '2026-11-24 09:00:00', 'updated_at' => '2026-11-24 09:00:00'],
        ];

        $reviews = [
            ['id' => 'GR1', 'project_id' => '1', 'gate' => 'concept', 'status' => 'approved', 'reviewer' => '研发委员会', 'decision_note' => '立项通过。', 'decided_at' => '2026-10-05 14:00:00', 'created_at' => '2026-10-05 14:00:00'],
            ['id' => 'GR2', 'project_id' => '1', 'gate' => 'plan', 'status' => 'approved', 'reviewer' => '研发委员会', 'decision_note' => '计划评审通过。', 'decided_at' => '2026-10-20 15:00:00', 'created_at' => '2026-10-20 15:00:00'],
            ['id' => 'GR3', 'project_id' => '1', 'gate' => 'development', 'status' => 'approved', 'reviewer' => '研发委员会', 'decision_note' => '开发阶段准出。', 'decided_at' => '2026-11-25 16:00:00', 'created_at' => '2026-11-25 16:00:00'],
            ['id' => 'GR4', 'project_id' => '1', 'gate' => 'validation', 'status' => 'approved', 'reviewer' => '质量委员会', 'decision_note' => '验证通过，准予发布。', 'decided_at' => '2026-12-06 09:30:00', 'created_at' => '2026-12-06 09:30:00'],
            ['id' => 'GR5', 'project_id' => '2', 'gate' => 'concept', 'status' => 'approved', 'reviewer' => '研发委员会', 'decision_note' => '概念评审通过。', 'decided_at' => '2026-11-08 10:00:00', 'created_at' => '2026-11-08 10:00:00'],
            ['id' => 'GR6', 'project_id' => '2', 'gate' => 'plan', 'status' => 'pending', 'reviewer' => '研发委员会', 'decision_note' => '', 'decided_at' => null, 'created_at' => '2026-12-05 10:00:00'],
            ['id' => 'GR7', 'project_id' => '3', 'gate' => 'concept', 'status' => 'approved', 'reviewer' => '技术委员会', 'decision_note' => '预研立项通过。', 'decided_at' => '2026-11-21 11:00:00', 'created_at' => '2026-11-21 11:00:00'],
            ['id' => 'GR8', 'project_id' => '1', 'gate' => 'launch', 'status' => 'pending', 'reviewer' => '发布委员会', 'decision_note' => '', 'decided_at' => null, 'created_at' => '2026-12-06 10:00:00'],
        ];

        $events = [
            ['id' => 'E1', 'project_id' => '1', 'entity_type' => 'defect', 'entity_id' => 'D10', 'actor' => '陈工', 'action' => 'closed', 'message' => 'D10 升级包签名校验偶发超时 已关闭', 'created_at' => '2026-12-06 10:30:00'],
            ['id' => 'E2', 'project_id' => '1', 'entity_type' => 'gate', 'entity_id' => 'GR4', 'actor' => '质量委员会', 'action' => 'approved', 'message' => 'validation 阶段门评审通过', 'created_at' => '2026-12-06 09:30:00'],
            ['id' => 'E3', 'project_id' => '2', 'entity_type' => 'defect', 'entity_id' => 'D7', 'actor' => '周工', 'action' => 'verifying', 'message' => 'D7 配额统计延迟偏高 进入验证', 'created_at' => '2026-12-05 14:00:00'],
            ['id' => 'E4', 'project_id' => '1', 'entity_type' => 'requirement', 'entity_id' => 'R4', 'actor' => '陈工', 'action' => 'verified', 'message' => 'R4 远程诊断通道 验证通过', 'created_at' => '2026-12-02 17:40:00'],
            ['id' => 'E5', 'project_id' => '2', 'entity_type' => 'project', 'entity_id' => '2', 'actor' => '李工', 'action' => 'created', 'message' => '项目 边缘计算平台 IPD 立项', 'created_at' => '2026-11-05 10:30:00'],
        ];

        return [
            'projects' => $projects,
            'requirements' => $requirements,
            'defects' => $defects,
            'iterations' => $iterations,
            'releases' => $releases,
            'reviews' => $reviews,
            'events' => $events,
        ];
    }
}
