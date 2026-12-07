# 本地部署验证报告

日期：2026-12-01
实例：`http://127.0.0.1:8095`
分支：`ai-test`
版本：`3.44.0`
发布标识：`git-ai-test-v3.44.0`

> 用户确认：本轮以本地 8095 实例作为上线验证目标，不触碰未知远程主机。

## 1. 运行状态

```text
/health
status=ok
database=ok
payment_mode=mock
payment_ready=0
manifest.files=2149
```

## 2. 路由冒烟

```text
/                         200（登录重定向正常）
/login                    200
/demands/import/guide     200
/search/all?q=test        200
/admin/demand-import      302（未登录权限重定向，符合预期）
```

## 3. 浏览器 E2E

脚本：

```bash
node material/platform/tests/e2e/header-search.js
```

结果：

```text
HEADER SEARCH E2E OK
url=http://127.0.0.1:8095/search/all?q=TE&scope=all
```

覆盖：

- 主菜单搜索框点击；
- 跳转 `/search/all`；
- 搜索页输入并回车；
- 全站搜索执行。

证据：

![主菜单搜索 E2E](storage/e2e/header-search.png)

紧凑搜索框实测：

![紧凑搜索框](storage/e2e/header-search-compact.png)

分片上传 E2E：

```bash
node material/platform/tests/e2e/demand-chunk-upload.js
```

日期/时间输入本地化 E2E（Chrome 中文界面下打开英文页）：

```bash
node material/platform/tests/e2e/date-input-i18n.js
```

结果：

```text
DATE I18N E2E dates=YYYY-MM-DD × 4
DATE I18N E2E datetimes=YYYY-MM-DD HH:MM × 3
DATE I18N E2E months=YYYY-MM × 3
```

文件选择器本地化 E2E：

```bash
node material/platform/tests/e2e/file-input-i18n.js
```

结果：

```text
FILE I18N E2E before={"button":"Choose file","name":"No file chosen"}
after="file-input-fixture.csv"
```

证据：

![文件选择器英文本地化](storage/e2e/files-en-fixed.png)

证据：

![日期输入英文本地化](storage/e2e/demand-date-en-fixed.png)

证据：

![问题表单时间输入英文本地化](storage/e2e/issue-date-en-fixed.png)

证据：

![分片上传 E2E](storage/e2e/e2e-chunk-upload.png)

覆盖：

- 登录；
- 进入需求中心；
- 展开“大文件分片上传”；
- 选择 CSV；
- 前端分片并调用 `/demands/import/chunk`；
- 完成拼装、进入后台导入队列；
- 页面显示“后台导入任务”。

评论表单弹窗 + 搜索/统计 E2E：

```bash
node material/platform/tests/e2e/comment-composer-modal.js
```

结果：

```text
COMMENT MODAL E2E pass=["默认不显示常驻评论表单","悬浮按钮存在","评论树与内容列同宽","页头与内容列同宽","点击悬浮按钮打开弹窗","打开后焦点进入评论框","弹窗打开时锁定页面滚动","Esc 关闭弹窗","页头按钮打开弹窗","关闭按钮关闭弹窗","关闭后恢复滚动","提交失败后弹窗自动打开","提交失败后显示错误信息","搜索显示结果面板","搜索结果有命中项","搜索可清除","清除搜索回到全部评论"]
```

证据：

![评论表单改为弹窗](storage/e2e/comment-compose-modal.png)

![评论搜索与统计](storage/e2e/comment-search-default.png)

![评论搜索结果](storage/e2e/comment-search-results.png)

多语种整站验收：

```bash
php platform/bin/i18n-locale-audit.php --all
```

结果（11 个非简体中文语种 × 108 条路由，含繁體中文）：

```text
ja-JP  PASS  正文缺 0 · UI 缺 0 · 路由 108 · UI 残留 0 · 业务数据残留 8
de-DE  PASS  正文缺 0 · UI 缺 0 · 路由 108 · UI 残留 0 · 业务数据残留 249
…（ko/fr/es/pt/ru/ar/it/hi 同样 PASS）
```

证据（同一提报表单，切换语言后整页本地化）：

![日语提报表单](storage/e2e/issue-form-ja.png)

![德语提报表单](storage/e2e/issue-form-de.png)

![阿语提报表单](storage/e2e/issue-form-ar.png)

![繁中提報表單](storage/e2e/issue-form-zh-TW.png)

## 4. OCR 实机验证

- Windows 自带 `Windows.Media.Ocr`；
- 真实 PNG 识别通过；
- 扫描 PDF 识别通过；
- 导入测试 `Windows OCR 真实图片识别`、`Windows OCR 扫描 PDF 识别` 通过；
- PDF 文本层质量不足自动回退 OCR。

## 5. 说明

- 本报告只证明本地 8095 实例运行当前代码；
- 未对远程生产服务器执行任何发布动作；
- 未修改 Apache DocumentRoot（当前 Apache 指向其他站点）；
- 支付仍为 mock，未接真实商户。
