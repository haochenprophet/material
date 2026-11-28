# 找料速度优化：目标分解、模拟强化搜索与策略落地

> 目标：用户在**浏览/找料**时，以最快速度定位到“最想要的规格特征”，缩短从进入品类到发起询价的路径。
> 产物：`app/Domain/SpecFinderSimulator.php`、`bin/spec-finder-train.php`、`config/facet-policy.php`（1200 轮生成）、`MaterialFacetPolicy`、`MaterialFacetRanker`、`SpecQueryParser`。

## 1. 目标分解（可度量代理指标）

“最快找到”无法直接测，拆成 4 个可计算指标（对齐分面检索文献的 navigational cost / success percentage 口径）：

| 指标 | 定义 | 现状（基线） | 优化后 |
|---|---|---:|---:|
| 平均动作数 steps | 达成意图所需点击/输入次数 | 2.11 | **1.07** |
| 首屏命中 top1 | 目标直接排第一的比例 | 60.6% | **80.6%** |
| 成功率 success | ≤4 步且 Top3 出现满足意图的报价 | 75.0% | 75.0% |
| 综合奖励 reward | `success − 0.06·steps + 0.03·top1` | 0.642 | **0.710（+10.6%）** |

留出集（未参与搜索的目标）复核：reward 0.610 → **0.668（+9.5%）**，steps 1.95 → **1.06（−45%）**，说明不是过拟合。

> 指标定义参考：分面导航成本与可达性评估（[UTA 学位论文](https://rc.library.uta.edu/uta-ir/bitstream/handle/10106/26657/Yan_uta_2502D_12463.pdf?sequence=1&isAllowed=y)）、Facet CTR/UCVR 的在线口径（[GenFacet, arXiv 2603.19665](https://arxiv.org/html/2603.19665v1)）。

## 2. 方法：1200 轮策略搜索（模拟强化）

**环境**（`SpecFinderSimulator`）
- 24 类 × 60 行合成语料（按 schema 分档确定性组合），模拟真实品类页几十到上百候选的规模。
- 三类意图：工程师（封装+关键数值规格）、采购（+现货≤3天）、质检（+A 级批次）。
- 动作成本：分面点击 1.15（含扫标签的认知成本），规格直达输入 1.0，首屏 chips 视为一次直达。
- 排序影响命中：按角色排序可把“满足意图”的报价顶到 Top3。

**搜索**（`bin/spec-finder-train.php`）
- 搜索空间：`query∈{关,开}` × `chips∈{0,2,3}` × `visible∈{4,6,8}` × `order∈{schema,gain}` × `rank∈{price,lead,persona}` = 108 组。
- 三阶段：随机探索（前 45%）→ 坐标下降（45%–80%）→ ε-greedy（后 20%），每轮在 48 个目标子集上评估，改进时做全量评估。
- 训练/评估/留出切分：每品类 20 个目标做评估、20 个做留出。

**收敛结果**
```json
{"query": true, "chips": 3, "visible": 4, "order": "gain", "rank": "persona"}
```
- **规格直达必须开**：工程师 1 次输入即命中，替代 2 次分面点击。
- **一键规格 chips=3**：把最高频规格做成首屏按钮，再省 1 步。
- **信息增益排序**：按取值熵排 facet（如电容把“精度”提到“耐压”前、机械件把“长度”提到“螺纹”前）。
- **角色排序**：采购按交期→价格、质检按等级→成色、工程师按等级→价格，Top1 从 60.6% 提升到 80.6%。

## 3. 代码落地（学到的策略进入运行时）

| 文件 | 改动 |
|---|---|
| `config/facet-policy.php` | 训练产物：knobs + 24 类规格 facet 顺序 + 训练摘要 |
| `MaterialFacetPolicy` | 读策略、缺文件兜底、`specOrder/chips/visible/rank/summary` |
| `MaterialFacetIndex::build()` | 应用学到的 spec 顺序（不改变交易/质量组的角色位置） |
| `MaterialFacetRanker` | `recommended` 排序改为角色排序（工程师/采购/质检） |
| `views/components/spec-facets.php` | 首屏「一键规格」chips；单组可见项数读策略；策略来源说明 |
| `SpecQueryParser` | 规格直达支持 RKM（4k7/2R2/1n0）、大小写区分 M/m、容量（512mb）、封装别名（sot23） |
| `views/pages/category.php` | `sort=recommended` 走角色排序，显式排序不受影响 |

## 4. 复现

```powershell
php platform/bin/spec-finder-train.php --rounds=1200 --seed=20261128
php platform/tests/spec-facets.php
```

输出：
- `config/facet-policy.php`（运行时读取）
- `storage/reports/spec-finder-training.json`（基线/最优/留出集指标）
- `storage/reports/spec-finder-training.jsonl`（1200 轮 reward 曲线原始日志）

## 5. 诚实边界

1. **语料是合成的**：旧库 25,270 条每个品类仅 8 条样本，无法评估分面收益；合成语料只用于**策略排序**，不改动真实数据与页面文案。
2. **25% 不可达是数据稀疏**：品类内“该封装×该规格组合”在 60 行语料中无在售（真实世界同样存在），模拟记为失败；线上用零结果建议 + 同类替代缓解，未计入该指标。
3. **成本模型是假设**：分面点击 1.15 vs 输入 1.0 是文献常用近似，偏保守；若真实用户更爱点选，`query` 的收益会下降。
4. **未做在线 A/B**：策略来自离线模拟，建议上线后用「PDP→RFQ 转化率」「品类页搜索使用率」做真实校准，再回灌训练。
5. 训练脚本依赖 fixture，不读数据库；策略文件损坏时 `MaterialFacetPolicy` 自动退回默认值，页面不降级。
