# 1000 条 UI/流程优化 · 智能体分配

> 总条数：1000；已分配智能体：31。

| 智能体 | 条数 | P0 | 域 | 首批任务 |
|---|---:|---:|---|---|
| market-research | 40 | 8 | buyer | UI-0001、UI-0007、UI-0031、UI-0037 |
| buyer-seller-research | 30 | 6 | buyer | UI-0011、UI-0017、UI-0041、UI-0047 |
| douyin-research | 30 | 6 | buyer | UI-0021、UI-0027、UI-0051、UI-0057 |
| merchant-enterprise-research | 40 | 8 | seller | UI-0101、UI-0107、UI-0131、UI-0137 |
| tiering-dev | 30 | 6 | seller | UI-0111、UI-0117、UI-0141、UI-0147 |
| aftersales-dev | 30 | 6 | seller | UI-0121、UI-0127、UI-0151、UI-0157 |
| supplier-dev | 40 | 8 | enterprise | UI-0201、UI-0207、UI-0231、UI-0237 |
| rfq-dev | 30 | 6 | enterprise | UI-0211、UI-0217、UI-0241、UI-0247 |
| credit-dev | 30 | 6 | enterprise | UI-0221、UI-0227、UI-0251、UI-0257 |
| warehouse-dev | 40 | 8 | supply | UI-0301、UI-0307、UI-0331、UI-0337 |
| inventory-cost-dev | 30 | 6 | supply | UI-0311、UI-0317、UI-0341、UI-0347 |
| logistics-dev | 30 | 6 | supply | UI-0321、UI-0327、UI-0351、UI-0357 |
| payment-dev | 40 | 8 | transaction | UI-0401、UI-0407、UI-0431、UI-0437 |
| payment-architect | 30 | 6 | transaction | UI-0411、UI-0417、UI-0441、UI-0447 |
| payment-security | 30 | 6 | transaction | UI-0421、UI-0427、UI-0451、UI-0457 |
| finance-dev | 40 | 8 | finance | UI-0501、UI-0507、UI-0531、UI-0537 |
| invoice-tax-dev | 30 | 6 | finance | UI-0511、UI-0517、UI-0541、UI-0547 |
| compliance-research | 30 | 6 | finance | UI-0521、UI-0527、UI-0551、UI-0557 |
| supply-auditor | 40 | 8 | quality | UI-0601、UI-0607、UI-0631、UI-0637 |
| test-architect | 30 | 6 | quality | UI-0611、UI-0617、UI-0641、UI-0647 |
| biz-auditor | 30 | 6 | quality | UI-0621、UI-0627、UI-0651、UI-0657 |
| search-export-dev | 30 | 6 | datafile | UI-0701、UI-0707、UI-0741、UI-0747 |
| db-query-agent | 30 | 6 | datafile | UI-0711、UI-0717、UI-0751、UI-0757 |
| db-schema-agent | 20 | 4 | datafile | UI-0721、UI-0727、UI-0761、UI-0767 |
| file-manager | 20 | 4 | datafile | UI-0731、UI-0737、UI-0771、UI-0777 |
| db-auditor | 40 | 8 | admin | UI-0801、UI-0807、UI-0831、UI-0837 |
| db-lifecycle-agent | 30 | 6 | admin | UI-0811、UI-0817、UI-0841、UI-0847 |
| arch-auditor | 30 | 6 | admin | UI-0821、UI-0827、UI-0851、UI-0857 |
| project-task-dev | 40 | 8 | ecosystem | UI-0901、UI-0907、UI-0931、UI-0937 |
| pricing-dev | 30 | 6 | ecosystem | UI-0911、UI-0917、UI-0941、UI-0947 |
| db-external-agent | 30 | 6 | ecosystem | UI-0921、UI-0927、UI-0951、UI-0957 |

## 执行约束

- 每个智能体先做本域 P0，单批不超过 5 条；
- 改动前读 `material/platform/AGENTS.md`，不得删除数据库数据；
- 共享文件由 Lead 合并，提交前跑 verify/release；
- 不能真实完成的项标 BLOCKED，禁止伪造 DONE。
