# 对外声明核算契约（claim verification）

> 依据研究原则 16（S25）：环保/材料/性能对外声明必须绑定核算边界与验证来源。
> 状态：纯函数已落地，并已**只读接入** `RndExcellenceEngine::hardwareReadiness()` 的 `claim_verification` 字段；不影响硬门禁 `ready`，仅告警。

## 1. 最小字段

source/boundary/verifier 必填；claim 文本必填。

| 字段 | 必填 | 说明 |
|---|---|---|
| claim | 是 | 声明文本（如“18h 续航”“30% 再生铝”） |
| source | 是 | 测试报告/证书/披露链接/文件名 |
| boundary | 是 | 核算边界（负载、亮度、配置、统计口径） |
| verifier | 是 | third_party / lab / audit / certification 才视为已验证；self/vendor 记 self_reported |
| verified_at | 否 | YYYY-MM-DD；非法格式拒绝 |

## 2. 判定

- 全部字段齐全且验证方可信 → `verified`；
- 缺字段/自述/未知验证方/日期非法 → `incomplete` 并给 issue code；
- `ok=true` 仅当没有 incomplete；不判断法规合规，只判断证据完整性。

## 3. 接入计划（未执行）

1. 硬件 payload 增加 `claims` 数组（additive，需 136/137 后按窗口执行）；
2. 页面只读展示 verified/incomplete/self_reported 计数；当前 engine 已返回 `claim_verification`，页面/表单尚未展示；
3. NPI strict 可选把 `incomplete>0` 作为 WARN（不直接阻断，避免误伤营销文案）；
4. 导出/周报带核算边界摘要，不输出未验证数字为“实测”。

## 4. 反例

- “30% 再生材料”无 source/boundary → incomplete；
- 厂商新闻稿自述 → self_reported，不能当第三方验证；
- 测试日期写成 2026/12/01 → invalid。

## 5. 验收

- `tests/rnd-claim-verification.php` 9 项；
- 后续接入时补页面/导出/审计测试，并确认不改变既有门禁。
