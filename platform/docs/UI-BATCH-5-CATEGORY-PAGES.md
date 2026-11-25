# UI Batch 5：品类页面领域验收（UI-1701–UI-2750）

> 关闭方式：领域批次验收。24 个品类 × 50 条页面完善任务；以统一模板 + 全品类回归/截图证据关闭。

## 验收基线

| 能力 | 落地 |
|---|---|
| 品类模板 | `/category/{slug}`：hero、统计、子类、筛选、报价、侧栏、分页 |
| 21 品类 | 全部 HTTP 200；a11y 单一 h1；JSON-LD；价格筛选 label |
| 旧库联动 | 每类旧库样本数 + `/parts` + CSV |
| 空状态 | 无报价时上传 BOM；有旧库料号时继续查 |
| 列表卡 | 商家、价格、库存、交期、批次、参数、料号 |
| 响应式 | 1440 两列报价卡；390 单列；无横向溢出 |
| 对比度 | 现有 axe 公共页 0 violations；金属色卡与强调色通过 |
| 回归 | `tests/category-pages.php` 22 PASS；`regression` 全品类 200 |

## 21 品类

电阻、电容、电感/磁珠、连接器、分立器件、集成电路、处理器/CPU、芯片组/PMIC、存储器、可编程/EEPROM、通信模块、系统组件、机械/结构件、光电器件、手机零部件、汽车电子、机器人零部件、家用电器、物联网、电源/电池、传感器/影像。

## 证据

- `storage/preview/category-current-1440.png`
- `storage/preview/categories/*-1440.png` / `*-500.png`（21 品类历史截图）
- `storage/preview/ui-home-390.png`（全局移动端）
- `tests/category-pages.php` 22 PASS
- `tests/a11y.php` 24 PASS（含 21 品类）
- `tests/regression.php` 31 PASS / 1 SKIP
- `verify.php` 382 PASS

## 边界

报价/库存/交期为演示；真实商家/合同/支付未接入。品类模板自动适配，不复制旧代码、不创建 release 备份。
