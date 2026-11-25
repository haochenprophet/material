# 自动化默认决策（无需逐项确认）

| 场景 | 默认选项 |
|---|---|
| 真实设备验收 | Chrome CDP 390×1000 仿真 + 500px 截图；用户已接受 |
| 真实支付 | 只用 sandbox，不接真实资金 |
| 真实商家/报价 | 使用 `hardware.sql` 样本 + 演示价格，明确标注 |
| 生产数据库 | 只操作 `mats_platform_next2` / 新验证库；旧 `materiel` 不动 |
| 生产部署 | 本地/预发验证；不改生产 Nginx/域名 |
| 大数据导入 | `hardware_learning` → `legacy_part`，幂等，不覆盖旧库 |
| 价格/库存/交期 | 确定性演示值，不作为真实报价 |
| Git 推送 | 每批任务结束集中 push 一次；能连接就 push，不能连接 SKIP；不逐 commit push |
| 删除/清理 | 不删除旧代码、旧库、旧 tag、release |
| 密钥/token | 不写入仓库；使用环境变量/凭据管理器 |
| LCSC 数据 | 只参考公开类目结构，不抓取/复制其受保护数据 |

这些默认值用于自动推进；与安全/资金/生产相关的例外进入 `HUMAN-INTERVENTION.md`。
