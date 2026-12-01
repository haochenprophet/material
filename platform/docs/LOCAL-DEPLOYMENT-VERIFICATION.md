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

日期输入本地化 E2E：

```bash
node material/platform/tests/e2e/date-input-i18n.js
```

结果：

```text
DATE I18N E2E dates=4 × YYYY-MM-DD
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

![分片上传 E2E](storage/e2e/e2e-chunk-upload.png)

覆盖：

- 登录；
- 进入需求中心；
- 展开“大文件分片上传”；
- 选择 CSV；
- 前端分片并调用 `/demands/import/chunk`；
- 完成拼装、进入后台导入队列；
- 页面显示“后台导入任务”。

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
