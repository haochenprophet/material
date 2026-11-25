# 品类页 QA：Lighthouse / axe / Vitals

## 环境

- 页面：`http://127.0.0.1:8095/category/resistor`
- 工具：Lighthouse 13.6.0、axe-core（Lighthouse 内置）
- Chrome headless（Lighthouse 默认移动仿真）
- 报告 JSON：`platform/storage/preview/lighthouse-resistor.json`（运行时文件，不提交）

## 结果

| 类别 | 分数 | 验收 |
|---|---:|---|
| Performance | **97 / 100** | ≥80 PASS |
| Accessibility | **100 / 100** | axe 0 serious/critical PASS |
| SEO | **100 / 100** | PASS |

Lab metrics：

```text
FCP  1.1 s
LCP  1.1 s
CLS  0
TBT  0 ms
```

对应：

- CAT-488 无障碍 axe/键盘审计：PASS
- CAT-489 Lighthouse 性能：PASS
- CAT-491 Web Vitals 预算：Lab LCP/CLS PASS（非 field/CrUX）

## 修复项

首次 Lighthouse：

```text
performance 100
accessibility 90
seo 100
```

失败：

- 文字对比度：`.tiny` / `cat-result-head` / 商家侧栏 / 底部导航
- heading order：aside `h3` 跳级
- select 缺少 label

修复：

- 提高灰色文字对比度到 `#64748b` / `#475569`
- aside 标题改为 `h2`
- 商家/交期/排序 select 增加 `aria-label`

复测：

```text
performance 97
accessibility 100
seo 100
```

## 390 移动端复核（CDP 仿真）\n\n- Chrome CDP `Emulation.setDeviceMetricsOverride` 390×1000\n- `innerWidth=390`、`documentElement.scrollWidth=390`\n- 无元素超出 390；hero/filter 宽 366\n- 截图：`platform/storage/preview/category-390-cdp.png`\n- 这是**仿真**，不是 iPhone/Android/微信/PDA 真机\n\n## 未完成

- CAT-487 390 真机复核：没有 iPhone/Android/微信/PDA 实机，只有 500px headless 截图与 Lighthouse 移动仿真；不能宣称真机通过。
- CAT-500 最终验收：依赖 CAT-487。

## 复现

```powershell
$env:CHROME_PATH='C:\Program Files\Google\Chrome\Application\chrome.exe'
platform/storage/qa-tools/node_modules/.bin/lighthouse.cmd `
  http://127.0.0.1:8095/category/resistor `
  --only-categories=performance,accessibility,seo `
  --chrome-flags='--headless=new --no-sandbox --disable-gpu' `
  --output=json --output-path=platform/storage/preview/lighthouse-resistor.json --quiet
```

工具安装在 ignored 的 `platform/storage/qa-tools/`，不进入 Git。
